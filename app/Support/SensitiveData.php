<?php

namespace App\Support;

/** Removes data that must never be stored and masks data that must never be displayed. */
final class SensitiveData
{
    private const FORBIDDEN_KEY = '/pass(word|wd|code)|pwd|secret|(card|cc)[_\-]?(num|no|number|cvv|cvc|exp)|cvv|cvc|csc|card[_\-]?holder|pan$|\bpin\b|ssn|social[_\-]?security|national[_\-]?id|passport|iban|routing[_\-]?n|account[_\-]?n(um|o)|auth[_\-]?token|access[_\-]?token|api[_\-]?key|\botp\b/i';

    private const PII_KEYS = [
        'em', 'ph', 'fn', 'ln', 'ge', 'db', 'ct', 'st', 'zp', 'country', 'external_id', 'client_ip_address',
        'email', 'phone', 'ip', 'emailAddress', 'phoneNumber', 'givenName', 'familyName', 'postalCode',
        'first_name', 'last_name', 'city', 'state', 'zip', 'date_of_birth',
    ];

    private const EMAIL = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';

    /**
     * Drops forbidden keys, redacts card numbers and e-mail addresses, and bounds size.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function sanitize(array $data, int $depth = 0): array
    {
        $clean = [];

        foreach (array_slice($data, 0, 200, true) as $key => $value) {
            if (is_string($key) && preg_match(self::FORBIDDEN_KEY, $key)) {
                continue;
            }
            if (is_array($value)) {
                if ($depth < 5) {
                    $clean[$key] = self::sanitize($value, $depth + 1);
                }

                continue;
            }
            $clean[$key] = is_string($value) || is_int($value) ? self::scalar($value) : $value;
        }

        return $clean;
    }

    /** Redacts secrets and personal data from query strings; drops credentials and fragments. */
    public static function cleanUrl(?string $url): ?string
    {
        $parts = $url ? parse_url($url) : false;
        if (! $parts || ! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        foreach ($query as $key => $value) {
            $text = is_string($value) ? $value : (string) json_encode($value);
            if (preg_match(self::FORBIDDEN_KEY, (string) $key)
                || preg_match('/^(token|code|key|session|email|e-?mail|phone|tel|mobile|name|firstname|lastname|address)$/i', (string) $key)
                || preg_match(self::EMAIL, $text)) {
                $query[$key] = 'redacted';
            }
        }

        $clean = $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '/')
            .($query ? '?'.http_build_query($query) : '');

        return mb_substr($clean, 0, 2048);
    }

    /**
     * Masks user data for display.
     *
     * @param  array<string, mixed>  $user
     * @return array<string, mixed>
     */
    public static function maskUser(array $user): array
    {
        return collect($user)
            ->map(fn ($value, $key) => $key === 'client_user_agent' ? $value : self::mask($value))
            ->all();
    }

    /**
     * Masks personal fields, hashed or not, anywhere in an outgoing payload.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function maskPayload(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_string($key) && in_array($key, self::PII_KEYS, true)) {
                $payload[$key] = self::mask($value);
            } elseif (is_array($value)) {
                $payload[$key] = self::maskPayload($value);
            }
        }

        return $payload;
    }

    /** Removes credential values from free text such as exception messages. @param list<string> $secrets */
    public static function scrub(string $text, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if (strlen($secret) >= 4) {
                $text = str_replace([$secret, rawurlencode($secret)], '[hidden]', $text);
            }
        }

        return (string) preg_replace('/((?:access_token|client_secret|refresh_token)=)[^&\s"\']+/i', '$1[hidden]', $text);
    }

    /**
     * @param  array<mixed>  $body
     * @param  list<string>  $secrets
     * @return array<mixed>
     */
    public static function scrubArray(array $body, array $secrets = []): array
    {
        array_walk_recursive($body, function (&$value) use ($secrets) {
            if (is_string($value)) {
                $value = mb_substr(self::scrub($value, $secrets), 0, 2000);
            }
        });

        return $body;
    }

    private static function mask(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::mask(...), $value);
        }

        $value = (string) $value;
        if (preg_match('/^[a-f0-9]{64}$/i', $value)) {
            return substr($value, 0, 6).'… (sha256)';
        }
        if (str_contains($value, '@')) {
            [$local, $domain] = explode('@', $value, 2);

            return mb_substr($local, 0, 1).'***@'.mb_substr($domain, 0, 1).'***';
        }
        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return preg_replace('/([.:])[^.:]*[.:][^.:]*$/', '$1***', $value);
        }

        return mb_strlen($value) <= 4 ? '***' : mb_substr($value, 0, 2).'***'.mb_substr($value, -2);
    }

    private static function scalar(string|int $value): string|int
    {
        if (is_string($value)) {
            $value = mb_substr($value, 0, 1000);
            if (preg_match(self::EMAIL, $value)) {
                return '[redacted]';
            }
        }

        $digits = preg_replace('/[ \-]/', '', (string) $value);

        return preg_match('/^(4\d{15}|5[1-5]\d{14}|2[2-7]\d{14}|3[47]\d{13}|6(?:011|5\d\d)\d{12})$/', $digits) && self::luhn($digits)
            ? '[redacted]'
            : $value;
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $digit) {
            $n = (int) $digit * ($i % 2 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return $sum % 10 === 0;
    }
}
