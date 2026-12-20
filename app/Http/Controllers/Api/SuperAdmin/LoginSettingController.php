<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdateLoginSettingsRequest;
use App\Models\LoginSetting;
use App\Services\HistoryLogger;
use Illuminate\Http\JsonResponse;

/** Super Admin: which sign-in methods the web panels offer. */
class LoginSettingController extends Controller
{
    public function __construct(private HistoryLogger $history) {}

    /** GET /api/super-admin/login-settings */
    public function show(): JsonResponse
    {
        return response()->json(['settings' => LoginSetting::current()->present()]);
    }

    /** PUT /api/super-admin/login-settings */
    public function update(UpdateLoginSettingsRequest $request): JsonResponse
    {
        $setting = LoginSetting::current();
        $before = $setting->present();
        $setting->fill([
            'password_enabled' => $request->boolean('passwordEnabled'),
            'otp_enabled' => $request->boolean('otpEnabled'),
            'passkey_enabled' => $request->boolean('passkeyEnabled'),
            'two_factor_enabled' => $request->boolean('twoFactorEnabled'),
            'default_method' => $request->input('defaultMethod'),
        ])->save();

        $this->history->log($request->user(), [
            'actionType' => 'UPDATE', 'targetType' => 'LoginSetting', 'targetId' => $setting->id,
            'before' => $before, 'after' => $setting->present(),
            'message' => 'Login settings updated.',
        ]);

        return response()->json(['message' => 'Login settings saved.', 'settings' => $setting->present()]);
    }
}
