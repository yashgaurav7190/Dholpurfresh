<?php

namespace App\Providers;

use App\Models\MilkReport;
use App\Models\SalesReport;
use App\Models\User;
use App\Policies\UploadedReportPolicy;
use App\Policies\UserPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised()
            : null,
        );
    }

    protected function configureAuthorization(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(MilkReport::class, UploadedReportPolicy::class);
        Gate::policy(SalesReport::class, UploadedReportPolicy::class);
    }

    protected function configureRateLimiting(): void
    {
        // OTP requests and checks: per email and per IP.
        RateLimiter::for('otp', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('otp-email:'.$email),
                Limit::perMinute(20)->by('otp-ip:'.$request->ip()),
            ];
        });

        // Passkey sign-in: per IP (there is no email in the request).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('login-ip:'.$request->ip()));

        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)->by('sensitive:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
    }
}
