<?php

namespace App\Http\Requests\SuperAdmin;

use App\Http\Requests\ApiRequest;
use App\Models\LoginSetting;
use Illuminate\Validation\Validator;

class UpdateLoginSettingsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'passwordEnabled' => ['required', 'boolean'],
            'otpEnabled' => ['required', 'boolean'],
            'passkeyEnabled' => ['required', 'boolean'],
            'twoFactorEnabled' => ['required', 'boolean'],
            'defaultMethod' => ['required', 'string', 'in:'.implode(',', LoginSetting::METHODS)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            // Passkeys need an earlier sign-in to register, so one of these must stay on.
            if (! $this->boolean('passwordEnabled') && ! $this->boolean('otpEnabled')) {
                $validator->errors()->add('passwordEnabled', 'Keep password or email OTP sign-in enabled, otherwise nobody can sign in.');
            }
            if (! $this->boolean($this->input('defaultMethod').'Enabled')) {
                $validator->errors()->add('defaultMethod', 'The default sign-in method must be enabled.');
            }
        }];
    }
}
