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

    /** Bangladeshi mobile numbers need a leading 0 or 88, so Unix timestamps such as 1712345678 stay intact. */
    private const PHONE = '/(?<![\d\pL])(?:(?:(?:\+|00)?88[\s\-]?)0?|0)1[3-9]\d{2}[\s\-]?\d{3}[\s\-]?\d{3}(?!\d)|\+[1-9](?:[\s\-().]*\d){7,14}(?!\d)/u';

    private const PHONE_KEY = '/(^|[_\-\s.])(phone|mobile|telephone|tel|whatsapp|msisdn|cell)([_\-\s.]|$|no$|number$)/i';

    /** Identifiers and amounts are never treated as phone numbers. */
    private const NUMERIC_KEY = '/(^|[_\-\s.])(ids?|sku|code|number|no|ref|reference|invoice|value|price|amount|quantity|qty|total|subtotal|tax|shipping|discount|time|timestamp|date|version|t)$/i';

    /** @param list<string> $extra */
    public static function isBlockedKey(string $key, array $extra = []): bool
    {
        if (preg_match(self::FORBIDDEN_KEY, $key)) {
            return true;
        }
        $spaced = strtolower((string) preg_replace(['/([a-z\d])([A-Z])/', '/[^A-Za-z\d]+/'], ['$1 $2', ' '], $key));
        $squashed = str_replace(' ', '', $spaced);
        foreach ([...config('tracking.blocked_keys'), ...$extra] as $word) {
            $word = strtolower(trim((string) preg_replace('/[^A-Za-z\d]+/', ' ', $word)));
            if ($word === '') {
                continue;
            }
            $joined = str_replace(' ', '', $word);
            // Short words must stand alone: "nid" is not part of "unidentified".
            if (str_contains(" {$spaced} ", " {$word} ") || $squashed === $joined || (strlen($joined) >= 6 && str_contains($squashed, $joined))) {
                return true;
            }
        }

        return false;
    }

    public static function looksPersonal(string $text): bool
    {
        return (bool) (preg_match(self::EMAIL, $text) || preg_match(self::PHONE, self::latinDigits($text)));
    }

    /** Free text such as a log line: e-mail addresses, phone numbers and bearer tokens are replaced. */
    public static function redactText(string $text): string
    {
        return (string) (preg_replace(
            [self::EMAIL, self::PHONE, '/\b(Bearer\s+|access_token["\'=:\s\\\\]+)[A-Za-z0-9._\-|~+\/]{8,}/i'],
            ['[email]', '[phone]', '$1[token]'],
            $text,
        ) ?? '[unreadable log line removed]');
    }

    public static function latinDigits(string $text): string
    {
        return strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    /**
     * Drops blocked keys, redacts card numbers, phone numbers and e-mail addresses, and bounds size.
     *
     * @param  array<mixed>  $data
     * @param  list<string>  $blocked  Extra key names for this website.
     * @return array<mixed>
     */
    public static function sanitize(array $data, array $blocked = [], int $depth = 0, string $parent = ''): array
    {
        $clean = [];

        foreach (array_slice($data, 0, 200, true) as $key => $value) {
            if (is_string($key) && self::isBlockedKey($key, $blocked)) {
                continue;
            }
            if (is_array($value)) {
                if ($depth < 5) {
                    $clean[$key] = self::sanitize($value, $blocked, $depth + 1, is_string($key) ? $key : $parent);
                }

                continue;
            }
            $clean[$key] = is_string($value) || is_int($value) ? self::scalar($value, is_string($key) ? $key : $parent) : $value;
        }

        return $clean;
    }

    /** Redacts secrets and personal data from paths and query strings; drops credentials and fragments. @param list<string> $blocked */
    public static function cleanUrl(?string $url, array $blocked = []): ?string
    {
        $parts = $url ? parse_url($url) : false;
        if (! $parts || ! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        foreach ($query as $key => $value) {
            $text = is_string($value) ? $value : (string) json_encode($value);
            if (self::isBlockedKey((string) $key, $blocked)
                || preg_match('/^(token|code|key|session|email|e-?mail|phone|tel|mobile|name|firstname|lastname|address)$/i', (string) $key)
                || preg_match(self::PHONE_KEY, (string) $key)
                || preg_match(self::EMAIL, $text)
                || (! preg_match(self::NUMERIC_KEY, (string) $key) && preg_match(self::PHONE, self::latinDigits($text)))) {
                $query[$key] = 'redacted';
            }
        }

        $clean = $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .implode('/', array_map(fn ($part) => self::looksPersonal(rawurldecode($part)) ? 'redacted' : $part, explode('/', $parts['path'] ?? '/')))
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

    private static function scalar(string|int $value, string $key = ''): string|int
    {
        if (is_string($value)) {
            $value = mb_substr($value, 0, 1000);
            if (preg_match(self::EMAIL, $value)) {
                return '[redacted]';
            }
        }
        $latin = self::latinDigits((string) $value);
        if (preg_match(self::PHONE_KEY, $key) && preg_match_all('/\d/', $latin) >= 7) {
            return '[redacted]';
        }
        if (! preg_match(self::NUMERIC_KEY, $key) && preg_match(self::PHONE, $latin)) {
            $value = (string) preg_replace(self::PHONE, '[redacted]', $latin);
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
