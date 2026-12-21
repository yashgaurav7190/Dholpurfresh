<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Notifications\OtpCodeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * One-time codes for sign in and for setting a password.
 *
 * Keeps the Node rules (6 digits, 10 minute expiry, one send per minute,
 * five sends then a 15 minute lock) and adds what was missing there: codes
 * are hashed at rest, expiry is actually enforced, and repeated wrong guesses
 * burn the code.
 */
class OtpService
{
    public function sendLoginCode(User $user): void
    {
        $cfg = config('dholpur.otp');
        $now = now();

        DB::transaction(function () use ($user, $cfg, $now) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($user->otp_attempts >= $cfg['max_sends']) {
                if ($user->otp_sent_at && $user->otp_sent_at->gt($now->subMinutes($cfg['lockout_minutes']))) {
                    throw new ApiException("OTP limit exceeded. Try again after {$cfg['lockout_minutes']} minutes.", 429);
                }
                $user->otp_attempts = 0;
            }

            if ($user->otp_sent_at && $user->otp_sent_at->gt($now->subSeconds($cfg['resend_cooldown_seconds']))) {
                throw new ApiException('OTP has been sent recently. Please wait 1 minute before trying again.', 429);
            }

            $code = $this->generate($user);
            $user->forceFill([
                'otp_hash' => Hash::make($code),
                'otp_attempts' => $user->otp_attempts + 1,
                'otp_failed_attempts' => 0,
                'otp_sent_at' => $now,
                'otp_expires_at' => $now->addMinutes($cfg['ttl_minutes']),
            ])->save();

            DB::afterCommit(fn () => $this->email($user, $code, 'login'));
        });
    }

    /**
     * Check a sign-in code. On success the code is consumed.
     */
    public function verifyLoginCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $user->otp_hash || ! $user->otp_expires_at || $user->otp_expires_at->isPast()) {
                return false;
            }

            if (! Hash::check($code, $user->otp_hash)) {
                $failed = $user->otp_failed_attempts + 1;
                $burn = $failed >= config('dholpur.otp.max_failed_attempts');
                $user->forceFill([
                    'otp_failed_attempts' => $failed,
                    'otp_hash' => $burn ? null : $user->otp_hash,
                    'otp_expires_at' => $burn ? null : $user->otp_expires_at,
                ])->save();

                return false;
            }

            $user->forceFill([
                'otp_hash' => null,
                'otp_expires_at' => null,
                'otp_failed_attempts' => 0,
                'otp_attempts' => 0,
                'last_login_at' => now(),
            ])->save();

            return true;
        });
    }

    public function sendPasswordCode(User $user): void
    {
        $ttl = config('dholpur.otp.ttl_minutes');
        $code = $this->generate($user);

        $user->forceFill([
            'password_otp_hash' => Hash::make($code),
            'password_otp_expires_at' => now()->addMinutes($ttl),
        ])->save();

        $this->email($user, $code, 'password');
    }

    public function consumePasswordCode(User $user, string $code): bool
    {
        if (! $user->password_otp_hash || ! $user->password_otp_expires_at
            || $user->password_otp_expires_at->isPast()
            || ! Hash::check($code, $user->password_otp_hash)) {
            return false;
        }

        $user->forceFill(['password_otp_hash' => null, 'password_otp_expires_at' => null])->save();

        return true;
    }

    private function email(User $user, string $code, string $purpose): void
    {
        if (! $this->isDemo($user) && $this->mobileCode($user) === null) {
            $user->notify(new OtpCodeNotification($code, $purpose, config('dholpur.otp.ttl_minutes')));
        }
    }

    private function generate(User $user): string
    {
        if (($mobile = $this->mobileCode($user)) !== null) {
            return $mobile;
        }

        $fixed = (string) config('dholpur.otp.fixed_code');
        if ($this->isDemo($user) && app()->environment('local') && preg_match('/^\d{6}$/', $fixed)) {
            return $fixed;
        }

        return (string) random_int(100000, 999999);
    }

    /**
     * Supervisors and vendors (mobile app) all use OTP_FIXED_CODE and are never
     * emailed. Null when it is empty: they then get random emailed codes.
     */
    private function mobileCode(User $user): ?string
    {
        if (! in_array($user->role, [Role::Supervisor, Role::Vendor], true)) {
            return null;
        }
        $code = (string) config('dholpur.otp.fixed_code');

        return preg_match('/^\d{6}$/', $code) ? $code : null;
    }

    /** Demo accounts use a reserved .test address that can't receive email. */
    private function isDemo(User $user): bool
    {
        return str_ends_with(mb_strtolower($user->email), '@'.config('dholpur.otp.demo_domain'));
    }
}
