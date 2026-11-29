<?php

namespace App\Services;

use App\Models\AiGenerationLog;
use App\Models\Business;
use App\Models\Website;
use App\Models\WebsiteRevision;
use Illuminate\Support\Facades\DB;

class WebsiteEditor
{
    // The sections a user may change. (The header is just the business name.)
    public const SECTIONS = ['hero', 'about', 'services', 'gallery', 'contact', 'footer', 'style'];

    // The text fields the user may edit by hand, and the longest text allowed for each.
    // Facts (phone, email, address, hours, services, photos) are NOT here: they are
    // managed on the "Review facts" page.
    public const FIELDS = [
        'hero' => ['headline' => 120, 'subheadline' => 300, 'button_text' => 45],
        'about' => ['title' => 90, 'body' => 1200],
        'services' => ['title' => 90, 'intro' => 375],
        'gallery' => ['title' => 90],
        'contact' => ['title' => 90, 'intro' => 375],
        'footer' => ['tagline' => 150],
    ];

    // Saves text the user typed into one section. Returns a list of warnings:
    // details in the text that are not in the confirmed facts (empty list = nothing to warn about).
    public function saveEdit(Business $business, Website $website, string $section, array $values, ?int $userId): array
    {
        $content = $website->content;

        foreach ($values as $field => $value) {
            if ($section === 'style') {
                // The accent was already checked against the fixed list of colours.
                $content[$section][$field] = $value;
            } else {
                // No HTML tags and no odd control characters. Pages escape the text again when showing it.
                $content[$section][$field] = TextExtractionService::cleanText(strip_tags($value));
            }
        }

        $this->saveContent($website, $content, 'user_edit', $section, $userId);

        if ($section === 'style') {
            return [];
        }

        // Not blocking, only a warning, because the owner is allowed to write what they like.
        return (new WebsiteBuilderService())->findInventedDetails($business, [$section => $values]);
    }

    // Rewrites ONE section with the AI. Every other section stays exactly as it was.
    public function regenerateSection(Business $business, Website $website, string $section, ?int $userId): array
    {
        $builder = new WebsiteBuilderService();

        $problem = $builder->readinessProblem($business);

        if ($problem !== null) {
            return ['ok' => false, 'error' => $problem];
        }

        // The AI also sees the current text, so it can write a clearly different version.
        $result = app(AiService::class)->askForJson(
            $business,
            'section:' . $section,
            $this->taskFor($section),
            $builder->sectionSchemas()[$section],
            ['current_text' => $this->wordsOf($website->content, $section)],
            $website->id
        );

        if (! $result['ok']) {
            return ['ok' => false, 'error' => $result['error']];
        }

        $newWords = $result['data'];

        // The fact guard, exactly as in Phase 9.
        $invented = $builder->findInventedDetails($business, [$section => $newWords]);

        if ($invented !== []) {
            AiGenerationLog::create([
                'business_id' => $business->id,
                'website_id' => $website->id,
                'section' => 'section:' . $section,
                'status' => 'invalid_json',
                'prompt' => 'See the previous log row for the prompt.',
                'response' => json_encode($newWords, JSON_UNESCAPED_UNICODE) ?: null,
                'error_message' => 'Fact guard rejected: ' . implode(', ', $invented),
            ]);

            return [
                'ok' => false,
                'error' => 'The AI wrote details that are not in your confirmed facts (for example: '
                    . implode(', ', array_slice($invented, 0, 3))
                    . '). Nothing was changed. Please try again.',
            ];
        }

        // Replace only the AI's words in this one section. Fact fields in it stay as they are.
        $content = $website->content;
        $content[$section] = array_merge($content[$section], $newWords);

        $this->saveContent($website, $content, 'ai_regenerated', $section, $userId);

        return ['ok' => true, 'error' => null];
    }

    // Copies the CURRENT confirmed facts into the content. Words are not touched, and no AI is used.
    // (Keep this in step with assembleContent() in WebsiteBuilderService.)
    public function refreshFacts(Business $business, array $content): array
    {
        $facts = (new FactService())->confirmedFacts($business);
        $imageIds = $business->sources()->where('type', 'image')->orderBy('id')->pluck('id')->all();

        $content['header']['business_name'] = $business->name;
        $content['services']['items'] = $facts['service'] ?? [];
        $content['gallery']['image_ids'] = $imageIds;
        $content['contact']['phone'] = $facts['phone'][0] ?? '';
        $content['contact']['email'] = $facts['email'][0] ?? '';
        $content['contact']['address'] = $facts['address'][0] ?? '';
        $content['contact']['opening_hours'] = $facts['opening_hours'][0] ?? '';
        $content['footer']['business_name'] = $business->name;

        return $content;
    }

    // Are the facts on the website different from the current confirmed facts?
    public function factsAreStale(Business $business, array $content): bool
    {
        return $this->refreshFacts($business, $content) !== $content;
    }

    // Saves the refreshed facts (if anything changed). Returns true if something was updated.
    public function applyFactRefresh(Business $business, Website $website, ?int $userId): bool
    {
        $content = $this->refreshFacts($business, $website->content);

        if ($content === $website->content) {
            return false;
        }

        $this->saveContent($website, $content, 'facts_refreshed', null, $userId);

        return true;
    }

    // Brings back an earlier version. The OLD WORDS return, but the facts are the CURRENT ones.
    // The history is never rewritten: restoring adds a new entry on top.
    public function restore(Business $business, Website $website, WebsiteRevision $revision, ?int $userId): void
    {
        $content = $this->refreshFacts($business, $revision->content);

        $this->saveContent($website, $content, 'restored', null, $userId);
    }

    // Saves the content and its history entry together, or not at all.
    private function saveContent(Website $website, array $content, string $changeType, ?string $section, ?int $userId): void
    {
        DB::transaction(function () use ($website, $content, $changeType, $section, $userId) {
            $website->update(['content' => $content]);

            WebsiteRevision::create([
                'website_id' => $website->id,
                'user_id' => $userId,
                'section' => $section,
                'change_type' => $changeType,
                'content' => $content,
            ]);
        });
    }

    // Only the AI-written fields of one section (not the facts), so the AI sees what we have now.
    private function wordsOf(array $content, string $section): array
    {
        $keys = $section === 'style' ? ['accent'] : array_keys(self::FIELDS[$section]);

        return array_intersect_key($content[$section] ?? [], array_flip($keys));
    }

    // What to ask the AI for, per section. (The safety RULES are added by AiService itself.)
    private function taskFor(string $section): string
    {
        $tasks = [
            'hero' => 'Write a NEW hero section: a short welcoming headline, one or two sentences of subheadline, and a short button label.',
            'about' => 'Write a NEW "about us" section built ONLY from the verified facts (especially any description). If there is not enough information, write one short neutral sentence, or leave the body empty.',
            'services' => 'Write a NEW title and ONE sentence introducing the list of services. Do not list or describe individual services.',
            'gallery' => 'Write a NEW short title for the photo section.',
            'contact' => 'Write a NEW title and one friendly sentence for the contact section.',
            'footer' => 'Write a NEW short closing line.',
            'style' => 'Choose the accent colour that fits this kind of business best, from the allowed values.',
        ];

        return $tasks[$section]
            . "\nThe data contains \"current_text\", the version we have now. Write a clearly DIFFERENT version, not a copy."
            . "\nDo NOT write phone numbers, emails, addresses or opening hours, and do not claim awards, years in business or customer numbers.";
    }
}