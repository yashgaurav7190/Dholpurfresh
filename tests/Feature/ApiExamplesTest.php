<?php

use App\Logging\SystemLog;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Models\Zone;
use App\Notifications\OtpCodeNotification;
use App\OpenApi\ApiDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\Xlsx;

/*
| Calls the API the way a client would and compares each answer with the
| example shown in Swagger UI (resources/api-docs/examples.json). After a
| deliberate change of a response, write the examples again with:
|
|   UPDATE_API_EXAMPLES=1 php artisan test --filter=ApiExamplesTest
*/

/** Short, harmless version of a real answer. */
function tidyExample(mixed $value, string $key = ''): mixed
{
    if (is_array($value)) {
        if (array_is_list($value)) {
            $value = array_slice($value, 0, is_array($value[0] ?? null) ? 2 : 5);
        }

        return collect($value)->map(fn ($v, $k) => tidyExample($v, (string) $k))->all();
    }

    return match (true) {
        ! is_string($value) => $value,
        $key === 'token' => '12|your-access-token',
        $key === 'challengeToken' => 'one-time-challenge-token',
        in_array($key, ['secret', 'otpauthUrl'], true) => 'shown-once',
        str_starts_with($value, 'data:image') => 'data:image/svg+xml;base64,…',
        default => Str::limit($value, 300, '…'),
    };
}

it('answers as the API documentation shows', function () {
    Storage::fake('local');
    Notification::fake();
    $logs = storage_path('framework/testing/logs-'.getmypid().'-'.uniqid());
    config(['dholpur.logs.path' => $logs, 'logging.default' => 'dated']);
    app()->forgetInstance(SystemLog::class);
    Log::forgetChannel('dated');
    $this->withoutMiddleware(ThrottleRequests::class);

    $catalogue = ApiDocument::catalogue();
    $seen = [];
    $call = function (string $key, array $body = [], array $path = [], string $query = '', array $headers = []) use (&$seen, $catalogue) {
        expect($catalogue)->toHaveKey($key);
        [$method, $uri] = explode(' ', $key, 2);
        $uri = preg_replace_callback('/\{\w+\}|\*/', function () use (&$path) {
            return array_shift($path);
        }, $uri);
        $response = $this->json($method, rtrim("/api/{$uri}", '/').$query, $body, $headers);
        expect($response->status())->toBe($catalogue[$key][3]['status'] ?? 200, "{$key}: {$response->getContent()}");
        $seen[$key] ??= tidyExample($response->json());

        return $response;
    };
    $code = function (User $user): string {
        $last = '';
        Notification::assertSentTo($user, OtpCodeNotification::class, function ($n) use (&$last) {
            $last = $n->code;

            return true;
        });

        return $last;
    };
    $person = fn (string $name, string $email, array $more = []) => $more + [
        'name' => $name, 'email' => $email, 'phoneNumber' => '9876543210',
        'addressLine' => 'Station Road', 'city' => 'Dholpur', 'state' => 'Rajasthan', 'pincode' => '328001',
    ];
    $csv = fn (string $text) => ['file' => UploadedFile::fake()->createWithContent('people.csv', $text)];
    $yesterday = now()->subDay();
    $range = '?startDate='.now()->subDays(2)->toDateString().'&endDate='.now()->toDateString();

    // Sign-in
    $call('GET /');
    $call('GET auth/login-options');
    $super = User::factory()->superAdmin()->create(['name' => 'Asha Sharma', 'email' => 'asha@example.com', 'password' => 'Secret123']);
    $call('POST auth/signin-password', ['email' => $super->email, 'password' => 'Secret123', 'role' => 'Admin']);
    $call('POST auth/signin', ['email' => $super->email, 'role' => 'Admin']);
    $call('POST auth/verify-account', ['email' => $super->email, 'role' => 'Admin', 'otp' => $code($super)]);
    $call('POST auth/passkey/options');
    $call('POST auth/forgot-password', ['email' => $super->email, 'role' => 'Admin']);
    $call('POST auth/reset-password', ['email' => $super->email, 'role' => 'Admin', 'otp' => $code($super), 'password' => 'Secret456', 'password_confirmation' => 'Secret456']);

    actAs($super->fresh());
    $call('POST auth');
    $call('POST auth/verify-password', ['password' => 'Secret456']);
    foreach (['auth', 'sub-admin'] as $area) {
        $call("POST {$area}/send-set-password-otp");
        $call("POST {$area}/set-or-update-password", ['newPassword' => 'Secret123', 'passwordOtp' => $code($super)]);
        $this->travel(2)->minutes();
    }
    $call('POST auth/security/two-factor');
    $totp = fn () => app(Google2FA::class)->oathTotp($super->fresh()->two_factor_secret, intdiv(now()->getTimestamp(), 30));
    $recovery = $call('POST auth/security/two-factor/confirm', ['code' => $totp()])->json('recoveryCodes');
    actAs($super->fresh());
    $challenge = $this->postJson('/api/auth/signin-password', ['email' => $super->email, 'password' => 'Secret123', 'role' => 'Admin'])->json('challengeToken');
    $call('POST auth/two-factor-challenge', ['challengeToken' => $challenge, 'code' => $recovery[0]]);
    $recovery = $call('POST auth/security/two-factor/recovery-codes', ['code' => $recovery[1]])->json('recoveryCodes');
    $call('GET auth/security');
    $call('DELETE auth/security/two-factor', ['code' => $recovery[0]]);
    $call('POST auth/security/passkeys/options');
    $passkey = DB::table('passkeys')->insertGetId(['authenticatable_id' => $super->id, 'name' => 'Office laptop', 'credential_id' => 'x', 'data' => '{}', 'created_at' => now()]);
    $call('DELETE auth/security/passkeys/{id}', [], [$passkey]);
    actAs($super->fresh());

    // Super Admin
    $call('GET super-admin/login-settings');
    $call('PUT super-admin/login-settings', ['passwordEnabled' => true, 'otpEnabled' => true, 'passkeyEnabled' => true, 'twoFactorEnabled' => true, 'defaultMethod' => 'password']);
    $call('GET super-admin/roles');
    $call('PUT super-admin/roles/{role}', ['permissions' => ['profile.view', 'vendor.profile.view', 'vendor.reports.view']], ['Vendor']);
    $admin = $call('POST super-admin/admins', $person('Vikas Gupta', 'vikas@example.com'))->json('admin._id');
    $call('GET super-admin/admins');
    $call('PUT super-admin/admins/{user}', ['city' => 'Agra'], [$admin]);
    $call('PATCH super-admin/admins/{user}/enable-disable', ['disabled' => true], [$admin]);
    $call('POST super-admin/admins/import', $csv("Name,Email,Phone Number\nNeha Jain,neha@example.com,9876543211\nNo Phone,nophone@example.com,\n"));

    // Admin: routes, zones, Sub Admins
    $route = $call('POST admin/add-route', ['route' => 6])->json('route._id');
    CollectionRoute::create(['route' => '7']);
    $call('GET admin/get-all-routes');
    $call('PUT admin/edit-route/{route}', ['route' => 6], [$route]);
    $zone = $call('POST admin/add-zone', ['name' => '1'])->json('zone._id');
    $call('GET admin/get-all-zones');
    $call('PUT admin/edit-zone/{zone}', ['name' => 'North'], [$zone]);
    $call('DELETE admin/delete-route/{route}', [], [CollectionRoute::create(['route' => '99'])->id]);
    $call('DELETE admin/delete-zone/{zone}', [], [Zone::create(['name' => 'Old'])->id]);
    $sub = $call('POST admin/onboard-sub-admin', $person('Rakesh Singh', 'rakesh@example.com', ['nickName' => 'Rakesh', 'zoneIds' => [$zone]]))->json('subAdmin._id');
    $call('GET admin/get-all-sub-admins');
    $call('PUT admin/update-sub-admin/{user}', ['city' => 'Dholpur'], [$sub]);
    $call('POST admin/import-sub-admins', $csv("Name,Nick Name,Email,Phone Number,Zones,Address Line,City,State,Pincode\nMohan Lal,Mohan,mohan@example.com,9876543212,North,Main Road,Bari,Rajasthan,328021\n"));

    // Admin: team
    $supervisor = $call('POST admin/onboard-supervisor', $person('Suresh Kumar', 'suresh@example.com', ['supervisorId' => '100001', 'routes' => [6, 7], 'subAdminId' => $sub]))->json('supervisor._id');
    $vendor = $call('POST admin/onboard-vendor', $person('Sangeeta Devi', 'sangeeta@example.com', ['vendorId' => '290626', 'route' => 6, 'assignedSupervisorId' => $supervisor, 'subAdminId' => $sub]))->json('vendor._id');
    $call('GET admin/team-onboarding-options');
    $supervisors = "Supervisor ID,Name,Email,Phone Number,Routes,Address Line,City,State,Pincode\n%s,Dinesh,%s,9876543213,\"6, 7\",Main Road,Bari,Rajasthan,328021\n";
    $vendors = "Vendor ID,Name,Email,Phone Number,Supervisor ID,Route,Address Line,City,State,Pincode\n%s,Ram,%s,9876543214,100001,7,Main Road,Bari,Rajasthan,328021\n%s,No Email,,9876543214,100001,7,Main Road,Bari,Rajasthan,328021\n";
    $call('POST admin/import-supervisors', $csv(sprintf($supervisors, '100002', 'dinesh@example.com')) + ['subAdminId' => $sub]);
    $call('POST admin/import-vendors', $csv(sprintf($vendors, '290627', 'ram@example.com', '290628')) + ['subAdminId' => $sub]);
    $call('GET admin/get-all-supervisors');
    $call('GET admin/get-all-vendors');

    // Admin: assets, inventory, general
    $issued = $call('POST admin/add-issued-assets', ['subAdminId' => $sub, 'ekoDps' => 10, 'battery' => 5])->json('data._id');
    $call('POST admin/update-issued-assets', ['_id' => $issued, 'ekoDps' => 12]);
    $call('GET admin/get-issued-assets-report', query: "?subAdminId={$sub}");
    $call('GET admin/get-all-issued-assets-report');
    $call('POST admin/fixed-inventory/upload', ['subAdminId' => $sub, 'file' => Xlsx::upload([['Item Name', 'Qty'], ['Chair', 4], ['Table', 1]])]);
    $call('POST admin/fixed-inventory', ['subAdminId' => $sub, 'items' => [['itemName' => 'Chair', 'issuedQuantity' => 6]]]);
    $call('GET admin/fixed-inventory', query: "?subAdminId={$sub}");
    $call('GET admin/get-profile-details');
    $call('GET admin/get-dashboard-details');
    $call('POST admin/enable-maintenance-mode');
    $call('GET admin/get-maintenance-status');
    $call('POST admin/disable-maintenance-mode');
    $job = fn () => DB::table('jobs')->insertGetId(['queue' => 'default', 'attempts' => 0, 'available_at' => time(), 'created_at' => time(), 'payload' => json_encode(['displayName' => 'App\\Notifications\\OtpCodeNotification'])]);
    $failed = function () {
        DB::table('failed_jobs')->insert(['uuid' => $uuid = (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'App\\Notifications\\OtpCodeNotification']), 'exception' => 'SMTP server did not answer']);

        return $uuid;
    };
    [$one, $two, $three] = [$failed(), $failed(), $failed()];
    $first = $job();
    $call('GET admin/queue');
    $call('DELETE admin/queue/jobs/{id}', [], [$first]);
    $call('POST admin/queue/failed/{uuid}/retry', [], [$one]);
    $call('DELETE admin/queue/failed/{uuid}', [], [$two]);
    $call('POST admin/queue/failed/retry-all');
    $call('DELETE admin/queue/jobs');

    // Sub Admin
    actAs(User::find($sub));
    $call('GET sub-admin/get-profile-details');
    $call('GET sub-admin/get-all-routes');
    $call('GET sub-admin/get-assigned-routes');
    $call('GET sub-admin/get-all-vendors');
    $call('GET sub-admin/get-all-supervisors');
    $tempSupervisor = $call('POST sub-admin/onboard-supervisor', $person('Mahesh', 'mahesh@example.com', ['supervisorId' => '100003', 'routes' => [7]]))->json('subAdmin._id');
    $tempVendor = $call('POST sub-admin/onboard-vendor', $person('Geeta', 'geeta@example.com', ['vendorId' => '290630', 'route' => 7, 'assignedSupervisorId' => $tempSupervisor]))->json('subAdmin._id');
    $call('POST sub-admin/import-supervisors', $csv(sprintf($supervisors, '100004', 'four@example.com')));
    $call('POST sub-admin/import-vendors', $csv(sprintf($vendors, '290631', 'one@example.com', '290632')));
    $call('PUT sub-admin/update-supervisor/{user}', ['city' => 'Bari'], [$tempSupervisor]);
    $call('PUT sub-admin/update-vendor/{user}', ['city' => 'Bari'], [$tempVendor]);
    $call('PATCH sub-admin/enable-disable-supervisor/{user}', ['disabled' => true], [$tempSupervisor]);
    $call('PATCH sub-admin/enable-disable-vendor/{user}', ['disabled' => true], [$tempVendor]);
    $call('PATCH sub-admin/enable-vendor/{user}', [], [$tempVendor]);
    $call('PATCH sub-admin/soft-delete-vendor/{user}', [], [$tempVendor]);
    $call('PATCH sub-admin/soft-delete-supervisor/{user}', [], [$tempSupervisor]);

    $milkRow = [$yesterday->format('d/m/Y'), 'Morning', '290626', 'SANGEETA DEVI', 20.2, 4.5, 8.4];
    $call('POST sub-admin/upload-excel-file', ['file' => Xlsx::milk([$milkRow])]);
    $milk = $call('POST sub-admin/manual-milk-report-entry', ['docDate' => $yesterday->toDateString(), 'shift' => 'Evening', 'vlcUploaderCode' => '290626', 'vlcName' => 'SANGEETA DEVI', 'milkWeightLtr' => 18.5, 'fatPercentage' => 4.2, 'snfPercentage' => 8.1])->json('data._id');
    $call('PUT sub-admin/update-milk-report/{milkReport}', ['milkWeightLtr' => 19], [$milk]);
    $call('GET sub-admin/get-uploaded-milk-report', query: $range);
    $call('POST sub-admin/upload-sales-report', ['file' => Xlsx::sales([[$yesterday->format('d/m/Y'), '290626', 'CF-50', 'Cattle Feed 50kg', 2]])]);
    $sale = $call('POST sub-admin/add-sales-report', ['docDate' => $yesterday->toDateString(), 'vlcUploaderCode' => '290626', 'itemCode' => 'GH-01', 'itemName' => 'Ghee 1L', 'quantity' => 3])->json('report._id');
    $call('PUT sub-admin/update-sales-report/{salesReport}', ['quantity' => 4], [$sale]);
    $call('GET sub-admin/get-uploaded-sales-report', query: $range);
    $call('POST sub-admin/add-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'vlcName' => 'SANGEETA DEVI', 'ekoDps' => 1, 'battery' => 1]);
    $call('POST sub-admin/update-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 2]);
    $call('POST sub-admin/upload-assets-excel', ['file' => Xlsx::upload([['VLC CODE', 'RT NO', 'VLC NAME', 'DPS', 'BATTERY', 'REMARK'], ['290627', '7', 'RAM', 1, 1, '']])]);
    $call('GET sub-admin/get-assets-report');
    $call('GET sub-admin/get-uploaded-assets-report');
    $call('GET sub-admin/get-asset-by-vlc-code', query: '?vlcCode=290626');
    $call('GET sub-admin/search-vendors', query: '?search=2906');
    $call('GET sub-admin/get-issued-assets-report');
    $call('GET sub-admin/fixed-inventory');
    $call('POST sub-admin/fixed-inventory/use', ['itemName' => 'Chair', 'quantity' => 2, 'note' => 'Office']);
    $sheet = [['Route Name', 'RT NO.', 'Vehicle No.'], ['Lakhana', 6, 'RJ11 GA 1234'], ['Bari', 7, 'RJ11 GA 5678']];
    $timetableRows = $call('POST sub-admin/milk-van-timetable', ['file' => Xlsx::upload($sheet)])->json('timetable.rows');
    $call('GET sub-admin/milk-van-timetable');
    $call('PUT sub-admin/milk-van-timetable/{routeNumber}', ['row' => ['Route Name' => 'Lakhana', 'RT NO.' => '6', 'Vehicle No.' => 'RJ11 GA 9999']], [6]);
    $call('GET sub-admin/get-dashboard-details');
    $call('POST sub-admin/auto-disable-inactive-vendors');
    $call('GET sub-admin/history');

    // Supervisor and Vendor (mobile app)
    foreach ([$supervisor, $vendor] as $id) {
        $user = User::find($id);
        $call('POST auth/vendor-supervisor-signin', ['email' => $user->email]);
        $call('POST auth/vendor-supervisor-verify-account', ['email' => $user->email, 'otp' => config('dholpur.otp.fixed_code')]);
    }
    actAs(User::find($supervisor));
    $call('GET supervisor/get-profile-details');
    $call('GET supervisor/get-dashboard-details');
    $call('GET supervisor/get-all-vendors', query: '?page=1&limit=10');
    $call('GET supervisor/get-all-vendors-by-routes', query: '?route=6');
    $call('GET supervisor/get-milk-reports', query: $range);
    $call('GET supervisor/vendor/{vendorId}/reports', [], ['290626']);
    $call('GET supervisor/get-uploaded-milk-report');
    $call('GET supervisor/get-uploaded-sales-report');
    $call('GET supervisor/get-uploaded-assets-report');
    actAs(User::find($vendor));
    $call('GET vendor/profile-details');
    $call('GET vendor/get-milk-report', query: $range);
    $call('GET vendor/get-sales-report', query: $range);
    $call('GET vendor/get-issued-assets');

    // Deleting, and the shared record actions (by an Admin acting for the Sub Admin)
    actAs($super->fresh());
    $call('DELETE sub-admin/milk-van-timetable/{routeNumber}', [], [$timetableRows[1]['routeNumber']], headers: ['X-Sub-Admin-Id' => (string) $sub]);
    $call('PATCH records/*/{id}/enable-disable', ['disabled' => true], ['milk-reports', $milk]);
    $call('DELETE records/*/{id}', [], ['milk-reports', $milk]);
    $call('PATCH records/*/{id}/restore', [], ['milk-reports', $milk]);
    $call('DELETE sub-admin/delete-milk-report/{milkReport}', [], [$milk]);
    $call('DELETE sub-admin/delete-sales-report/{salesReport}', [], [$sale]);
    $call('POST sub-admin/bulk-delete-milk-reports', ['date' => $yesterday->toDateString(), 'shift' => 'Morning'], headers: ['X-Sub-Admin-Id' => (string) $sub]);
    $call('GET admin/history');
    $call('POST super-admin/vendors/enable-all');
    $call('GET super-admin/logs');
    $call('GET super-admin/logs/entries', query: '?module=milk-reports');
    $super->withAccessToken($super->createToken('t')->accessToken);
    $call('POST auth/logout');
    File::deleteDirectory($logs);

    // These two need a real authenticator.
    $missing = array_diff(array_keys($catalogue), array_keys($seen), ['POST auth/passkey/signin', 'POST auth/security/passkeys']);
    expect(array_values($missing))->toBe([]);

    $file = resource_path('api-docs/examples.json');
    ksort($seen);
    if (env('UPDATE_API_EXAMPLES')) {
        file_put_contents($file, json_encode($seen, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n");
    }
    $examples = json_decode(file_get_contents($file), true);
    foreach ($seen as $key => $answer) {
        expect(array_keys($examples[$key] ?? []))->toBe(array_keys($answer), "The example of {$key} is out of date; see the top of this file.");
    }
});
