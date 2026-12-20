<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Which sign-in methods the web panels offer (single row, edited by the
 * Super Admin). The vendor/supervisor mobile endpoints always use OTP.
 *
 * @property bool $password_enabled
 * @property bool $otp_enabled
 * @property bool $passkey_enabled
 * @property bool $two_factor_enabled
 * @property string $default_method
 */
class LoginSetting extends Model
{
    public const METHODS = ['password', 'otp'];

    protected $fillable = ['password_enabled', 'otp_enabled', 'passkey_enabled', 'two_factor_enabled', 'default_method'];

    protected $attributes = [
        'password_enabled' => true,
        'otp_enabled' => true,
        'passkey_enabled' => true,
        'two_factor_enabled' => true,
        'default_method' => 'password',
    ];

    protected function casts(): array
    {
        return [
            'password_enabled' => 'boolean',
            'otp_enabled' => 'boolean',
            'passkey_enabled' => 'boolean',
            'two_factor_enabled' => 'boolean',
        ];
    }

    /** The saved settings, or the defaults when none were saved yet. */
    public static function current(): self
    {
        return static::query()->first() ?? new static;
    }

    public function allows(string $method): bool
    {
        return match ($method) {
            'password' => $this->password_enabled,
            'otp' => $this->otp_enabled,
            'passkey' => $this->passkey_enabled,
            default => false,
        };
    }

    /** API shape used by the sign-in screens and the settings page. */
    public function present(): array
    {
        return [
            'methods' => [
                'password' => $this->password_enabled,
                'otp' => $this->otp_enabled,
                'passkey' => $this->passkey_enabled,
            ],
            'defaultMethod' => $this->allows($this->default_method) ? $this->default_method : ($this->password_enabled ? 'password' : 'otp'),
            'twoFactor' => $this->two_factor_enabled,
        ];
    }
}
