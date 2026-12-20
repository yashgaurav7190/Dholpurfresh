<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Http\Requests\Auth\SigninRequest;
use App\Http\Requests\Auth\VendorSupervisorSigninRequest;
use App\Http\Requests\Auth\VendorSupervisorVerifyRequest;
use App\Http\Requests\Auth\VerifyAccountRequest;
use App\Http\Requests\Auth\VerifyPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\LoginSetting;
use App\Models\MaintenanceSetting;
use App\Models\User;
use App\Services\HistoryLogger;
use App\Services\LoginService;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Email OTP sign-in, issuing Sanctum tokens. Endpoints and payloads match
 * /api/auth/* of the Node app. The web panels' OTP flow can be switched off
 * in the login settings and is followed by the two-factor step when the
 * account has it; the vendor/supervisor mobile flow is always available.
 * Password and passkey sign-in live in LoginController.
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp, private HistoryLogger $history, private LoginService $login) {}

    /** POST /api/auth — token check used by the layouts on every page load. */
    public function check(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role === Role::SubAdmin && MaintenanceSetting::enabled()) {
            return response()->json(['message' => 'The application is under maintenance. Please try again later.'], 423);
        }

        return response()->json([
            'message' => 'Authorized',
            'user' => new UserResource($user),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ]);
    }

    /** POST /api/auth/signin — request an OTP for a web panel role. */
    public function signin(SigninRequest $request): JsonResponse
    {
        if ($disabled = $this->otpDisabled()) {
            return $disabled;
        }
        $user = $this->login->staffUser($request->string('email'), $request->string('role'));
        if (! $user) {
            return response()->json(['message' => 'User not found'], 404);
        }
        if (! $user->isActive()) {
            return $this->inactive($user);
        }
        $this->otp->sendLoginCode($user);

        return response()->json(['message' => 'OTP sent successfully']);
    }

    /** POST /api/auth/verify-account */
    public function verifyAccount(VerifyAccountRequest $request): JsonResponse
    {
        if ($disabled = $this->otpDisabled()) {
            return $disabled;
        }
        $user = $this->login->staffUser($request->string('email'), $request->string('role'));

        return $this->completeLogin($user, (string) $request->input('otp'), $request);
    }

    /** POST /api/auth/vendor-supervisor-signin */
    public function vendorSupervisorSignin(VendorSupervisorSigninRequest $request): JsonResponse
    {
        $user = User::where('email', $request->input('email'))->first();
        if (! $user) {
            return response()->json(['message' => 'User not found'], 404);
        }
        if (! $user->hasAccountRole(Role::Vendor, Role::Supervisor)) {
            return response()->json(['message' => 'Invalid Mail'], 403);
        }
        if (! $user->isActive()) {
            return $user->role === Role::Vendor && ! $user->deleted
                ? response()->json(['message' => 'This Vendor account is disabled. Please contact support.'], 403)
                : $this->inactive($user);
        }
        $this->otp->sendLoginCode($user);

        return response()->json(['message' => 'OTP sent successfully', 'role' => $user->role->value]);
    }

    /** POST /api/auth/vendor-supervisor-verify-account */
    public function vendorSupervisorVerifyAccount(VendorSupervisorVerifyRequest $request): JsonResponse
    {
        $user = User::where('email', $request->input('email'))->ofRole(Role::Vendor, Role::Supervisor)->first();

        return $this->completeLogin($user, (string) $request->input('otp'), $request, includeRole: true);
    }

    /** POST /api/auth/logout — revokes the current token. */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();
        $this->history->log($user, [
            'actionType' => 'LOGOUT', 'targetType' => 'User', 'targetId' => $user->id,
            'message' => "User {$user->email} logged out ({$user->role->value})",
        ]);

        return response()->json(['message' => 'Logged out successfully.']);
    }

    /** POST /api/auth/verify-password — re-auth gate for sensitive pages. */
    public function verifyPassword(VerifyPasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->role->isStaff()) {
            return response()->json(['message' => 'Access denied.'], 403);
        }
        if (! $user->password || ! Hash::check((string) $request->input('password'), $user->password)) {
            return response()->json(['message' => 'Invalid password.'], 401);
        }

        return response()->json(['message' => 'Password verified.']);
    }

    /** POST /api/auth/send-set-password-otp (also /api/sub-admin/...) */
    public function sendSetPasswordOtp(Request $request): JsonResponse
    {
        $this->otp->sendPasswordCode($request->user());

        return response()->json(['message' => 'OTP sent successfully to your registered email.']);
    }

    /** POST /api/auth/set-or-update-password (also /api/sub-admin/...) */
    public function setOrUpdatePassword(SetPasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->otp->consumePasswordCode($user, (string) $request->input('passwordOtp'))) {
            return response()->json(['message' => 'Invalid or expired OTP.'], 400);
        }
        $user->password = $request->input('newPassword');
        $user->save();
        $this->history->log($user, [
            'actionType' => 'UPDATE', 'targetType' => 'User', 'targetId' => $user->id,
            'message' => "User {$user->email} set a new password",
        ]);

        return response()->json(['message' => 'Password set/updated successfully ✅']);
    }

    private function completeLogin(?User $user, string $otp, Request $request, bool $includeRole = false): JsonResponse
    {
        if (! $user || ! $this->otp->verifyLoginCode($user, $otp)) {
            return response()->json(['message' => 'Invalid credentials or OTP'], 401);
        }
        if (! $user->isActive()) {
            return $this->inactive($user);
        }

        // The mobile client has no two-factor screen; the web panels do.
        return response()->json($this->login->finish($user, $request, 'email OTP', allowTwoFactor: ! $includeRole, includeRole: $includeRole));
    }

    private function otpDisabled(): ?JsonResponse
    {
        return LoginSetting::current()->otp_enabled
            ? null
            : response()->json(['message' => 'Email code sign-in is disabled. Please sign in with your password.'], 403);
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
