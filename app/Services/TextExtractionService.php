<?php

namespace App\Services;

use App\Models\Source;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

class TextExtractionService
{
    // The most text we keep per source. Longer text is cut off (and we tell the user).
    public const MAX_CHARACTERS = 100000;

    // Reads one uploaded file and saves the result on its Source row.
    public function extractFromSource(Source $source): void
    {
        try {
            // Turn the stored path into the full path on disk.
            $fullPath = Storage::disk('local')->path($source->file_path);

            if ($source->mime_type === 'application/pdf') {
                $rawText = $this->readPdf($fullPath);
            } else {
                $rawText = $this->readTextFile($fullPath);
            }

            $text = self::cleanText($rawText);
        } catch (\Throwable $error) {
            // Technical details go to the log file. The user sees a simple message.
            Log::warning('Text extraction failed', [
                'source_id' => $source->id,
                'error' => $error->getMessage(),
            ]);

            $source->update([
                'status' => 'failed',
                'extracted_text' => null,
                'error_message' => 'We could not read this file. It may be damaged or password-protected.',
            ]);

            return;
        }

        // The file opened fine but contained no text (for example a scanned PDF).
        if ($text === '') {
            $source->update([
                'status' => 'failed',
                'extracted_text' => null,
                'error_message' => 'No text was found in this file. If it is a scan or a photo of a document, we cannot read text inside images.',
            ]);

            return;
        }

        // Very long text is shortened, and we say so (we never silently drop data).
        $note = null;

        if (mb_strlen($text) > self::MAX_CHARACTERS) {
            $text = mb_substr($text, 0, self::MAX_CHARACTERS);
            $note = 'This file is long, so only the first 100,000 characters were kept.';
        }

        $source->update([
            'status' => 'done',
            'extracted_text' => $text,
            'error_message' => $note,   // empty unless the text was shortened
        ]);
    }

    // Makes text safe to store in MySQL and easier to read.
    // "static" means we can call it without creating an object:
    // TextExtractionService::cleanText($text)
    public static function cleanText(string $text): string
    {
        // Replace any invalid UTF-8 bytes. MySQL refuses to save broken text.
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');

        // Remove control characters (like NUL bytes), but keep new lines and tabs.
        $text = preg_replace('/[^\P{Cc}\n\t]/u', '', $text);

        // Turn runs of spaces and tabs into one space, and trim each line.
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/ ?\n ?/', "\n", $text);

        // Turn 3 or more empty lines into just one empty line.
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    // Reads all the text out of a PDF.
    private function readPdf(string $fullPath): string
    {
        $parser = new Parser();
        $pdf = $parser->parseFile($fullPath);

        return $pdf->getText();
    }

    // Reads a TXT or CSV file.
    private function readTextFile(string $fullPath): string
    {
        $raw = file_get_contents($fullPath);

        if ($raw === false) {
            throw new \RuntimeException('Could not open the file.');
        }

        // Excel and old Notepad files are often "Windows-1252" instead of UTF-8.
        // Convert them so characters like accents are not damaged.
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        // Remove the invisible "BOM" marker that some editors put at the start of a file.
        return preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    }
}