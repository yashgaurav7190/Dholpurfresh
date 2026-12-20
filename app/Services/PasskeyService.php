<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Config;
use Spatie\LaravelPasskeys\Support\Serializer;
use Throwable;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * WebAuthn passkeys on top of spatie/laravel-passkeys.
 *
 * The package keeps the ceremony options in the session; this API is
 * stateless, so the options are cached under a random challenge id that the
 * client sends back. Each challenge can be used once and expires in 5 minutes.
 */
class PasskeyService
{
    private const TTL_MINUTES = 5;

    /** @return array{challengeId: string, options: array} */
    public function registrationOptions(User $user): array
    {
        $json = app(GeneratePasskeyRegisterOptionsAction::class)->execute($user);
        $id = Str::random(40);
        Cache::put($this->key('register', $id), ['user' => $user->id, 'options' => $json], now()->addMinutes(self::TTL_MINUTES));

        return ['challengeId' => $id, 'options' => json_decode($json, true)];
    }

    public function register(User $user, string $challengeId, string $credentialJson, string $name): Passkey
    {
        $pending = Cache::pull($this->key('register', $challengeId));
        if (! $pending || $pending['user'] !== $user->id) {
            throw new ApiException('The passkey request expired. Please try again.', 422);
        }

        try {
            return app(StorePasskeyAction::class)->execute(
                $user,
                $credentialJson,
                $pending['options'],
                (string) Config::getRelyingPartyId(),
                ['name' => $name],
            );
        } catch (Throwable $e) {
            report($e);

            throw new ApiException('This passkey could not be verified. Please try again.', 422);
        }
    }

    /** @return array{challengeId: string, options: array} */
    public function authenticationOptions(): array
    {
        $options = new PublicKeyCredentialRequestOptions(
            challenge: Str::random(32),
            rpId: Config::getRelyingPartyId(),
            allowCredentials: [],
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_PREFERRED,
        );
        $json = Serializer::make()->toJson($options);
        $id = Str::random(40);
        Cache::put($this->key('login', $id), $json, now()->addMinutes(self::TTL_MINUTES));

        return ['challengeId' => $id, 'options' => json_decode($json, true)];
    }

    /** The owner of the passkey that signed the challenge, or null. */
    public function authenticate(string $challengeId, string $credentialJson): ?User
    {
        $options = Cache::pull($this->key('login', $challengeId));
        if (! $options) {
            return null;
        }

        try {
            $passkey = app(FindPasskeyToAuthenticateAction::class)->execute($credentialJson, $options);
        } catch (Throwable) {
            return null;
        }

        return $passkey ? User::find($passkey->authenticatable_id) : null;
    }

    private function key(string $type, string $id): string
    {
        return "passkey-{$type}:".hash('sha256', $id);
    }
}
