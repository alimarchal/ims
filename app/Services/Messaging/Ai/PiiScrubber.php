<?php

namespace App\Services\Messaging\Ai;

/** Removes personal identifiers from text before it can leave the server. {placeholders} are kept (they are not data). */
final class PiiScrubber
{
    /** @param  list<string>  $denylist exact names/terms to redact */
    public function scrub(string $text, array $denylist = [], int $max = 4000): string
    {
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? '';
        $t = preg_replace('/[\p{L}0-9._%+-]+@[\p{L}0-9.-]+\.\p{L}{2,}/u', '[email]', $t) ?? $t;
        $t = preg_replace('~\b(?:https?://|www\.)\S+~iu', '[link]', $t) ?? $t;
        $t = preg_replace('/\b\d{5}[-\s]?\d{7}[-\s]?\d\b/u', '[id]', $t) ?? $t;
        $t = preg_replace_callback('/(?<![\w{])(?:\+|00)?\d[\d\s().-]{7,}\d(?![\w}])/u', fn ($m) => strlen(preg_replace('/\D/', '', $m[0]) ?? '') >= 9 ? '[number]' : $m[0], $t) ?? $t;
        $t = preg_replace('/\d{9,}/u', '[number]', $t) ?? $t;

        foreach ($denylist as $term) {
            if (mb_strlen($term) >= 3) {
                $t = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/iu', '[redacted]', $t) ?? $t;
            }
        }

        return mb_substr(trim($t), 0, $max);
    }
}
