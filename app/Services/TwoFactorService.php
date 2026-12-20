<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Authenticator-app (TOTP) two-factor authentication.
 *
 * The secret is encrypted at rest; recovery codes are shown once and only
 * their hashes are stored. A TOTP code can be used once (replay guard).
 */
class TwoFactorService
{
    private const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Start (or restart) setup: a new unconfirmed secret replaces any previous one.
     *
     * @return array{secret: string, otpauthUrl: string, qrCode: string}
     */
    public function begin(User $user): array
    {
        $secret = $this->google2fa->generateSecretKey(32);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $url = $this->google2fa->getQRCodeUrl(config('passkeys.relying_party.name', 'DholpurFresh'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return [
            'secret' => $secret,
            'otpauthUrl' => $url,
            'qrCode' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ];
    }

    /**
     * Confirm setup with a code from the app.
     *
     * @return list<string>|null the recovery codes, or null for a wrong code
     */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || $user->two_factor_confirmed_at || ! $this->verifyTotp($user, $code)) {
            return null;
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /** A current TOTP code or an unused recovery code (which is then spent). */
    public function verify(User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }
        $code = trim($code);

        return preg_match('/^\d{6}$/', $code) ? $this->verifyTotp($user, $code) : $this->useRecoveryCode($user, $code);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODES))
            ->map(fn () => strtolower(Str::random(5).'-'.Str::random(5)))
            ->all();
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes)])->save();

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    private function verifyTotp(User $user, string $code): bool
    {
        // Laravel's clock (not time()) so tests can travel; 30 s steps, ±1 step of drift.
        $step = intdiv(now()->getTimestamp(), 30);
        if (! preg_match('/^\d{6}$/', $code) || ! $this->google2fa->verifyKey($user->two_factor_secret, $code, 1, $step)) {
            return false;
        }

        // Each code works once: the window is 3 × 30 s, so remember it for 2 minutes.
        return Cache::add("2fa-used:{$user->id}:{$code}", true, now()->addMinutes(2));
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $hashes = $user->two_factor_recovery_codes ?? [];
        foreach ($hashes as $i => $hash) {
            if (Hash::check(strtolower($code), $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }
}
