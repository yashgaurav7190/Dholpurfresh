<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Security\StorePasskeyRequest;
use App\Http\Requests\Security\TwoFactorCodeRequest;
use App\Models\LoginSetting;
use App\Services\HistoryLogger;
use App\Services\PasskeyService;
use App\Services\TwoFactorService;
use App\Support\Json;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\LaravelPasskeys\Models\Passkey;

/**
 * "My Profile → Security": the signed-in user's own two-factor
 * authentication and passkeys (/api/auth/security/*).
 */
class SecurityController extends Controller
{
    public function __construct(
        private TwoFactorService $twoFactor,
        private PasskeyService $passkeys,
        private HistoryLogger $history,
    ) {}

    /** GET /api/auth/security */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'hasPassword' => $user->password !== null,
            'twoFactor' => [
                'enabled' => $user->hasTwoFactorEnabled(),
                'pending' => $user->two_factor_secret !== null && ! $user->two_factor_confirmed_at,
                'confirmedAt' => Json::iso($user->two_factor_confirmed_at),
                'recoveryCodesLeft' => $this->twoFactor->remainingRecoveryCodes($user),
            ],
            'passkeys' => $user->passkeys()->latest()->get()->map(fn (Passkey $p) => $this->presentPasskey($p))->values(),
            'settings' => LoginSetting::current()->present(),
        ]);
    }

    /** POST /api/auth/security/two-factor — new secret + QR code (not active until confirmed). */
    public function startTwoFactor(Request $request): JsonResponse
    {
        $this->ensureTwoFactorAvailable();
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            return response()->json(['message' => 'Two-factor authentication is already on.'], 409);
        }

        return response()->json($this->twoFactor->begin($user));
    }

    /** POST /api/auth/security/two-factor/confirm {code} — returns the recovery codes once. */
    public function confirmTwoFactor(TwoFactorCodeRequest $request): JsonResponse
    {
        $this->ensureTwoFactorAvailable();
        $user = $request->user();
        $codes = $this->twoFactor->confirm($user, (string) $request->input('code'));
        if ($codes === null) {
            return response()->json(['message' => 'Invalid code. Check the time on your phone and try again.'], 400);
        }
        $this->log($user, 'turned on two-factor authentication');

        return response()->json(['message' => 'Two-factor authentication is on.', 'recoveryCodes' => $codes]);
    }

    /** POST /api/auth/security/two-factor/recovery-codes {code} */
    public function regenerateRecoveryCodes(TwoFactorCodeRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->twoFactor->verify($user, (string) $request->input('code'))) {
            return response()->json(['message' => 'Invalid authentication code.'], 400);
        }
        $this->log($user, 'generated new two-factor recovery codes');

        return response()->json(['message' => 'New recovery codes generated.', 'recoveryCodes' => $this->twoFactor->regenerateRecoveryCodes($user)]);
    }

    /** DELETE /api/auth/security/two-factor {code} — a current code is needed to turn it off. */
    public function disableTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactorEnabled() && ! $this->twoFactor->verify($user, (string) $request->input('code'))) {
            return response()->json(['message' => 'Invalid authentication code.'], 400);
        }
        $wasOn = $user->hasTwoFactorEnabled();
        $this->twoFactor->disable($user);
        if ($wasOn) {
            $this->log($user, 'turned off two-factor authentication');
        }

        return response()->json(['message' => 'Two-factor authentication is off.']);
    }

    /** POST /api/auth/security/passkeys/options */
    public function passkeyOptions(Request $request): JsonResponse
    {
        $this->ensurePasskeysAvailable();

        return response()->json($this->passkeys->registrationOptions($request->user()));
    }

    /** POST /api/auth/security/passkeys {challengeId, credential, name} */
    public function storePasskey(StorePasskeyRequest $request): JsonResponse
    {
        $this->ensurePasskeysAvailable();
        $user = $request->user();
        $passkey = $this->passkeys->register($user, $request->string('challengeId'), json_encode($request->input('credential')), $request->string('name'));
        $this->log($user, "added the passkey \"{$passkey->name}\"");

        return response()->json(['message' => 'Passkey added.', 'passkey' => $this->presentPasskey($passkey)], 201);
    }

    /** DELETE /api/auth/security/passkeys/{id} — own passkeys only (404 otherwise). */
    public function destroyPasskey(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $passkey = $user->passkeys()->findOrFail($id);
        $passkey->delete();
        $this->log($user, "removed the passkey \"{$passkey->name}\"");

        return response()->json(['message' => 'Passkey removed.']);
    }

    private function presentPasskey(Passkey $passkey): array
    {
        return [
            '_id' => $passkey->id,
            'name' => $passkey->name,
            'createdAt' => Json::iso($passkey->created_at),
            'lastUsedAt' => Json::iso($passkey->last_used_at),
        ];
    }

    private function ensureTwoFactorAvailable(): void
    {
        if (! LoginSetting::current()->two_factor_enabled) {
            abort(response()->json(['message' => 'Two-factor authentication is disabled by the administrator.'], 403));
        }
    }

    private function ensurePasskeysAvailable(): void
    {
        if (! LoginSetting::current()->passkey_enabled) {
            abort(response()->json(['message' => 'Passkeys are disabled by the administrator.'], 403));
        }
    }

    private function log($user, string $what): void
    {
        $this->history->log($user, [
            'actionType' => 'UPDATE', 'targetType' => 'User', 'targetId' => $user->id,
            'message' => "User {$user->email} {$what}",
        ]);
    }
}
