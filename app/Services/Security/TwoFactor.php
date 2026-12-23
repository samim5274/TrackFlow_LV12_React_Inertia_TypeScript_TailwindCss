<?php

namespace App\Services\Security;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Time-based one-time passwords (RFC 6238: SHA-1, 6 digits, 30 seconds) and recovery codes. */
class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function begin(User $user): void
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
    }

    /** @return list<string>|null New recovery codes, or null when the code is wrong. */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->hasTwoFactor() || ! $this->verifyCode($user, $code)) {
            return null;
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->newRecoveryCodes($user);
    }

    /** @return list<string> */
    public function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $codes)])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }

    /** Accepts an app code or an unused recovery code. Each works once. */
    public function verify(User $user, string $input): bool
    {
        $input = Str::lower(trim($input));
        if (preg_match('/^\d{3}\s?\d{3}$/', $input)) {
            return $this->verifyCode($user, $input);
        }

        return DB::transaction(function () use ($user, $input) {
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            $codes = $fresh->two_factor_recovery_codes ?? [];
            $left = array_values(array_filter($codes, fn ($hash) => ! hash_equals($hash, $this->hash($input))));
            if (count($left) === count($codes)) {
                return false;
            }

            return $fresh->forceFill(['two_factor_recovery_codes' => $left])->save();
        });
    }

    private function verifyCode(User $user, string $code): bool
    {
        $code = (string) preg_replace('/\s/', '', $code);
        $step = intdiv(now()->getTimestamp(), 30);
        if (! $user->two_factor_secret) {
            return false;
        }
        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if (hash_equals(self::code($user->two_factor_secret, $candidate), $code)) {
                // Atomic, so an observed code cannot be used a second time.
                return (bool) User::query()->whereKey($user->id)
                    ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $candidate))
                    ->update(['two_factor_last_step' => $candidate]);
            }
        }

        return false;
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($byte) => chr((int) bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** An image URI for authenticator apps. */
    public function qrCode(User $user): string
    {
        $label = rawurlencode('TrackFlow:'.$user->email);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))
            ->writeString("otpauth://totp/{$label}?secret={$user->two_factor_secret}&issuer=TrackFlow");

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, 'recovery|'.config('app.key'));
    }
}
