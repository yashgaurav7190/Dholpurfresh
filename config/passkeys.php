<?php

use App\Models\User;
use App\Support\PasskeyCeremonyFactory;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;

/*
| spatie/laravel-passkeys. The package's session-based routes are not used:
| App\Services\PasskeyService keeps WebAuthn challenges in the cache so the
| token-based API stays stateless.
|
| The relying party id must be the host the browser shows (no port, no IP
| address): "localhost" locally, the real domain (served over HTTPS) in
| production.
*/
return [
    'redirect_to_after_login' => '/',

    'actions' => [
        'generate_passkey_register_options' => GeneratePasskeyRegisterOptionsAction::class,
        'store_passkey' => StorePasskeyAction::class,
        'generate_passkey_authentication_options' => GeneratePasskeyAuthenticationOptionsAction::class,
        'find_passkey' => FindPasskeyToAuthenticateAction::class,
        'configure_ceremony_step_manager_factory' => PasskeyCeremonyFactory::class,
    ],

    'relying_party' => [
        'name' => env('PASSKEY_RP_NAME', 'DholpurFresh'),
        'id' => env('PASSKEY_RP_ID', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        'icon' => null,
    ],

    'models' => [
        'passkey' => Passkey::class,
        'authenticatable' => User::class,
    ],
];
