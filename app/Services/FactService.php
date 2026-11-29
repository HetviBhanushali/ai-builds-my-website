<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Source;

class FactService
{
    // The kinds of facts we keep.
    // 'single' => true means the business has only ONE correct value (one phone, one email...),
    // so two different values for it are a conflict.
    public const FIELDS = [
        'phone' => ['label' => 'Phone', 'single' => true],
        'email' => ['label' => 'Email', 'single' => true],
        'address' => ['label' => 'Address', 'single' => true],
        'opening_hours' => ['label' => 'Opening hours', 'single' => true],
        'description' => ['label' => 'Description', 'single' => true],
        'service' => ['label' => 'Services or products', 'single' => false],
    ];

    // Searches every readable source for facts. Returns how many NEW facts were saved.
    // It only ever ADDS facts with the status "unverified". It never touches existing ones.
    public function extractAll(Business $business): int
    {
        // Only sources we really read ("done"). Suggested, failed and blocked ones are ignored.
        $sources = $business->sources()
            ->where('status', 'done')
            ->whereNotNull('extracted_text')
            ->get();

        $added = 0;

        foreach ($sources as $source) {
            $added += $this->extractFromSource($business, $source);
        }

        return $added;
    }

    // Makes the fingerprint for a value, or null if the value is empty after cleaning.
    public function makeKey(string $field, string $value): ?string
    {
        $normalized = $this->normalizeValue($field, $value);

        return $normalized === '' ? null : md5($normalized);
    }

    // Checks a value a user typed. Returns an error message, or null if it is fine.
    public function validationError(string $field, string $value): ?string
    {
        if ($field === 'phone' && strlen($this->normalizeValue('phone', $value)) < 7) {
            return 'Please enter a valid phone number.';
        }

        if ($field === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return 'Please enter a valid email address.';
        }

        return null;
    }

    // Gathers everything the review page needs: per-field facts, conflicts and missing items.
    public function review(Business $business): array
    {
        $allFacts = $business->facts()->with('source')->orderBy('id')->get()->groupBy('field_name');

        $fields = [];
        $conflicts = 0;
        $waiting = 0;
        $missing = [];

        foreach (self::FIELDS as $field => $info) {
            // Dismissed ("rejected") facts are hidden.
            $active = $allFacts->get($field, collect())->where('status', '!=', 'rejected');
            $confirmed = $active->where('status', 'user_confirmed')->values();
            $unverified = $active->where('status', 'unverified')->values();

            // CONFLICT: a single-value field, nothing confirmed yet, and 2+ different values found.
            $hasConflict = $info['single']
                && $confirmed->isEmpty()
                && $unverified->pluck('value_key')->unique()->count() > 1;

            if ($hasConflict) {
                $conflicts++;
            }

            $waiting += $unverified->count();

            // MISSING: nothing at all, not even a suggestion.
            if ($active->isEmpty()) {
                $missing[] = $info['label'];
            }

            $fields[$field] = [
                'label' => $info['label'],
                'single' => $info['single'],
                'confirmed' => $confirmed,
                'unverified' => $unverified,
                'has_conflict' => $hasConflict,
                // A single-value field that is already confirmed accepts no new values.
                'accepts_new' => ! ($info['single'] && $confirmed->isNotEmpty()),
            ];
        }

        return [
            'fields' => $fields,
            'conflicts' => $conflicts,
            'waiting' => $waiting,
            'missing' => $missing,
        ];
    }

    // True if any field has sources that disagree. Phase 9 will refuse to generate while this is true.
    public function hasConflicts(Business $business): bool
    {
        return $this->review($business)['conflicts'] > 0;
    }

    // ONLY the facts the user confirmed, like ['phone' => ['+91 ...'], 'service' => ['Bread', 'Cake']].
    // Phase 8 will send exactly this (and nothing else) to Gemini.
    public function confirmedFacts(Business $business): array
    {
        $result = [];

        $facts = $business->facts()->where('status', 'user_confirmed')->orderBy('id')->get();

        foreach ($facts as $fact) {
            $result[$fact->field_name][] = $fact->value;
        }

        return $result;
    }

    // Reads one source line by line and saves the facts it finds.
    private function extractFromSource(Business $business, Source $source): int
    {
        $added = 0;

        foreach (preg_split('/\r\n|\r|\n/', $source->extracted_text) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            foreach ($this->findPhones($line) as $phone) {
                $added += $this->saveFound($business, $source, 'phone', $phone, $line);
            }

            foreach ($this->findEmails($line) as $email) {
                $added += $this->saveFound($business, $source, 'email', $email, $line);
            }

            // Google listings were saved as "Label: value" lines, so the address has a label.
            if ($source->type === 'google_places' && str_starts_with($line, 'Address: ')) {
                $added += $this->saveFound($business, $source, 'address', mb_substr($line, 9), $line);
            }
        }

        return $added;
    }

    // Saves one found value as "unverified". Returns 1 if it was new, 0 if we already knew it.
    private function saveFound(Business $business, Source $source, string $field, string $value, string $line): int
    {
        $key = $this->makeKey($field, $value);

        if ($key === null) {
            return 0;
        }

        // Already known in ANY status (even dismissed)? Then do nothing.
        // This is why dismissed facts never come back, and confirmed ones are never touched.
        $alreadyKnown = $business->facts()
            ->where('field_name', $field)
            ->where('value_key', $key)
            ->exists();

        if ($alreadyKnown) {
            return 0;
        }

        $business->facts()->create([
            'source_id' => $source->id,
            'field_name' => $field,
            'value' => mb_substr(trim($value), 0, 1000),
            'value_key' => $key,
            'evidence' => mb_substr($line, 0, 300),
            'status' => 'unverified',
        ]);

        return 1;
    }

    // Finds phone numbers in one line of text.
    private function findPhones(string $line): array
    {
        $phones = [];

        // Indian mobile numbers: 98765 43210, +91 98765 43210, 098765-43210 ...
        preg_match_all('/(?<!\d)(?:\+?91[\s-]?|0)?[6-9]\d{4}[\s-]?\d{5}(?!\d)/', $line, $matches);

        foreach ($matches[0] as $match) {
            $phones[] = trim($match);
        }

        // Numbers written with a "+" and a country code, like +1 415 555 0132.
        preg_match_all('/\+\d[\d\s().-]{8,16}\d/', $line, $matches);

        foreach ($matches[0] as $match) {
            $digitCount = strlen(preg_replace('/\D+/', '', $match));

            if ($digitCount >= 10 && $digitCount <= 15) {
                $phones[] = trim($match);
            }
        }

        return $phones;
    }

    // Finds email addresses in one line of text.
    private function findEmails(string $line): array
    {
        $emails = [];

        preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/', $line, $matches);

        foreach ($matches[0] as $email) {
            // Skip file names like logo@2x.png that only look like emails.
            if (preg_match('/\.(png|jpe?g|gif|webp|svg|css|js)$/i', $email)) {
                continue;
            }

            $emails[] = $email;
        }

        return $emails;
    }

    // Puts a value into a standard form so different spellings compare as equal.
    private function normalizeValue(string $field, string $value): string
    {
        $value = trim($value);

        if ($field === 'phone') {
            $digits = preg_replace('/\D+/', '', $value);

            // Indian numbers: drop the country code (91) or the leading 0, so all spellings match.
            if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            }

            if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                $digits = substr($digits, 1);
            }

            return $digits;
        }

        if ($field === 'email') {
            return mb_strtolower($value);
        }

        // Everything else: lower case and single spaces, so "Open 9-5" equals "open  9-5".
        return mb_strtolower(preg_replace('/\s+/u', ' ', $value));
    }
}