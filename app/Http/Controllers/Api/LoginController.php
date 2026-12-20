<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\PasskeySigninRequest;
use App\Http\Requests\Auth\PasswordSigninRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Models\LoginSetting;
use App\Models\User;
use App\Services\HistoryLogger;
use App\Services\LoginService;
use App\Services\OtpService;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Web-panel sign-in with a password or a passkey, the two-factor step, and
 * password reset by emailed code. OTP sign-in stays in AuthController.
 */
class LoginController extends Controller
{
    public function __construct(
        private LoginService $login,
        private PasskeyService $passkeys,
        private OtpService $otp,
        private HistoryLogger $history,
    ) {}

    /** GET /api/auth/login-options — what the sign-in screens should offer. */
    public function options(): JsonResponse
    {
        return response()->json(LoginSetting::current()->present());
    }

    /** POST /api/auth/signin-password {email, password, role} */
    public function password(PasswordSigninRequest $request): JsonResponse
    {
        $this->ensureEnabled('password');
        $user = $this->login->staffUser($request->string('email'), $request->string('role'));

        // Hash even for unknown accounts so timing does not reveal which emails exist.
        $valid = Hash::check((string) $request->input('password'), $user?->password ?? Hash::make('no-account'));
        if (! $user || ! $user->password || ! $valid) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }
        if (! $user->isActive()) {
            return $this->inactive($user);
        }

        return response()->json($this->login->finish($user, $request, 'password'));
    }

    /** POST /api/auth/passkey/options — a WebAuthn challenge for signing in. */
    public function passkeyOptions(): JsonResponse
    {
        $this->ensureEnabled('passkey');

        return response()->json($this->passkeys->authenticationOptions());
    }

    /** POST /api/auth/passkey/signin {challengeId, credential, role} */
    public function passkey(PasskeySigninRequest $request): JsonResponse
    {
        $this->ensureEnabled('passkey');
        $user = $this->passkeys->authenticate($request->string('challengeId'), json_encode($request->input('credential')));
        if (! $user || ! $this->login->matchesPanel($user, $request->string('role'))) {
            return response()->json(['message' => 'This passkey is not registered for this panel.'], 401);
        }
        if (! $user->isActive()) {
            return $this->inactive($user);
        }

        // A passkey is already two factors (device + biometric/PIN).
        return response()->json($this->login->finish($user, $request, 'passkey', allowTwoFactor: false));
    }

    /** POST /api/auth/two-factor-challenge {challengeToken, code} */
    public function twoFactorChallenge(TwoFactorChallengeRequest $request): JsonResponse
    {
        $result = $this->login->completeChallenge($request->string('challengeToken'), (string) $request->input('code'), $request);

        return $result
            ? response()->json($result)
            : response()->json(['message' => 'Invalid authentication code.'], 401);
    }

    /** POST /api/auth/forgot-password {email, role} — emails a code to set a new password. */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->ensureEnabled('password');
        $user = $this->login->staffUser($request->string('email'), $request->string('role'));

        if ($user && $user->isActive()) {
            if (! Cache::add("password-reset-sent:{$user->id}", true, now()->addMinute())) {
                return response()->json(['message' => 'A code was sent recently. Please wait 1 minute before trying again.'], 429);
            }
            $this->otp->sendPasswordCode($user);
        }

        return response()->json(['message' => 'If the account exists, a code has been sent to its email.']);
    }

    /** POST /api/auth/reset-password {email, role, otp, password, password_confirmation} */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->ensureEnabled('password');
        $user = $this->login->staffUser($request->string('email'), $request->string('role'));
        if (! $user || ! $user->isActive() || ! $this->otp->consumePasswordCode($user, (string) $request->input('otp'))) {
            return response()->json(['message' => 'Invalid or expired code.'], 400);
        }

        $user->password = $request->input('password');
        $user->save();
        $user->tokens()->delete(); // sign out every other device

        $this->history->log($user, [
            'actionType' => 'UPDATE', 'targetType' => 'User', 'targetId' => $user->id,
            'message' => "User {$user->email} reset their password",
        ]);

        return response()->json(['message' => 'Password updated. You can now sign in with it.']);
    }

    private function ensureEnabled(string $method): void
    {
        if (! LoginSetting::current()->allows($method)) {
            abort(response()->json(['message' => match ($method) {
                'password' => 'Password sign-in is disabled.',
                'passkey' => 'Passkey sign-in is disabled.',
                default => 'This sign-in method is disabled.',
            }], 403));
        }
    }

    private function inactive(User $user): JsonResponse
    {
        return response()->json([
            'message' => $user->deleted
                ? 'Your account has been deleted. Please contact support.'
                : 'Your account is disabled. Please contact support.',
        ], 403);
    }
}
