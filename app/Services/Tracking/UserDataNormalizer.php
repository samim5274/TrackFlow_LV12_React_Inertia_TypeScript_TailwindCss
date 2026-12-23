<?php

namespace App\Services\Tracking;

/** Canonicalises incoming identifiers and applies each platform's documented hashing rules. */
class UserDataNormalizer
{
    private const ALIASES = [
        'email' => 'em', 'phone' => 'ph', 'phone_number' => 'ph', 'first_name' => 'fn', 'last_name' => 'ln',
        'gender' => 'ge', 'date_of_birth' => 'db', 'city' => 'ct', 'state' => 'st', 'zip' => 'zp',
        'postal_code' => 'zp', 'user_id' => 'external_id', 'ip' => 'client_ip_address', 'user_agent' => 'client_user_agent',
        'ScCid' => 'sc_click_id', 'scid' => 'sc_cookie1',
    ];

    private const ALLOWED = [
        'em', 'ph', 'fn', 'ln', 'ge', 'db', 'ct', 'st', 'zp', 'country', 'external_id',
        'client_ip_address', 'client_user_agent', 'fbp', 'fbc', 'ttclid', 'ttp', 'gclid', 'gbraid', 'wbraid',
        'sc_click_id', 'sc_cookie1',
    ];

    /**
     * Unknown keys are dropped: this is an allowlist.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function canonicalize(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $key = self::ALIASES[$key] ?? $key;
            if (is_array($value)) {
                $value = $value[0] ?? null;
            }
            if (in_array($key, self::ALLOWED, true) && is_scalar($value) && trim((string) $value) !== '') {
                $out[$key] = mb_substr(trim((string) $value), 0, 1000);
            }
        }

        return $out;
    }

    /**
     * Meta and Snapchat share these rules: normalise, then SHA-256.
     *
     * @param  array<string, string>  $user
     * @return array<string, string>
     */
    public function hashedMetaStyle(array $user, ?string $countryCode): array
    {
        $out = [];
        foreach (['em', 'ph', 'fn', 'ln', 'ge', 'db', 'ct', 'st', 'zp', 'country', 'external_id'] as $key) {
            if (! isset($user[$key])) {
                continue;
            }
            $value = $user[$key];
            if ($this->isHashed($value)) {
                $out[$key] = strtolower($value);

                continue;
            }
            $normal = match ($key) {
                'em' => $this->email($value),
                'ph' => $this->phoneDigits($value, $countryCode),
                'fn', 'ln' => $this->letters($value, true),
                'ge' => in_array($g = mb_substr(mb_strtolower($value), 0, 1), ['f', 'm'], true) ? $g : '',
                'db' => $this->birthDate($value),
                'ct', 'st' => $this->letters($value, false),
                'zp' => $this->zip($value, $user['country'] ?? null),
                'country' => preg_match('/^[a-z]{2}$/i', $value) ? strtolower($value) : '',
                default => $value,
            };
            if ($normal !== '') {
                $out[$key] = hash('sha256', $normal);
            }
        }

        return $out;
    }

    public function hashEmail(string $value): ?string
    {
        return $this->hash($value, $this->email($value));
    }

    /** Google removes dots and "+suffix" for Gmail addresses only. */
    public function hashGoogleEmail(string $value): ?string
    {
        $email = $this->email($value);
        if (preg_match('/^([^@]+)@(gmail|googlemail)\.com$/', $email, $m)) {
            $email = str_replace('.', '', explode('+', $m[1])[0]).'@'.$m[2].'.com';
        }

        return $this->hash($value, $email);
    }

    /** SHA-256 of the E.164 number including "+", used by Google and TikTok. */
    public function hashE164(string $value, ?string $countryCode): ?string
    {
        $digits = $this->phoneDigits($value, $countryCode);

        return $this->hash($value, preg_match('/^[1-9]\d{6,14}$/', $digits) ? '+'.$digits : '');
    }

    public function hashPlain(string $value): ?string
    {
        return $this->hash($value, trim($value));
    }

    public function hashName(string $value): ?string
    {
        return $this->hash($value, $this->letters($value, true));
    }

    public function isHashed(string $value): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/i', $value);
    }

    /** International digits without "+". A local number gets the website's country code. */
    public function phoneDigits(string $value, ?string $countryCode): string
    {
        $value = strtr($value, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        // "+880 (0)1712…" shows a trunk zero that is not part of the international number.
        $value = str_replace('(0)', '', $value);
        $international = str_starts_with(trim($value), '+') || str_starts_with(trim($value), '00');
        $digits = ltrim((string) preg_replace('/\D/', '', $value), '0');
        $hadTrunkZero = ! $international && str_starts_with((string) preg_replace('/\D/', '', $value), '0');

        if ($international || ! $countryCode || $digits === '') {
            return $digits;
        }

        return $hadTrunkZero || ! str_starts_with($digits, $countryCode) || strlen($digits) <= 10
            ? $countryCode.$digits
            : $digits;
    }

    private function hash(string $original, string $normal): ?string
    {
        if ($this->isHashed($original)) {
            return strtolower($original);
        }

        return $normal === '' ? null : hash('sha256', $normal);
    }

    private function email(string $value): string
    {
        $email = mb_strtolower(trim($value));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    private function letters(string $value, bool $keepSpaces): string
    {
        $value = (string) preg_replace('/[^\p{L}\p{M}\p{N}\s]/u', '', mb_strtolower($value));

        return $keepSpaces ? trim((string) preg_replace('/\s+/u', ' ', $value)) : (string) preg_replace('/\s+/u', '', $value);
    }

    private function birthDate(string $value): string
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        return strlen($digits) === 8 && checkdate((int) substr($digits, 4, 2), (int) substr($digits, 6, 2), (int) substr($digits, 0, 4))
            ? $digits
            : '';
    }

    private function zip(string $value, ?string $country): string
    {
        $zip = (string) preg_replace('/[\s\-]/', '', mb_strtolower($value));

        return strtolower((string) $country) === 'us' ? substr($zip, 0, 5) : $zip;
    }
}
