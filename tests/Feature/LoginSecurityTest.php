<?php

use App\Enums\Role;
use App\Models\History;
use App\Models\LoginSetting;
use App\Models\User;
use App\Notifications\OtpCodeNotification;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Spatie\LaravelPasskeys\Models\Passkey;

function settings(array $overrides = []): LoginSetting
{
    $setting = LoginSetting::current();
    $setting->fill($overrides)->save();

    return $setting;
}

function totp(User $user): string
{
    return app(Google2FA::class)->oathTotp($user->fresh()->two_factor_secret, intdiv(now()->getTimestamp(), 30));
}

/** Turn on 2FA for a user through the API; returns the recovery codes. */
function enableTwoFactor(User $user): array
{
    actAs($user);
    test()->postJson('/api/auth/security/two-factor')->assertOk()->assertJsonStructure(['secret', 'qrCode', 'otpauthUrl']);

    return test()->postJson('/api/auth/security/two-factor/confirm', ['code' => totp($user)])
        ->assertOk()->json('recoveryCodes');
}

it('tells the sign-in screens which methods are offered', function () {
    $this->getJson('/api/auth/login-options')->assertOk()->assertExactJson([
        'methods' => ['password' => true, 'otp' => true, 'passkey' => true],
        'defaultMethod' => 'password',
        'twoFactor' => true,
    ]);

    settings(['password_enabled' => false, 'default_method' => 'password']);
    $this->getJson('/api/auth/login-options')->assertJsonPath('defaultMethod', 'otp');
});

it('signs staff in with a password and refuses bad credentials', function () {
    $admin = User::factory()->superAdmin()->create(['password' => 'Secret123']);
    $noPassword = User::factory()->subAdmin()->create();

    $token = $this->postJson('/api/auth/signin-password', ['email' => strtoupper($admin->email), 'password' => 'Secret123', 'role' => 'Admin'])
        ->assertOk()->assertJsonPath('user.role', 'SuperAdmin')->json('token');
    $this->withToken($token)->postJson('/api/auth')->assertOk();
    expect(History::where('message', 'like', '%logged in (SuperAdmin) with password')->exists())->toBeTrue();

    $this->postJson('/api/auth/signin-password', ['email' => $admin->email, 'password' => 'wrong', 'role' => 'Admin'])->assertStatus(401);
    $this->postJson('/api/auth/signin-password', ['email' => $admin->email, 'password' => 'Secret123', 'role' => 'SubAdmin'])->assertStatus(401);
    $this->postJson('/api/auth/signin-password', ['email' => $noPassword->email, 'password' => 'anything', 'role' => 'SubAdmin'])->assertStatus(401);
    $this->postJson('/api/auth/signin-password', ['email' => 'nobody@example.com', 'password' => 'x', 'role' => 'SubAdmin'])->assertStatus(401);

    $admin->forceFill(['disabled' => true])->save();
    $this->postJson('/api/auth/signin-password', ['email' => $admin->email, 'password' => 'Secret123', 'role' => 'Admin'])->assertStatus(403);
});

it('honours the enabled methods but keeps the mobile OTP flow working', function () {
    Notification::fake();
    $sub = User::factory()->subAdmin()->create(['password' => 'Secret123']);
    $vendor = User::factory()->role(Role::Vendor)->create(['vendor_id' => 'V1']);

    settings(['otp_enabled' => false]);
    $this->postJson('/api/auth/signin', ['email' => $sub->email, 'role' => 'SubAdmin'])->assertStatus(403);
    $this->postJson('/api/auth/verify-account', ['email' => $sub->email, 'role' => 'SubAdmin', 'otp' => '123456'])->assertStatus(403);
    $this->postJson('/api/auth/vendor-supervisor-signin', ['email' => $vendor->email])->assertOk();

    settings(['otp_enabled' => true, 'password_enabled' => false, 'passkey_enabled' => false]);
    $this->postJson('/api/auth/signin-password', ['email' => $sub->email, 'password' => 'Secret123', 'role' => 'SubAdmin'])->assertStatus(403);
    $this->postJson('/api/auth/forgot-password', ['email' => $sub->email, 'role' => 'SubAdmin'])->assertStatus(403);
    $this->postJson('/api/auth/passkey/options')->assertStatus(403);
});

it('asks for the authenticator code after a password or OTP sign-in', function () {
    Notification::fake();
    $user = User::factory()->admin()->create(['password' => 'Secret123']);
    $recovery = enableTwoFactor($user);
    expect($recovery)->toHaveCount(8)
        ->and($user->fresh()->hasTwoFactorEnabled())->toBeTrue()
        ->and($user->fresh()->getAttributes()['two_factor_secret'])->not->toBe($user->fresh()->two_factor_secret); // encrypted at rest

    $this->travel(1)->minutes(); // the setup code may not be reused
    $challenge = $this->postJson('/api/auth/signin-password', ['email' => $user->email, 'password' => 'Secret123', 'role' => 'Admin'])
        ->assertOk()->assertJsonPath('twoFactorRequired', true)->assertJsonMissingPath('token')->json('challengeToken');

    $this->postJson('/api/auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => '000000'])->assertStatus(401);
    $code = totp($user);
    $this->postJson('/api/auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => $code])
        ->assertOk()->assertJsonStructure(['token', 'user']);
    // The challenge and the TOTP code are both single use.
    $this->postJson('/api/auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => $code])->assertStatus(401);

    // OTP sign-in goes through the same step; a recovery code works once.
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();
    $otp = null;
    Notification::assertSentTo($user, OtpCodeNotification::class, function ($n) use (&$otp) {
        $otp = $n->code;

        return true;
    });
    $challenge = $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => $otp])
        ->assertJsonPath('twoFactorRequired', true)->json('challengeToken');
    $this->postJson('/api/auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => strtoupper($recovery[0])])->assertOk();
    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(7);

    // When the Super Admin switches 2FA off it is not asked for.
    settings(['two_factor_enabled' => false]);
    $this->postJson('/api/auth/signin-password', ['email' => $user->email, 'password' => 'Secret123', 'role' => 'Admin'])
        ->assertOk()->assertJsonStructure(['token']);
});

it('locks the two-factor challenge after five wrong codes', function () {
    $user = User::factory()->admin()->create(['password' => 'Secret123']);
    enableTwoFactor($user);
    $challenge = $this->postJson('/api/auth/signin-password', ['email' => $user->email, 'password' => 'Secret123', 'role' => 'Admin'])->json('challengeToken');

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => '000000'])->assertStatus(401);
    }
    $this->travel(1)->minutes();
    $this->postJson('/api/auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => totp($user)])
        ->assertStatus(401)->assertJsonPath('message', 'Your sign-in expired. Please sign in again.');
});

it('needs a current code to turn two-factor off or renew recovery codes', function () {
    $user = actingAsRole(Role::Supervisor);
    enableTwoFactor($user);
    $this->travel(1)->minutes();

    $this->getJson('/api/auth/security')->assertOk()
        ->assertJsonPath('twoFactor.enabled', true)->assertJsonPath('twoFactor.recoveryCodesLeft', 8)->assertJsonPath('hasPassword', false);
    $this->postJson('/api/auth/security/two-factor')->assertStatus(409);
    $this->postJson('/api/auth/security/two-factor/recovery-codes', ['code' => '000000'])->assertStatus(400);
    $this->postJson('/api/auth/security/two-factor/recovery-codes', ['code' => totp($user)])->assertOk()->assertJsonCount(8, 'recoveryCodes');

    $this->travel(1)->minutes();
    $this->deleteJson('/api/auth/security/two-factor', ['code' => '000000'])->assertStatus(400);
    $this->deleteJson('/api/auth/security/two-factor', ['code' => totp($user)])->assertOk();
    expect($user->fresh()->hasTwoFactorEnabled())->toBeFalse();

    settings(['two_factor_enabled' => false]);
    $this->postJson('/api/auth/security/two-factor')->assertStatus(403);
});

it('resets a forgotten password with an emailed code and signs other devices out', function () {
    Notification::fake();
    $user = User::factory()->subAdmin()->create();
    $oldToken = $user->createToken('old')->plainTextToken;

    $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.com', 'role' => 'SubAdmin'])->assertOk();
    $this->postJson('/api/auth/forgot-password', ['email' => $user->email, 'role' => 'SubAdmin'])->assertOk();
    $this->postJson('/api/auth/forgot-password', ['email' => $user->email, 'role' => 'SubAdmin'])->assertStatus(429);

    $code = null;
    Notification::assertSentTo($user, OtpCodeNotification::class, function ($n) use (&$code) {
        $code = $n->code;

        return true;
    });
    $payload = ['email' => $user->email, 'role' => 'SubAdmin', 'otp' => $code];

    $this->postJson('/api/auth/reset-password', [...$payload, 'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(400);
    $this->postJson('/api/auth/reset-password', [...$payload, 'otp' => $code === '111111' ? '222222' : '111111', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])->assertStatus(400);
    $this->postJson('/api/auth/reset-password', [...$payload, 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])->assertOk();

    expect($user->tokens()->count())->toBe(0);
    $this->app['auth']->forgetGuards();
    $this->withToken($oldToken)->postJson('/api/auth')->assertStatus(401);
    $this->travel(61)->seconds(); // per-email rate limit
    $this->postJson('/api/auth/signin-password', ['email' => $user->email, 'password' => 'NewPass123', 'role' => 'SubAdmin'])->assertOk();
});

it('lets only the Super Admin change the login settings, with safe combinations', function () {
    actingAsRole(Role::Admin);
    $this->getJson('/api/super-admin/login-settings')->assertStatus(403);

    actingAsRole(Role::SuperAdmin);
    $valid = ['passwordEnabled' => true, 'otpEnabled' => false, 'passkeyEnabled' => false, 'twoFactorEnabled' => true, 'defaultMethod' => 'password'];

    $this->putJson('/api/super-admin/login-settings', [...$valid, 'passwordEnabled' => false])->assertStatus(400);
    $this->putJson('/api/super-admin/login-settings', [...$valid, 'defaultMethod' => 'otp'])->assertStatus(400)
        ->assertJsonPath('message', 'The default sign-in method must be enabled.');
    $this->putJson('/api/super-admin/login-settings', [...$valid, 'defaultMethod' => 'passkey'])->assertStatus(400);

    $this->putJson('/api/super-admin/login-settings', $valid)->assertOk()
        ->assertJsonPath('settings.methods', ['password' => true, 'otp' => false, 'passkey' => false]);
    $this->getJson('/api/auth/login-options')->assertJsonPath('methods.otp', false);
    expect(History::where('target_type', 'LoginSetting')->exists())->toBeTrue();
});

it('creates passkey challenges and lets users manage only their own passkeys', function () {
    $user = actingAsRole(Role::SubAdmin);
    $other = Passkey::factory()->create();
    $mine = Passkey::factory()->create(['authenticatable_id' => $user->id, 'name' => 'Laptop']);

    $options = $this->postJson('/api/auth/security/passkeys/options')->assertOk()->json();
    expect($options['challengeId'])->toBeString()
        ->and($options['options']['rp']['id'])->toBe(config('passkeys.relying_party.id'))
        ->and($options['options']['user']['name'])->toBe($user->email);

    // A forged credential is rejected, and a challenge is single use.
    $credential = ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'e30', 'attestationObject' => 'oA']];
    $this->postJson('/api/auth/security/passkeys', ['challengeId' => $options['challengeId'], 'credential' => $credential, 'name' => 'Fake'])->assertStatus(422);
    $this->postJson('/api/auth/security/passkeys', ['challengeId' => $options['challengeId'], 'credential' => $credential, 'name' => 'Fake'])
        ->assertStatus(422)->assertJsonPath('message', 'The passkey request expired. Please try again.');

    $this->getJson('/api/auth/security')->assertJsonCount(1, 'passkeys')->assertJsonPath('passkeys.0.name', 'Laptop');
    $this->deleteJson("/api/auth/security/passkeys/{$other->id}")->assertStatus(404);
    $this->deleteJson("/api/auth/security/passkeys/{$mine->id}")->assertOk();
    expect(Passkey::count())->toBe(1);

    // Signing in with an unknown challenge or credential fails cleanly.
    $login = $this->postJson('/api/auth/passkey/options')->assertOk()->json();
    expect($login['options']['challenge'])->toBeString();
    $this->postJson('/api/auth/passkey/signin', ['challengeId' => 'nope', 'credential' => $credential, 'role' => 'SubAdmin'])->assertStatus(401);
    $this->postJson('/api/auth/passkey/signin', ['challengeId' => $login['challengeId'], 'credential' => $credential, 'role' => 'SubAdmin'])->assertStatus(401);

    settings(['passkey_enabled' => false]);
    $this->postJson('/api/auth/security/passkeys/options')->assertStatus(403);
});
