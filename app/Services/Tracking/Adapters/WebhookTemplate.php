<?php

namespace App\Services\Tracking\Adapters;

/**
 * A JSON document with {{path}} placeholders. Values come only from the standard webhook
 * payload, whose identifiers are already hashed. Nothing is evaluated.
 */
final class WebhookTemplate
{
    private const PLACEHOLDER = '/\{\{\s*([^{}]*?)\s*\}\}/';

    public static function error(string $template): ?string
    {
        $data = json_decode($template, true, 20);
        if (! is_array($data)) {
            return 'The template is not a valid JSON object. Put quotes around each {{placeholder}}.';
        }
        preg_match_all(self::PLACEHOLDER, $template, $matches);
        foreach ($matches[1] as $path) {
            if (! preg_match('/^(type|test|event(\.[A-Za-z0-9_]+){1,6})$/', $path)) {
                return "\"{{{$path}}}\" is not a known placeholder. Use type, test or a path that starts with event.";
            }
        }

        return null;
    }

    /** @param array<string, mixed> $payload @return array<mixed> */
    public static function render(string $template, array $payload): array
    {
        $data = json_decode((string) json_encode($payload), true);

        return self::fill((array) json_decode($template, true, 20), $data);
    }

    /** @param array<mixed> $node @param array<string, mixed> $data @return array<mixed> */
    private static function fill(array $node, array $data): array
    {
        return array_map(function ($value) use ($data) {
            if (is_array($value)) {
                return self::fill($value, $data);
            }
            if (! is_string($value)) {
                return $value;
            }
            // Alone in its string, a placeholder keeps its type: numbers stay numbers.
            if (preg_match('/^\{\{\s*([^{}]*?)\s*\}\}$/', $value, $m)) {
                return data_get($data, $m[1]);
            }

            return preg_replace_callback(self::PLACEHOLDER, function ($m) use ($data) {
                $found = data_get($data, $m[1]);

                return is_scalar($found) ? (string) $found : '';
            }, $value);
        }, $node);
    }
}
