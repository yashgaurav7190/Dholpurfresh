<?php

use App\Enums\Role;
use App\Models\User;
use App\Notifications\OtpCodeNotification;
use App\Services\OtpService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['dholpur.otp.fixed_code' => '123456']);
    app()->detectEnvironment(fn () => 'local');
});

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('gives demo accounts the fixed code and never emails them', function () {
    Notification::fake();
    $demo = User::factory()->role(Role::Admin)->create(['email' => 'admin@dholpurfresh.test']);

    app(OtpService::class)->sendLoginCode($demo);
    app(OtpService::class)->sendPasswordCode($demo);

    Notification::assertNothingSent();
    expect(app(OtpService::class)->verifyLoginCode($demo, '123456'))->toBeTrue()
        ->and(app(OtpService::class)->consumePasswordCode($demo->refresh(), '123456'))->toBeTrue();
});

it('emails everyone else a random code that the fixed code cannot replace', function () {
    Notification::fake();
    $user = User::factory()->role(Role::Admin)->create(['email' => 'real.person@example.com']);

    app(OtpService::class)->sendLoginCode($user);

    Notification::assertSentTo($user, OtpCodeNotification::class, fn ($n) => $n->code !== '123456');
    expect(app(OtpService::class)->verifyLoginCode($user, '123456'))->toBeFalse();
});

it('sends the branded email without a queue worker', function () {
    $user = User::factory()->role(Role::Admin)->create(['name' => "Asha O'Neil", 'email' => 'real.person@example.com']);

    $this->postJson('/api/auth/signin', ['email' => $user->email, 'role' => 'Admin'])->assertOk();

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1);
    $email = $sent->first()->getOriginalMessage();
    expect($email->getSubject())->toBe('Your DholpurFresh sign-in code')
        ->and($email->getHtmlBody())->toContain('Never share this code', 'Asha O&#039;Neil')
        ->and($email->getTextBody())->toMatch('/one-time code: \d{6}/')->toContain("Asha O'Neil");
});
