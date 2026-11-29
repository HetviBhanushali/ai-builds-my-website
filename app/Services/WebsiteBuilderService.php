<?php

namespace App\Services;

use App\Models\AiGenerationLog;
use App\Models\Business;
use App\Models\Website;
use App\Models\WebsiteRevision;
use Illuminate\Support\Facades\DB;

class WebsiteBuilderService
{
    // The only colours the AI may choose. Phase 10 turns each one into real Tailwind classes.
    public const ACCENTS = ['blue', 'green', 'orange', 'rose', 'purple', 'slate'];

    // Is this business ready for generation? Returns a message if not, or null if it is.
    public function readinessProblem(Business $business): ?string
    {
        $facts = new FactService();

        // Golden rule: if sources disagree, ask the user. We never generate on top of a conflict.
        if ($facts->hasConflicts($business)) {
            return 'Some facts have conflicting values. Please resolve them on the "Review facts" page first.';
        }

        // With nothing confirmed, the AI would have nothing true to write about.
        if ($facts->confirmedFacts($business) === []) {
            return 'Please confirm at least one fact on the "Review facts" page first.';
        }

        return null;
    }

    // Generates ALL the sections and saves them. Returns ['ok' => bool, 'error' => ?string].
    public function generate(Business $business, Website $website, ?int $userId): array
    {
        $problem = $this->readinessProblem($business);

        if ($problem !== null) {
            return ['ok' => false, 'error' => $problem];
        }

        // 1. Ask the AI for the WORDS only (validated and cleaned inside AiService).
        $result = app(AiService::class)->askForJson(
            $business,
            'website',
            $this->task(),
            $this->wholeSchema(),
            [],
            $website->id
        );

        if (! $result['ok']) {
            return ['ok' => false, 'error' => $result['error']];
        }

        $copy = $result['data'];

        // 2. The fact guard: reject anything that looks like an invented detail.
        $invented = $this->findInventedDetails($business, $copy);

        if ($invented !== []) {
            AiGenerationLog::create([
                'business_id' => $business->id,
                'website_id' => $website->id,
                'section' => 'website',
                'status' => 'invalid_json',
                'prompt' => 'See the previous log row for the prompt.',
                'response' => json_encode($copy, JSON_UNESCAPED_UNICODE) ?: null,
                'error_message' => 'Fact guard rejected: ' . implode(', ', $invented),
            ]);

            return [
                'ok' => false,
                'error' => 'The AI wrote details that are not in your confirmed facts (for example: '
                    . implode(', ', array_slice($invented, 0, 3))
                    . '). Nothing was saved. Please try again.',
            ];
        }

        // 3. Mix the AI words with the real facts.
        $content = $this->assembleContent($business, $copy);

        // 4. Save the content and its history entry together, or not at all.
        DB::transaction(function () use ($website, $content, $userId) {
            $website->update(['content' => $content, 'template' => 'classic']);

            WebsiteRevision::create([
                'website_id' => $website->id,
                'user_id' => $userId,
                'section' => null,                 // null = the whole website
                'change_type' => 'ai_generated',
                'content' => $content,
            ]);
        });

        return ['ok' => true, 'error' => null];
    }

    // Builds the full website content from the AI words and the confirmed facts.
    // Everything factual comes straight from the database, NEVER from the AI.
    public function assembleContent(Business $business, array $copy): array
    {
        $facts = (new FactService())->confirmedFacts($business);

        // The photos the owner uploaded.
        $imageIds = $business->sources()->where('type', 'image')->orderBy('id')->pluck('id')->all();

        return [
            'header' => [
                'business_name' => $business->name,
                'nav' => [
                    ['label' => 'About', 'anchor' => 'about'],
                    ['label' => 'Services', 'anchor' => 'services'],
                    ['label' => 'Gallery', 'anchor' => 'gallery'],
                    ['label' => 'Contact', 'anchor' => 'contact'],
                ],
            ],
            'hero' => $copy['hero'],
            'about' => $copy['about'],
            'services' => $copy['services'] + [
                'items' => $facts['service'] ?? [],
            ],
            'gallery' => $copy['gallery'] + [
                'image_ids' => $imageIds,
            ],
            'contact' => $copy['contact'] + [
                // Single-value fields have exactly one confirmed value. Missing stays empty.
                'phone' => $facts['phone'][0] ?? '',
                'email' => $facts['email'][0] ?? '',
                'address' => $facts['address'][0] ?? '',
                'opening_hours' => $facts['opening_hours'][0] ?? '',
            ],
            'footer' => $copy['footer'] + [
                'business_name' => $business->name,
                'year' => (int) date('Y'),
            ],
            'style' => [
                'template' => 'classic',
                'accent' => $copy['style']['accent'],
            ],
        ];
    }

    // The FACT GUARD. Looks through the AI's words for details that are not in the
    // confirmed facts. Returns a list of the suspicious pieces (empty list = all fine).
    public function findInventedDetails(Business $business, array $copy): array
    {
        // Everything the AI is allowed to mention: the name, the city and the confirmed facts.
        $allowedParts = [$business->name, $business->city ?? ''];

        foreach ((new FactService())->confirmedFacts($business) as $values) {
            foreach ($values as $value) {
                $allowedParts[] = $value;
            }
        }

        $allowedText = $this->squash(implode("\n", $allowedParts));

        $allowedDigits = '';

        foreach ($allowedParts as $part) {
            $allowedDigits .= '|' . preg_replace('/\D+/', '', $part);
        }

        // All the words the AI wrote (the accent colour is a fixed choice, so it is skipped).
        unset($copy['style']);
        $aiText = implode("\n", $this->collectStrings($copy));

        $unknown = [];

        // 1. Long digit sequences, such as phone numbers. The digits must exist in a confirmed fact.
        preg_match_all('/\d[\d\s().+-]{5,}\d/', $aiText, $matches);

        foreach ($matches[0] as $match) {
            $digits = preg_replace('/\D+/', '', $match);

            if (strlen($digits) >= 7 && ! str_contains($allowedDigits, $digits)) {
                $unknown[] = trim($match);
            }
        }

        // 2. Emails, links, opening times, "24/7", prices, years and experience claims.
        //    Whatever the AI wrote must also appear in the confirmed facts.
        $patterns = [
            '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/',
            '/(?:https?:\/\/|www\.)[^\s,;)]+/i',
            '/\b\d{1,2}(?::\d{2})?\s?(?:am|pm)\b/i',
            '/\b24\s?(?:\/|x)\s?7\b|\b24 hours\b/i',
            '/(?:₹|rs\.?|inr|\$|€|£)\s?\d[\d,.]*/iu',
            '/\b(?:since|established|founded)\s+(?:in\s+)?\d{4}\b/i',
            '/\b(?:over\s+|more than\s+)?\d+\+?\s+(?:years|customers|clients)\b/i',
        ];

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $aiText, $matches);

            foreach ($matches[0] as $match) {
                if (! str_contains($allowedText, $this->squash($match))) {
                    $unknown[] = trim($match);
                }
            }
        }

        return array_values(array_unique($unknown));
    }

    // The instructions for the AI. (The safety RULES are added by AiService itself.)
    private function task(): string
    {
        return <<<'TEXT'
Write the text for a one-page website for this business. Fill in each part of the JSON:
- hero: a short, welcoming headline, one or two sentences of subheadline, and a short button label.
- about: a short "about us" text built ONLY from the verified facts (especially any description). If there is not enough information, write one short neutral sentence using only the business name, city and services, or leave the body empty.
- services: a title and ONE sentence introducing the list. Do not list or describe individual services, the list is added separately.
- gallery: a short title for the photo section.
- contact: a title and one friendly sentence. Do NOT write phone numbers, emails, addresses or opening hours, they are added separately.
- footer: a short closing line.
- style.accent: the colour that best fits this kind of business, chosen from the allowed values.
Do not claim awards, years in business, customer numbers or anything else that is not in the data.
TEXT;
    }

    // One JSON Schema per section. Phase 11 will reuse these to regenerate a single section.
    public function sectionSchemas(): array
    {
        return [
            'hero' => $this->objectSchema([
                'headline' => $this->text(80),
                'subheadline' => $this->text(200),
                'button_text' => $this->text(30),
            ]),
            'about' => $this->objectSchema([
                'title' => $this->text(60),
                'body' => $this->text(800),
            ]),
            'services' => $this->objectSchema([
                'title' => $this->text(60),
                'intro' => $this->text(250),
            ]),
            'gallery' => $this->objectSchema([
                'title' => $this->text(60),
            ]),
            'contact' => $this->objectSchema([
                'title' => $this->text(60),
                'intro' => $this->text(250),
            ]),
            'footer' => $this->objectSchema([
                'tagline' => $this->text(100),
            ]),
            'style' => $this->objectSchema([
                'accent' => ['type' => 'string', 'enum' => self::ACCENTS],
            ]),
        ];
    }

    private function wholeSchema(): array
    {
        return $this->objectSchema($this->sectionSchemas());
    }

    // An object where every property is required and no extra properties are allowed.
    private function objectSchema(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    // A text field. We ask the AI for about $target characters, but only reject answers
    // that are 50% longer, because AIs often miss a character limit by a little.
    private function text(int $target): array
    {
        return [
            'type' => 'string',
            'description' => "Keep it under {$target} characters.",
            'maxLength' => (int) round($target * 1.5),
        ];
    }

    // Collects every text value from a nested array.
    private function collectStrings(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        $strings = [];

        if (is_array($value)) {
            foreach ($value as $item) {
                $strings = array_merge($strings, $this->collectStrings($item));
            }
        }

        return $strings;
    }

    // Lower case with single spaces, so comparisons ignore case and spacing.
    private function squash(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($text)));
    }
}