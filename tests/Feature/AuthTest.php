<?php

use App\Enums\Role;
use App\Models\MaintenanceSetting;
use App\Models\User;
use App\Notifications\OtpCodeNotification;
use Illuminate\Support\Facades\Notification;

function captureOtp(User $user): string
{
    $code = null;
    Notification::assertSentTo($user, OtpCodeNotification::class, function ($n) use (&$code) {
        $code = $n->code;

        return true;
    });

    return $code;
}

it('signs a sub-admin in with an emailed OTP and issues a working token', function () {
    Notification::fake();
    $user = User::factory()->subAdmin()->create(['email' => 'sub@example.com']);

    $this->postJson('/api/auth/signin', ['email' => ' SUB@example.com ', 'role' => 'SubAdmin'])
        ->assertOk()->assertJson(['message' => 'OTP sent successfully']);

    $code = captureOtp($user);
    expect($user->fresh()->otp_hash)->not->toBe($code);

    $token = $this->postJson('/api/auth/verify-account', ['email' => 'sub@example.com', 'role' => 'SubAdmin', 'otp' => $code])
        ->assertOk()->json('token');

    $this->withToken($token)->postJson('/api/auth')->assertOk()->assertJsonPath('user.role', 'SubAdmin');
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('lets a super admin use the admin sign in screen', function () {
    Notification::fake();
    $user = User::factory()->superAdmin()->create();
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();
    $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => captureOtp($user)])
        ->assertOk()->assertJsonPath('user.role', 'SuperAdmin');
});

it('rejects a wrong OTP, an expired OTP and burns the code after repeated failures', function () {
    Notification::fake();
    $user = User::factory()->admin()->create();
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();
    $code = captureOtp($user);
    $wrong = $code === '111111' ? '222222' : '111111';

    foreach (range(1, 5) as $i) {
        $this->travel(61)->seconds(); // stay under the per-email rate limit
        $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => $wrong])->assertStatus(401);
    }
    // The correct code no longer works once burned (checked below).
    $this->travel(61)->seconds();
    $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => $code])->assertStatus(401);
    $this->travel(2)->minutes();
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();
    $fresh = null;
    Notification::assertSentTo($user, OtpCodeNotification::class, function ($n) use (&$fresh) {
        $fresh = $n->code;

        return true;
    });
    $this->travel(11)->minutes();
    $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => $fresh])->assertStatus(401);
});

it('rate limits OTP endpoints per email', function () {
    Notification::fake();
    $user = User::factory()->admin()->create();
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => '123456']);
    }
    $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => '123456'])->assertStatus(429);
});

it('enforces the one-minute resend cooldown', function () {
    Notification::fake();
    $user = User::factory()->admin()->create();
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertStatus(429);
});

it('signs vendors and supervisors in with the fixed code and never emails them', function () {
    Notification::fake();
    config(['dholpur.otp.fixed_code' => '000000']);
    $owner = User::factory()->subAdmin()->create();
    $supervisor = User::factory()->supervisor($owner)->create();

    $this->postJson('/api/auth/vendor-supervisor-signin', ['email' => $supervisor->email])
        ->assertOk()->assertJson(['role' => 'Supervisor']);
    $this->postJson('/api/auth/vendor-supervisor-verify-account', ['email' => $supervisor->email, 'otp' => '111111'])
        ->assertStatus(401);
    $this->postJson('/api/auth/vendor-supervisor-verify-account', ['email' => $supervisor->email, 'otp' => '000000'])
        ->assertOk()->assertJson(['role' => 'Supervisor']);
    Notification::assertNothingSent();

    $admin = User::factory()->admin()->create();
    $this->postJson('/api/auth/vendor-supervisor-signin', ['email' => $admin->email])->assertStatus(403);
});

it('emails vendors a random code when no fixed code is set', function () {
    Notification::fake();
    config(['dholpur.otp.fixed_code' => '']);
    $vendor = User::factory()->vendor(User::factory()->subAdmin()->create())->create();

    $this->postJson('/api/auth/vendor-supervisor-signin', ['email' => $vendor->email])->assertOk();
    $this->postJson('/api/auth/vendor-supervisor-verify-account', ['email' => $vendor->email, 'otp' => captureOtp($vendor)])
        ->assertOk()->assertJson(['role' => 'Vendor']);
});

it('blocks disabled accounts from signing in and from using existing tokens', function () {
    Notification::fake();
    $owner = User::factory()->subAdmin()->create();
    $vendor = User::factory()->vendor($owner)->create(['disabled' => true]);
    $this->postJson('/api/auth/vendor-supervisor-signin', ['email' => $vendor->email])
        ->assertStatus(403)->assertJson(['message' => 'This Vendor account is disabled. Please contact support.']);

    $token = $owner->createToken('t')->plainTextToken;
    $owner->forceFill(['disabled' => true])->save();
    $this->withToken($token)->getJson('/api/sub-admin/get-profile-details')->assertStatus(403);
});

it('revokes the token on logout', function () {
    $user = User::factory()->admin()->create();
    $token = $user->createToken('t')->plainTextToken;
    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson('/api/auth')->assertStatus(401);
});

it('reports maintenance mode to sub-admins only and blocks sub-admin endpoints', function () {
    MaintenanceSetting::set(true);
    actingAsRole(Role::SubAdmin);
    $this->postJson('/api/auth')->assertStatus(423);
    $this->getJson('/api/sub-admin/get-all-vendors')->assertStatus(423);

    actingAsRole(Role::Admin);
    $this->postJson('/api/auth')->assertOk();
});

it('sets a password with an emailed OTP and verifies it', function () {
    Notification::fake();
    $user = actingAsRole(Role::SubAdmin);
    $this->postJson('/api/sub-admin/send-set-password-otp')->assertOk();
    $code = null;
    Notification::assertSentTo($user, OtpCodeNotification::class, function ($n) use (&$code) {
        $code = $n->code;

        return $n->purpose === 'password';
    });

    $this->postJson('/api/sub-admin/set-or-update-password', ['newPassword' => 'secret12', 'passwordOtp' => $code === '000001' ? '000002' : '000001'])->assertStatus(400);
    $this->postJson('/api/sub-admin/set-or-update-password', ['newPassword' => 'secret12', 'passwordOtp' => $code])->assertOk();
    expect($user->fresh()->password)->not->toBe('secret1');

    $this->postJson('/api/auth/verify-password', ['password' => 'nope'])->assertStatus(401);
    $this->postJson('/api/auth/verify-password', ['password' => 'secret12'])->assertOk();
});

it('returns 401 without a token', function () {
    $this->getJson('/api/admin/get-dashboard-details')->assertStatus(401);
    $this->postJson('/api/auth')->assertStatus(401);
});

it('refuses supervisors and vendors on the website but keeps the mobile sign in', function (string $role) {
    Notification::fake();
    $owner = User::factory()->subAdmin()->create();
    $user = ($role === 'Supervisor' ? User::factory()->supervisor($owner) : User::factory()->vendor($owner))->create(['password' => 'secret123']);
    $body = ['email' => $user->email, 'role' => $role, 'password' => 'secret123', 'password_confirmation' => 'secret123', 'otp' => '123456', 'challengeId' => 'x', 'credential' => ['id' => 'x']];

    foreach (['signin', 'verify-account', 'signin-password', 'forgot-password', 'reset-password'] as $path) {
        $this->postJson("/api/auth/{$path}", $body)->assertStatus(400)
            ->assertJsonPath('message', 'Supervisors and vendors sign in from the mobile app, not the website.');
    }
    $this->travel(2)->minutes(); // past the sign-in rate limit
    // Claiming another panel's role does not help.
    $this->postJson('/api/auth/signin-password', ['role' => 'SubAdmin'] + $body)->assertStatus(401);
    Notification::assertNothingSent();

    $this->travel(2)->minutes();
    config(['dholpur.otp.fixed_code' => '000000']);
    $this->postJson('/api/auth/vendor-supervisor-signin', ['email' => $user->email])->assertOk();
    $this->postJson('/api/auth/vendor-supervisor-verify-account', ['email' => $user->email, 'otp' => '000000'])->assertOk()->assertJson(['role' => $role]);
    Notification::assertNothingSent();
})->with(['Supervisor', 'Vendor']);

it('issues tokens that expire after the configured lifetime', function () {
    Notification::fake();
    $user = User::factory()->admin()->create();
    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();
    $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'role' => 'Admin', 'otp' => captureOtp($user)])->assertOk();

    $expires = $user->tokens()->first()->expires_at;
    expect($expires)->not->toBeNull()
        ->and((int) round(now()->diffInDays($expires)))->toBe(30);
});
