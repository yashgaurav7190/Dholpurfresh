<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\History;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\UploadedFile;
use Tests\Support\Xlsx;

beforeEach(function () {
    CollectionRoute::create(['route' => '7']);
    CollectionRoute::create(['route' => 'LAKHANA']);
});

function csvUpload(array $rows, string $name = 'users.csv'): UploadedFile
{
    $fh = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($fh, $row, ',', '"', '');
    }
    rewind($fh);

    return UploadedFile::fake()->createWithContent($name, stream_get_contents($fh));
}

it('imports vendors from CSV, reporting bad rows and keeping good ones', function () {
    $me = actingAsRole(Role::SubAdmin);
    User::factory()->vendor($me, '7')->create(['email' => 'taken@example.com']);
    $supervisor = User::factory()->supervisor($me)->create(['supervisor_id' => '011111']);
    $supervisor->supervisorRoutes()->createMany([['route' => '7', 'position' => 0], ['route' => 'LAKHANA', 'position' => 1]]);

    $file = csvUpload([
        ['Vendor ID', 'Name', 'Email', 'Phone Number', 'Route', 'Address Line', 'City', 'State', 'Pincode', 'Supervisor ID'],
        ['290626', 'Sangeeta', 'a@example.com', '9876543210', '7', 'Praladpur', 'Dholpur', 'RJ', '328001', '011111'],
        ['', '', '', '', '', '', '', '', '', ''],
        ['290627', 'Ravi', 'b@example.com', '9876543211', 'LAKHANA', 'Bari', 'Dholpur', 'RJ', '328001', '011111'],
        ['12', 'Short', 'c@example.com', '9876543212', '7', 'Bari', 'Dholpur', 'RJ', '328001', '011111'],
        ['290628', 'Nowhere', 'd@example.com', '9876543213', '99', 'Bari', 'Dholpur', 'RJ', '328001', '011111'],
        ['290629', 'Dup', 'taken@example.com', '9876543214', '7', 'Bari', 'Dholpur', 'RJ', '328001', '011111'],
        ['290626', 'Again', 'e@example.com', '9876543215', '7', 'Bari', 'Dholpur', 'RJ', '', '011111'],
    ]);

    $res = $this->post('/api/sub-admin/import-vendors', ['file' => $file], ['Accept' => 'application/json'])->assertOk();

    $res->assertJsonPath('summary', ['total' => 6, 'created' => 2, 'failed' => 4]);
    expect(collect($res->json('results'))->pluck('status', 'row')->all())
        ->toBe([2 => 'created', 4 => 'created', 5 => 'failed', 6 => 'failed', 7 => 'failed', 8 => 'failed']);
    expect($res->json('results.2.message'))->toContain('6 digits');
    expect($res->json('results.5.message'))->toContain('Pincode column is required');

    $vendor = User::where('vendor_id', '290627')->first();
    expect($vendor->onboarded_by)->toBe($me->id)->and($vendor->route)->toBe('LAKHANA')->and($vendor->supervisor_user_id)->toBe($supervisor->id);
    expect(History::where('action_type', 'CREATE')->count())->toBe(2);
    $this->getJson('/api/sub-admin/get-all-vendors')->assertJsonCount(3, 'vendors');
});

it('imports supervisors from Excel with several routes per cell', function () {
    actingAsRole(Role::SubAdmin);
    $file = Xlsx::upload([
        ['Supervisor ID', 'Name', 'Email', 'Mobile', 'Routes', 'Address', 'City', 'State', 'Pin Code'],
        // Numbers as Excel stores them: leading zeros of the code are lost.
        [11111, 'Mohan', 's@example.com', 9876543210, '7, LAKHANA', 'Bari', 'Dholpur', 'RJ', 328001],
        ['222222', 'Sohan', 't@example.com', '9876543211', '', 'Bari', 'Dholpur', 'RJ', '328001'],
    ], 'supervisors.xlsx');

    $this->post('/api/sub-admin/import-supervisors', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('summary.created', 2);

    $this->getJson('/api/sub-admin/get-all-supervisors')
        ->assertJsonPath('supervisors.0.supervisorId', '011111')
        ->assertJsonPath('supervisors.0.supervisorRoutes', [7, 'LAKHANA'])
        ->assertJsonPath('supervisors.1.supervisorRoutes', []);
});

it('imports sub-admins and admins', function () {
    actingAsRole(Role::Admin);
    Zone::create(['name' => 'North']);
    Zone::create(['name' => '2']);
    $file = csvUpload([
        ['Name', 'Nick Name', 'Email', 'Phone Number', 'Zone', 'Address Line', 'City', 'State', 'Pincode'],
        ['North', 'N', 'n@example.com', '9876543210', 'north, 2', 'Main road', 'Dholpur', 'RJ', '328001'],
        ['North 2', 'N2', 'n2@example.com', '9876543211', 'North', 'Main road', 'Dholpur', 'RJ', '328001'],
        ['Lost', 'L', 'l@example.com', '9876543212', 'Nowhere', 'Main road', 'Dholpur', 'RJ', '328001'],
        ['None', 'O', 'o@example.com', '9876543213', '', 'Main road', 'Dholpur', 'RJ', '328001'],
    ]);
    $this->post('/api/admin/import-sub-admins', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('summary', ['total' => 4, 'created' => 2, 'failed' => 2])
        ->assertJsonPath('results.2.message', 'Zone(s) not found: Nowhere. Add them in Manage Zones first.')
        ->assertJsonPath('results.3.message', 'The Zones column is required.');
    expect(User::where('email', 'n@example.com')->first()->zoneNames())->toBe('2, North')
        ->and(User::where('email', 'n2@example.com')->first()->zoneNames())->toBe('North');
    expect(User::where('email', 'n@example.com')->first()->role)->toBe(Role::SubAdmin);

    actingAsRole(Role::SuperAdmin);
    $file = csvUpload([
        ['name', 'email', 'phone'],
        ['Asha', 'asha@example.com', '+91 9876543210'],
    ]);
    $this->post('/api/super-admin/admins/import', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('summary.created', 1);
    expect(User::where('email', 'asha@example.com')->first()->role)->toBe(Role::Admin);
});

it('rejects files with missing columns, wrong type or no permission', function () {
    actingAsRole(Role::SubAdmin);
    $this->post('/api/sub-admin/import-vendors', ['file' => csvUpload([['Name', 'Email'], ['a', 'a@example.com']])], ['Accept' => 'application/json'])
        ->assertStatus(400)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Missing column(s): Vendor ID, Phone Number, Supervisor ID, Route'));
    $this->post('/api/sub-admin/import-vendors', ['file' => UploadedFile::fake()->create('x.pdf', 10)], ['Accept' => 'application/json'])
        ->assertStatus(400);
    $this->post('/api/sub-admin/import-vendors', ['file' => csvUpload([['Vendor ID']])], ['Accept' => 'application/json'])
        ->assertStatus(400);

    actingAsRole(Role::Supervisor);
    $this->post('/api/sub-admin/import-vendors', ['file' => csvUpload([['Name']])], ['Accept' => 'application/json'])->assertForbidden();
    actingAsRole(Role::Admin);
    $this->post('/api/super-admin/admins/import', ['file' => csvUpload([['Name']])], ['Accept' => 'application/json'])->assertForbidden();
});
