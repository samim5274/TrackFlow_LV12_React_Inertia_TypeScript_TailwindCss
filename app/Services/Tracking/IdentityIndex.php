<?php

namespace App\Services\Tracking;

/**
 * Keyed hashes of email and phone, so one person's events can be found without decrypting
 * every row. The key is separate from the hashes sent to platforms, which are not secret.
 */
class IdentityIndex
{
    public function __construct(private readonly UserDataNormalizer $normalizer) {}

    /** @param array<string, string> $user @return array{user_keys:?string, email_index:?string, phone_index:?string} */
    public function columns(array $user, ?string $countryCode): array
    {
        $hashed = $this->normalizer->hashedMetaStyle(array_intersect_key($user, ['em' => 1, 'ph' => 1]), $countryCode);
        $keys = array_keys($user);
        sort($keys);

        return [
            // Names only, for the data quality page.
            'user_keys' => mb_substr(implode(',', $keys), 0, 255) ?: null,
            'email_index' => isset($hashed['em']) ? $this->index('em', $hashed['em']) : null,
            'phone_index' => isset($hashed['ph']) ? $this->index('ph', $hashed['ph']) : null,
        ];
    }

    public function email(string $email): ?string
    {
        $hash = $this->normalizer->hashedMetaStyle(['em' => $email], null)['em'] ?? null;

        return $hash ? $this->index('em', $hash) : null;
    }

    public function phone(string $phone, ?string $countryCode): ?string
    {
        $hash = $this->normalizer->hashedMetaStyle(['ph' => $phone], $countryCode)['ph'] ?? null;

        return $hash ? $this->index('ph', $hash) : null;
    }

    private function index(string $type, string $hash): string
    {
        $key = config('tracking.identity_index_key') ?: hash_hkdf('sha256', (string) config('app.key'), 32, 'trackflow-identity-index');

        return hash_hmac('sha256', $type.'|'.$hash, $key);
    }
}
