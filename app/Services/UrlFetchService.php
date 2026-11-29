<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class UrlFetchService
{
    // Sites that forbid automated reading or need a login.
    // We do not even try, and we never try to get around it.
    private const BLOCKED_SITES = [
        'facebook.com', 'fb.com', 'instagram.com', 'linkedin.com',
        'twitter.com', 'x.com', 'tiktok.com', 'pinterest.com',
        'maps.app.goo.gl', 'goo.gl', 'g.page',
    ];

    // The one public function. It always returns an array like this:
    //   ['status' => 'done' | 'blocked' | 'failed', 'text' => string|null, 'message' => string|null]
    public function fetchPageText(string $url): array
    {
        // Allow up to a minute in total, because we may make a few requests.
        // We skip this in the terminal (tinker), where it would close the session after 60 seconds.
        if (PHP_SAPI !== 'cli') {
            set_time_limit(60);
        }

        try {
            return $this->readPage($url);
        } catch (\Throwable $error) {
            // The technical details always go to storage/logs/laravel.log.
            Log::warning('Page fetch failed', ['url' => $url, 'error' => $error->getMessage()]);

            return $this->result('failed', $this->friendlyMessage($error->getMessage()));
        }
    }

    // Turns a technical error into a short message the user can understand.
    private function friendlyMessage(string $technicalMessage): string
    {
        if (str_contains($technicalMessage, 'cURL error 60') || str_contains($technicalMessage, 'SSL certificate')) {
            return 'We could not verify this website\'s security certificate, so we did not read it. If this happens for every website, the server is missing its certificate list (see the troubleshooting notes).';
        }

        if (str_contains($technicalMessage, 'cURL error 28')) {
            return 'The website took too long to answer.';
        }

        return 'We could not read this page. The website may be down or too slow.';
    }

    // Fetches the page, following redirects ourselves so EVERY address is checked.
    private function readPage(string $url): array
    {
        $maxRedirects = config('research.max_redirects');

        for ($redirects = 0; $redirects <= $maxRedirects; $redirects++) {

            // 1. Is this address safe? If so we also get the one IP address to connect to.
            $check = $this->checkAddress($url);

            if ($check['problem'] !== null) {
                return $this->result($check['status'], $check['problem']);
            }

            // 2. Does the website ask bots to stay away?
            if (! $this->robotsAllows($check)) {
                return $this->result('blocked', 'This website asks automated tools not to read it (robots.txt), so we did not.');
            }

            // 3. Fetch the page.
            $response = $this->send($url, $check);
            $code = $response['status'];

            // Redirect: work out where to go next, then loop to check THAT address too.
            if ($code >= 300 && $code < 400) {
                $url = $this->makeAbsolute($response['headers']['location'] ?? null, $check);

                if ($url === null) {
                    return $this->result('failed', 'This link redirects somewhere we cannot follow.');
                }

                continue;
            }

            // Access restrictions: we respect them and never try to get around them.
            if (in_array($code, [401, 403, 429], true)) {
                return $this->result('blocked', 'This website does not allow automated reading. Please copy the details you need and add them yourself.');
            }

            if ($code >= 400 || $code < 200) {
                return $this->result('failed', "The website answered with an error (code {$code}).");
            }

            // Only read normal web pages and plain text.
            $contentType = strtolower($response['headers']['content-type'] ?? '');
            $isHtml = $contentType === '' || str_contains($contentType, 'html');
            $isPlainText = str_contains($contentType, 'text/plain');

            if (! $isHtml && ! $isPlainText) {
                return $this->result('failed', 'This link is not a web page (it may be a file or an image), so we did not read it.');
            }

            $body = $response['body'];
            $text = TextExtractionService::cleanText($isHtml ? $this->htmlToText($body) : $body);

            if ($text === '') {
                return $this->result('failed', 'The page has no readable text. It may need JavaScript to show its content, which we do not run.');
            }

            // If we cut anything off, we say so (we never silently drop data).
            $note = $response['truncated'] ? 'This page is very large, so only the first part was read.' : null;

            if (mb_strlen($text) > TextExtractionService::MAX_CHARACTERS) {
                $text = mb_substr($text, 0, TextExtractionService::MAX_CHARACTERS);
                $note = 'This page is long, so only the first 100,000 characters were kept.';
            }

            return $this->result('done', $note, $text);
        }

        return $this->result('failed', 'This link redirects too many times.');
    }

    // Checks one address. On success it returns the parts we need to connect.
    private function checkAddress(string $url): array
    {
        $parts = parse_url($url);

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return $this->problem('failed', 'This is not a valid web address.');
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        if (! in_array($scheme, ['http', 'https'], true)) {
            return $this->problem('failed', 'Only http and https addresses are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return $this->problem('blocked', 'Addresses that contain a username or password are not allowed.');
        }

        if (! in_array($port, [80, 443], true)) {
            return $this->problem('blocked', 'Only the standard web ports (80 and 443) are allowed.');
        }

        if ($this->isBlockedSite($host, $path)) {
            return $this->problem('blocked', 'This site does not allow automated reading, and we do not try to get around that. Copy the details you want and add them yourself. For Google listings, use "Search Google Places" instead.');
        }

        $ip = $this->findPublicIp($host);

        if ($ip === null) {
            return $this->problem('blocked', 'We could not find a public website at this address, so it was not opened.');
        }

        return [
            'problem' => null,
            'status' => null,
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port,
            'ip' => $ip,
            'path' => $path,
        ];
    }

    // Is this one of the sites we never read (social media, Google Maps)?
    private function isBlockedSite(string $host, string $path): bool
    {
        foreach (self::BLOCKED_SITES as $site) {
            if ($host === $site || str_ends_with($host, '.' . $site)) {
                return true;
            }
        }

        // Google Maps pages, such as google.com/maps/...
        $isGoogle = preg_match('/(^|\.)google\.[a-z.]+$/', $host) === 1;

        return $isGoogle && str_starts_with($path, '/maps');
    }

    // Finds the IP address of a host, and returns it ONLY if every address is public.
    private function findPublicIp(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            // The "host" is already an IP address like 127.0.0.1. Check it directly.
            $ipAddresses = [$host];
        } else {
            // Ask DNS for the IPv4 addresses. The @ hides the warning if the lookup fails.
            $records = @dns_get_record($host, DNS_A);
            $ipAddresses = array_column($records ?: [], 'ip');
        }

        if ($ipAddresses === []) {
            return null;
        }

        foreach ($ipAddresses as $ip) {
            // Rejects private ranges (10.x, 172.16.x, 192.168.x) and reserved ranges
            // (127.x localhost, 169.254.x cloud metadata, 0.x and so on). IPv6 is rejected too.
            $isPublic = filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );

            // 100.64.0.0/10 is "carrier-grade NAT", also not a normal public address.
            $isSharedRange = $isPublic !== false && (ip2long($ip) >> 22) === (ip2long('100.64.0.0') >> 22);

            if ($isPublic === false || $isSharedRange) {
                return null;
            }
        }

        return $ipAddresses[0];
    }

    // Reads robots.txt and says whether our bot may read this path.
    // This is a simple, cautious version. It only looks at rules for "User-agent: *".
    private function robotsAllows(array $check): bool
    {
        try {
            $robotsUrl = $this->baseUrl($check) . '/robots.txt';
            $response = $this->send($robotsUrl, $check);

            // No robots.txt (or we cannot read it) means no rules.
            if ($response['status'] !== 200) {
                return true;
            }

            $robotsText = $response['body'];
        } catch (\Throwable $error) {
            return true;
        }

        $appliesToUs = false;

        foreach (preg_split('/\r\n|\r|\n/', $robotsText) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));   // remove comments

            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                $appliesToUs = ($value === '*');
            } elseif ($field === 'disallow' && $appliesToUs && $value !== '' && str_starts_with($check['path'], $value)) {
                return false;
            }
        }

        return true;
    }

    // Sends ONE request using PHP's cURL directly, without following redirects.
    // Returns ['status' => 200, 'headers' => [...], 'body' => '...', 'truncated' => false].
    private function send(string $url, array $check): array
    {
        $maxBytes = config('research.max_page_bytes');
        $headers = [];
        $body = '';
        $truncated = false;

        $curl = curl_init($url);

        curl_setopt_array($curl, [
            // We follow redirects ourselves, so every address gets checked.
            CURLOPT_FOLLOWLOCATION => false,

            // Connect to the exact IP we already checked. This stops "DNS rebinding".
            // The format is "host:port:ip-address".
            CURLOPT_RESOLVE => ["{$check['host']}:{$check['port']}:{$check['ip']}"],

            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => config('research.timeout_seconds'),
            CURLOPT_USERAGENT => config('research.user_agent'),
            CURLOPT_HTTPHEADER => ['Accept: text/html,text/plain;q=0.9'],

            // Accept compressed pages. cURL unpacks them for us.
            CURLOPT_ENCODING => '',

            // cURL calls this once for every header line it receives.
            CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$headers) {
                $parts = explode(':', $line, 2);

                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);   // tell cURL we handled the whole line
            },

            // cURL calls this for every piece of the page it downloads.
            CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$body, &$truncated, $maxBytes) {
                $body .= $chunk;

                if (strlen($body) > $maxBytes) {
                    $truncated = true;

                    return 0;   // returning a different number than we received stops the download
                }

                return strlen($chunk);
            },
        ]);

        $succeeded = curl_exec($curl);
        $errorNumber = curl_errno($curl);
        $errorText = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        // A failure caused by our own size limit is expected, so only other failures are errors.
        if ($succeeded === false && ! $truncated) {
            throw new \RuntimeException("cURL error {$errorNumber}: {$errorText}");
        }

        return [
            'status' => $status,
            'headers' => $headers,
            'body' => substr($body, 0, $maxBytes),
            'truncated' => $truncated,
        ];
    }

    // Turns a redirect "Location" header into a full address (or null if we can't follow it).
    private function makeAbsolute(?string $location, array $check): ?string
    {
        if ($location === null || $location === '') {
            return null;
        }

        // A full address.
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        // A path on the same site, like "/about". ("//other.com" is not allowed.)
        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            return $this->baseUrl($check) . $location;
        }

        return null;
    }

    // "https://example.com" (the port is only added when it is not the normal one).
    private function baseUrl(array $check): string
    {
        $defaultPort = $check['scheme'] === 'https' ? 443 : 80;
        $portPart = $check['port'] === $defaultPort ? '' : ':' . $check['port'];

        return $check['scheme'] . '://' . $check['host'] . $portPart;
    }

    // Turns an HTML page into plain text.
    private function htmlToText(string $html): string
    {
        // Add a new line after block elements so words from different blocks don't stick together.
        $html = preg_replace('#(</(?:p|div|li|h[1-6]|tr|section|article|header|footer|ul|ol|table)>|<br\s*/?>)#i', "$1\n", $html);

        libxml_use_internal_errors(true);   // messy HTML should not print warnings

        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);

        // Grab the title and description before we remove the <head>.
        $title = trim($xpath->evaluate('string(//title)'));
        $description = trim($xpath->evaluate('string(//meta[@name="description"]/@content)'));

        // Remove things that are code or hidden, not content.
        foreach ($xpath->query('//script|//style|//noscript|//iframe|//svg|//template|//head') as $node) {
            $node->parentNode->removeChild($node);
        }

        $lines = [];

        if ($title !== '') {
            $lines[] = 'Page title: ' . $title;
        }

        if ($description !== '') {
            $lines[] = 'Page description: ' . $description;
        }

        $lines[] = '';
        $lines[] = $xpath->evaluate('string(//body)');

        return implode("\n", $lines);
    }

    // Small helpers so every return has the same shape.
    private function result(string $status, ?string $message, ?string $text = null): array
    {
        return ['status' => $status, 'text' => $text, 'message' => $message];
    }

    private function problem(string $status, string $message): array
    {
        return ['problem' => $message, 'status' => $status];
    }
}