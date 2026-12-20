<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\History;
use App\Models\User;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    CollectionRoute::create(['route' => '7']);
    CollectionRoute::create(['route' => 'LAKHANA']);
});

function teamCsv(array $rows): UploadedFile
{
    $fh = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($fh, $row, ',', '"', '');
    }
    rewind($fh);

    return UploadedFile::fake()->createWithContent('team.csv', stream_get_contents($fh));
}

function supervisorOn(User $sub, array $routes, array $attributes = []): User
{
    $supervisor = User::factory()->supervisor($sub)->create($attributes);
    foreach ($routes as $i => $route) {
        $supervisor->supervisorRoutes()->create(['route' => $route, 'position' => $i]);
    }

    return $supervisor;
}

function adminVendorPayload(array $over = []): array
{
    return [
        'name' => 'Sangeeta', 'vendorId' => '290626', 'email' => 'v@example.com', 'phoneNumber' => '9876543210',
        'addressLine' => 'Praladpur', 'city' => 'Dholpur', 'state' => 'RJ', 'pincode' => '328001', 'route' => '7', ...$over,
    ];
}

it('lets an admin onboard a vendor and a supervisor for a chosen sub-admin', function () {
    $sub = User::factory()->subAdmin()->create();
    $boss = supervisorOn($sub, ['7']);
    $admin = actingAsRole(Role::Admin);

    $this->getJson('/api/admin/team-onboarding-options')->assertOk()
        ->assertJsonPath('subAdmins.0._id', $sub->id)->assertJsonCount(2, 'routes')
        ->assertJsonPath('supervisors.0.supervisorRoutes', [7])->assertJsonPath('supervisors.0.onboardedBy', $sub->id);

    $this->postJson('/api/admin/onboard-vendor', adminVendorPayload(['assignedSupervisorId' => $boss->id]))->assertStatus(400)
        ->assertJsonPath('message', 'Please choose the Sub Admin this vendor belongs to.');
    $this->postJson('/api/admin/onboard-vendor', adminVendorPayload(['subAdminId' => 999999, 'assignedSupervisorId' => $boss->id]))->assertNotFound();
    $this->postJson('/api/admin/onboard-vendor', adminVendorPayload(['subAdminId' => $sub->id, 'assignedSupervisorId' => $boss->id]))->assertCreated()
        ->assertJsonPath('vendor.assignedSupervisor._id', $boss->id);

    $vendor = User::where('vendor_id', '290626')->first();
    expect($vendor->onboarded_by)->toBe($sub->id);

    $payload = [...adminVendorPayload(['email' => 's@example.com']), 'supervisorId' => '111111', 'routes' => ['7', 'LAKHANA'], 'subAdminId' => $sub->id];
    unset($payload['vendorId'], $payload['route']);
    $this->postJson('/api/admin/onboard-supervisor', $payload)->assertCreated()
        ->assertJsonPath('supervisor.supervisorRoutes', [7, 'LAKHANA']);

    // The Sub Admin now owns both, as if they had onboarded them.
    actAs($sub);
    $this->getJson('/api/sub-admin/get-all-vendors')->assertJsonCount(1, 'vendors');
    $this->getJson('/api/sub-admin/get-all-supervisors')->assertJsonCount(2, 'supervisors');
    expect(History::where('action_type', 'CREATE')->where('actor_id', $admin->id)->count())->toBe(2);
});

it('refuses a disabled sub-admin as owner', function () {
    $sub = User::factory()->subAdmin()->create(['disabled' => true]);
    actingAsRole(Role::SuperAdmin);
    $this->postJson('/api/admin/onboard-vendor', adminVendorPayload(['subAdminId' => $sub->id, 'assignedSupervisorId' => 1]))->assertStatus(400)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'disabled'));
});

it('imports vendors under the supervisor named in each row', function () {
    $north = User::factory()->subAdmin()->create(['email' => 'north@example.com']);
    $south = User::factory()->subAdmin()->create(['email' => 'south@example.com']);
    $supN = supervisorOn($north, ['7'], ['supervisor_id' => '111111']);
    $supS = supervisorOn($south, ['7'], ['supervisor_id' => '222222']);
    actingAsRole(Role::SuperAdmin);

    $row = fn (string $id, string $supervisor, string $route = '7', string $owner = '') => [$id, 'V', "v{$id}@example.com", '9876543210', $supervisor, $route, 'x', 'Dholpur', 'RJ', '328001', $owner];
    $header = ['Vendor ID', 'Name', 'Email', 'Phone', 'Supervisor ID', 'Route', 'Address', 'City', 'State', 'Pincode', 'Sub Admin Email'];

    // No Sub Admin chosen: the supervisor decides the Sub Admin.
    $res = $this->post('/api/admin/import-vendors', ['file' => teamCsv([
        $header,
        $row('100001', '111111'),
        $row('100002', '222222', owner: 'SOUTH@example.com'),
        $row('100003', '222222', owner: 'north@example.com'),
        $row('100004', '999999'),
        $row('100005', ''),
        $row('100006', '111111', 'LAKHANA'),
        $row('100007', '111111', owner: 'nobody@example.com'),
    ])], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('summary', ['total' => 7, 'created' => 2, 'failed' => 5]);
    expect($res->json('results.0.subAdmin'))->toBe('north@example.com')
        ->and($res->json('results.2.message'))->toContain('No active supervisor with Supervisor ID 222222')
        ->and($res->json('results.3.message'))->toContain('999999')
        ->and($res->json('results.4.message'))->toBe('The Supervisor ID column is required.')
        ->and($res->json('results.5.message'))->toContain('Route LAKHANA is not assigned')
        ->and($res->json('results.6.message'))->toContain('No active Sub Admin');
    expect(User::where('vendor_id', '100001')->first())->onboarded_by->toBe($north->id)->supervisor_user_id->toBe($supN->id);
    expect(User::where('vendor_id', '100002')->first())->onboarded_by->toBe($south->id)->supervisor_user_id->toBe($supS->id);

    // A Sub Admin chosen for the file limits the supervisors to their team.
    $this->post('/api/admin/import-vendors', ['file' => teamCsv([$header, $row('100008', '222222')]), 'subAdminId' => $north->id], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('summary.failed', 1);
});

it('needs a sub-admin for imported supervisors', function () {
    actingAsRole(Role::Admin);
    $this->post('/api/admin/import-supervisors', ['file' => teamCsv([
        ['Supervisor ID', 'Name', 'Email', 'Phone Number', 'Address Line', 'City', 'State', 'Pincode'],
        ['222222', 'Mohan', 'm@example.com', '9876543210', 'x', 'Dholpur', 'RJ', '328001'],
    ])], ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('results.0.message', 'Choose a Sub Admin or fill the Sub Admin Email column.');
});

it('imports supervisors for a sub-admin', function () {
    $sub = User::factory()->subAdmin()->create();
    actingAsRole(Role::Admin);
    $file = teamCsv([
        ['Supervisor ID', 'Name', 'Email', 'Phone Number', 'Routes', 'Address Line', 'City', 'State', 'Pincode'],
        ['222222', 'Mohan', 'm@example.com', '9876543210', '7;LAKHANA', 'x', 'Dholpur', 'RJ', '328001'],
    ]);
    $this->post('/api/admin/import-supervisors', ['file' => $file, 'subAdminId' => $sub->id], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('summary.created', 1);
    expect(User::where('supervisor_id', '222222')->first())
        ->onboarded_by->toBe($sub->id)
        ->supervisorRoutes->pluck('route')->all()->toBe(['7', 'LAKHANA']);
});

it('keeps the admin team endpoints away from sub-admins', function () {
    actingAsRole(Role::SubAdmin);
    $this->getJson('/api/admin/team-onboarding-options')->assertForbidden();
    $this->postJson('/api/admin/onboard-vendor', adminVendorPayload())->assertForbidden();
});

it('rejects unknown routes when a supervisor is created', function () {
    actingAsRole(Role::SubAdmin);
    $payload = [...adminVendorPayload(), 'supervisorId' => '111111', 'routes' => ['7', 'NOPE']];
    unset($payload['vendorId'], $payload['route']);
    $this->postJson('/api/sub-admin/onboard-supervisor', $payload)->assertStatus(400)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'NOPE'));
    expect(User::where('supervisor_id', '111111')->exists())->toBeFalse();
});
