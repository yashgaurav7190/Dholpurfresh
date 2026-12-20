<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Http\Resources\UserResource;
use App\Models\LoginSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Finishes a sign-in once the first factor (password, OTP or passkey) is
 * verified: either issues the Sanctum token or, when the account has
 * two-factor authentication, hands out a short-lived challenge token that
 * POST /api/auth/two-factor-challenge exchanges for the real token.
 */
class LoginService
{
    private const CHALLENGE_MINUTES = 5;

    private const CHALLENGE_ATTEMPTS = 5;

    public function __construct(private HistoryLogger $history, private TwoFactorService $twoFactor) {}

    /**
     * The account a panel's sign-in screen may sign in. The Admin screen sends
     * role "Admin"; Super Admins use the same screen, so it matches both.
     */
    public function staffUser(string $email, string $role): ?User
    {
        $roles = match ($role) {
            'Admin', 'SuperAdmin' => [Role::Admin, Role::SuperAdmin],
            default => [Role::from($role)],
        };

        return User::where('email', strtolower(trim($email)))->ofRole(...$roles)->first();
    }

    public function matchesPanel(User $user, string $role): bool
    {
        return match ($role) {
            'Admin', 'SuperAdmin' => $user->hasAccountRole(Role::Admin, Role::SuperAdmin),
            default => $user->role->value === $role,
        };
    }

    /** Token response, or a two-factor challenge when the account needs one. */
    public function finish(User $user, Request $request, string $method, bool $allowTwoFactor = true, bool $includeRole = false): array
    {
        if ($allowTwoFactor && $user->hasTwoFactorEnabled() && LoginSetting::current()->two_factor_enabled) {
            $token = Str::random(60);
            Cache::put($this->challengeKey($token), [
                'user' => $user->id, 'method' => $method, 'includeRole' => $includeRole, 'attempts' => 0,
            ], now()->addMinutes(self::CHALLENGE_MINUTES));

            return [
                'message' => 'Enter the code from your authenticator app.',
                'twoFactorRequired' => true,
                'challengeToken' => $token,
            ];
        }

        return $this->issueToken($user, $request, $method, $includeRole);
    }

    /**
     * Exchange a challenge token plus a TOTP / recovery code for the real token.
     *
     * @return array|null null for a wrong code
     *
     * @throws ApiException when the challenge expired or ran out of attempts
     */
    public function completeChallenge(string $challengeToken, string $code, Request $request): ?array
    {
        $key = $this->challengeKey($challengeToken);
        $pending = Cache::get($key);
        $user = $pending ? User::find($pending['user']) : null;
        if (! $pending || ! $user || ! $user->isActive()) {
            Cache::forget($key);

            throw new ApiException('Your sign-in expired. Please sign in again.', 401);
        }

        if (! $this->twoFactor->verify($user, $code)) {
            $pending['attempts']++;
            $pending['attempts'] >= self::CHALLENGE_ATTEMPTS
                ? Cache::forget($key)
                : Cache::put($key, $pending, now()->addMinutes(self::CHALLENGE_MINUTES));

            return null;
        }

        Cache::forget($key);

        return $this->issueToken($user, $request, $pending['method'].' + 2FA', $pending['includeRole']);
    }

    private function issueToken(User $user, Request $request, string $method, bool $includeRole): array
    {
        $token = $user->createToken(
            substr($request->userAgent() ?? 'api', 0, 100),
            ['*'],
            ($m = config('sanctum.expiration')) ? now()->addMinutes((int) $m) : null,
        )->plainTextToken;

        $user->forceFill(['last_login_at' => now()])->save();

        $this->history->log($user, [
            'actionType' => 'LOGIN', 'targetType' => 'User', 'targetId' => $user->id,
            'message' => "User {$user->email} logged in ({$user->role->value}) with {$method}",
        ]);

        return array_filter([
            'message' => 'Account verified successfully',
            'token' => $token,
            'role' => $includeRole ? $user->role->value : null,
            'user' => new UserResource($user),
        ]);
    }

    private function challengeKey(string $token): string
    {
        return 'login-2fa:'.hash('sha256', $token);
    }
}
