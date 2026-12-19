<?php

namespace App\Services\Messaging;

/** Fills {placeholders}. Unknown/missing placeholders become empty text (and are reported by missing()). */
final class TemplateRenderer
{
    public static function render(string $text, array $vars): string
    {
        return trim((string) preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($vars): string {
            $v = $vars[$m[1]] ?? '';

            return is_scalar($v) ? (string) $v : '';
        }, $text));
    }

    /** Placeholders of a text in order of first appearance. @return list<string> */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** @return list<string> placeholders that are not supported at all */
    public static function unknown(string $text): array
    {
        return array_values(array_diff(self::placeholders($text), array_keys(TemplateDefaults::PLACEHOLDERS)));
    }

    /** @return array<string, string> sample values for the live preview */
    public static function samples(): array
    {
        return array_map(fn (array $p) => $p['sample'], TemplateDefaults::PLACEHOLDERS);
    }
}
