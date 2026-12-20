<?php

use App\Enums\Role;
use App\Logging\LogFiles;
use App\Logging\LogModules;
use App\Logging\SystemLog;
use App\Models\CollectionRoute;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->root = storage_path('framework/testing/logs-'.getmypid().'-'.uniqid());
    config(['dholpur.logs.path' => $this->root, 'logging.default' => 'dated']);
    app()->forgetInstance(SystemLog::class);
    Log::forgetChannel('dated');
});

afterEach(fn () => File::deleteDirectory($this->root));

function logFile(string $module): string
{
    $file = test()->root.'/'.now()->format('Y/m/Y-m-d')."/{$module}.log";

    return is_file($file) ? file_get_contents($file) : '';
}

it('files every request under year, month and date, one file per module', function () {
    $admin = actingAsRole(Role::Admin);
    $id = $this->postJson('/api/admin/add-route', ['route' => 'R9'])->assertCreated()->headers->get('X-Request-Id');
    $this->deleteJson('/api/admin/delete-route/'.CollectionRoute::first()->id)->assertOk();

    expect(logFile('routes'))->toContain('INFO: POST /api/admin/add-route 201', "Admin #{$admin->id}", $id, '"route":"R9"', 'Route added by admin.', 'DELETE /api/admin/delete-route/')
        ->and(logFile('vendors'))->toBe('');
});

it('logs failures with the reason and hides secrets', function () {
    $user = User::factory()->admin()->create(['password' => 'Sup3rSecret']);
    $this->postJson('/api/auth/signin-password', ['email' => $user->email, 'password' => 'Wr0ngSecret', 'role' => 'Admin'])->assertStatus(401);
    $this->postJson('/api/auth/verify-account', ['email' => $user->email, 'otp' => '987654', 'role' => 'Admin'])->assertStatus(401);

    expect(logFile('auth'))->toContain('WARNING: POST /api/auth/signin-password 401', $user->email, '[hidden]')
        ->not->toContain('Wr0ngSecret')->not->toContain('987654');
});

it('puts crashes in errors.log with the same request id', function () {
    Route::get('/api/admin/get-all-zones-crash', fn () => throw new RuntimeException('Boom'));
    $id = $this->getJson('/api/admin/get-all-zones-crash')->assertStatus(500)->headers->get('X-Request-Id');

    expect(logFile('errors'))->toContain('Boom', $id, 'SystemLogTest.php')
        ->and(logFile('zones'))->toContain('ERROR: GET', $id);
});

it('knows the module of every API route', function () {
    $unknown = collect(Route::getRoutes()->getRoutes())->map->uri()
        ->filter(fn ($uri) => str_starts_with($uri, 'api/') && LogModules::forPath($uri) === 'other');

    expect($unknown->values()->all())->toBe([])
        ->and(LogModules::forPath('api/sub-admin/get-all-vendors'))->toBe('vendors')
        ->and(LogModules::forPath('api/records/sub-admins/{id}'))->toBe('sub-admins')
        ->and(LogModules::forPath('api/admin/update-sub-admin/5'))->toBe('sub-admins')
        ->and(LogModules::forPath('api/auth'))->toBe('auth')
        ->and(LogModules::forPath('api/admin/issued-assets'))->toBe('issued-assets');
});

it('deletes days older than the limit, also when a new day starts', function () {
    foreach ([0, 10, 11, 60] as $days) {
        $date = now()->subDays($days);
        File::ensureDirectoryExists($dir = $this->root.'/'.$date->format('Y/m/Y-m-d'));
        file_put_contents("{$dir}/vendors.log", 'x');
    }
    File::ensureDirectoryExists("{$this->root}/2020/01/notes");

    $this->artisan('logs:prune')->assertSuccessful();
    expect((new LogFiles)->dates())->toBe([now()->toDateString(), now()->subDays(10)->toDateString()])
        ->and(is_dir("{$this->root}/2020/01/notes"))->toBeTrue();

    File::deleteDirectory($this->root.'/'.now()->format('Y/m/Y-m-d'));
    File::ensureDirectoryExists($this->root.'/'.now()->subDays(30)->format('Y/m/Y-m-d'));
    app(SystemLog::class)->write('vendors', 'info', 'first of the day');
    expect((new LogFiles)->dates())->toHaveCount(2);
});

it('lets only the super admin read, filter and search the logs', function () {
    actingAsRole(Role::Admin);
    $this->getJson('/api/super-admin/logs')->assertStatus(403);
    $id = $this->postJson('/api/admin/add-zone', [])->assertStatus(400)->headers->get('X-Request-Id');
    $this->postJson('/api/admin/add-zone', ['name' => 'Z77'])->assertCreated();
    app(SystemLog::class)->write('mail', 'debug', 'Your one-time code: 482915');
    Log::error('Broken', ['exception' => new RuntimeException('Kaput')]);

    actingAsRole(Role::SuperAdmin);
    $this->getJson('/api/super-admin/logs')->assertOk()->assertJsonPath('date', now()->toDateString())
        ->assertJsonPath('keepDays', 10)->assertJsonFragment(['module' => 'zones']);
    $get = fn (array $query) => $this->getJson('/api/super-admin/logs/entries?'.http_build_query($query))->assertOk();
    $get(['module' => 'zones', 'level' => 'WARNING'])->assertJsonPath('total', 1)->assertJsonPath('entries.0.context.request_id', $id);
    $get(['search' => $id])->assertJsonPath('entries.0.module', 'zones');
    $get(['module' => 'zones', 'limit' => 1, 'page' => 2])->assertJsonCount(1, 'entries');
    $get(['module' => 'mail'])->assertJsonPath('entries.0.message', 'Your one-time code: ••••••');
    expect($get(['module' => 'errors'])->json('entries.0.details'))->toContain('Kaput');
    $this->getJson('/api/super-admin/logs/entries?module=../../laravel')->assertStatus(400);
    $this->getJson('/api/super-admin/logs/entries?date=2026-13-99')->assertStatus(400);
});
