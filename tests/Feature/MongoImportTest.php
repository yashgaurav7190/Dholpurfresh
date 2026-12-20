<?php

use App\Models\AssetsReport;
use App\Models\CollectionRoute;
use App\Models\History;
use App\Models\IssuedAsset;
use App\Models\MilkReport;
use App\Models\MilkVanTimetable;
use App\Models\User;

function writeExport(string $dir, string $collection, array $docs, bool $lines = false): void
{
    file_put_contents("{$dir}/{$collection}.json", $lines
        ? implode("\n", array_map(fn ($d) => json_encode($d), $docs))
        : json_encode($docs));
}

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/mongo-export-'.uniqid();
    mkdir($this->dir);
    $oid = fn ($n) => ['$oid' => str_pad((string) $n, 24, 'a', STR_PAD_LEFT)];
    $date = fn ($iso) => ['$date' => $iso];
    $this->oid = $oid;

    writeExport($this->dir, 'users', [
        ['_id' => $oid(1), 'name' => 'Admin', 'email' => 'ADMIN@x.com', 'phoneNo' => '9999999999', 'role' => 'Admin', 'createdAt' => $date('2025-01-01T00:00:00.000Z')],
        ['_id' => $oid(2), 'name' => 'Sub', 'email' => 'sub@x.com', 'phoneNo' => '9999999998', 'role' => 'SubAdmin', 'zone' => 'North',
            'password' => '$2b$10$'.str_repeat('a', 53), 'address' => ['city' => 'Dholpur', 'pincode' => '328001']],
        ['_id' => $oid(3), 'name' => 'Sup', 'email' => 'sup@x.com', 'phoneNo' => '1', 'role' => 'Supervisor', 'supervisorId' => '111111',
            'supervisorRoutes' => [7, 'LAKHANA'], 'onboardedBy' => $oid(2)],
        ['_id' => $oid(4), 'name' => 'Ven', 'email' => 'ven@x.com', 'phoneNo' => '2', 'role' => 'Vendor', 'vendorId' => '290626',
            'route' => ['$numberInt' => '7'], 'onboardedBy' => $oid(2), 'disabled' => true],
        ['_id' => $oid(5), 'name' => 'Bad', 'email' => 'bad@x.com', 'phoneNo' => '3', 'role' => 'Wizard'],
    ], lines: true);
    writeExport($this->dir, 'routes', [
        ['_id' => $oid(10), 'route' => 7], ['_id' => $oid(11), 'route' => '7'], ['_id' => $oid(12), 'route' => 'LAKHANA'],
    ]);
    writeExport($this->dir, 'milkreports', [
        ['_id' => $oid(20), 'uploadedOn' => $date('2025-09-08T05:00:00Z'), 'uploadedBy' => $oid(2),
            'docDate' => $date('2025-09-07T18:30:00.000Z'), 'shift' => 'Morning', 'vlcUploaderCode' => '290626', 'vlcName' => 'S',
            'milkWeightLtr' => ['$numberDouble' => '20.2'], 'fatPercentage' => 4.5, 'snfPercentage' => 7.4, 'edited' => true,
            'history' => [['docDate' => $date('2025-09-07T18:30:00.000Z'), 'milkWeightLtr' => 19, 'editedOn' => $date('2025-09-09T00:00:00Z')]]],
        ['_id' => $oid(21), 'uploadedBy' => $oid(99), 'docDate' => $date('2025-09-07T18:30:00Z'), 'shift' => 'Evening'],
    ]);
    writeExport($this->dir, 'assetsreports', [
        ['_id' => $oid(30), 'uploadedBy' => $oid(2), 'vlcCode' => '290626', 'ekoDps' => 2,
            'history' => [['ekoDps' => '1', 'battery' => '-', 'changedOn' => $date('2025-09-01T00:00:00Z')]]],
    ]);
    writeExport($this->dir, 'issued-assets-to-sub-admins', [
        ['_id' => $oid(40), 'uploadedBy' => $oid(1), 'subAdminId' => $oid(2), 'ekoDps' => 10, 'history' => []],
    ]);
    writeExport($this->dir, 'milkVanTimetables', [
        ['_id' => $oid(50), 'subAdminId' => $oid(2), 'originalFileName' => 'tt.xlsx', 'sheetName' => 'S', 'columns' => ['RT NO.'],
            'rows' => [['routeNumber' => '6', 'RT NO.' => '6'], ['routeNumber' => '6', 'RT NO.' => 'dup']]],
    ]);
    writeExport($this->dir, 'histories', [
        ['_id' => $oid(60), 'actorId' => $oid(2), 'actorRole' => 'SubAdmin', 'actionType' => 'CREATE', 'message' => 'm', 'details' => ['at' => $date('2025-01-01T00:00:00Z')]],
    ]);
    writeExport($this->dir, 'maintenances', [['_id' => $oid(70), 'isMaintenanceMode' => false]]);
});

afterEach(fn () => array_map('unlink', glob($this->dir.'/*')) && rmdir($this->dir));

it('imports mongoexport files with references, history and roles, and can be re-run', function () {
    $this->artisan('mongo:import', ['--path' => $this->dir])->assertSuccessful();

    $sub = User::where('email', 'sub@x.com')->first();
    $vendor = User::where('email', 'ven@x.com')->first();
    expect(User::count())->toBe(4)
        ->and($sub->hasRole('SubAdmin'))->toBeTrue()
        ->and($sub->legacy_id)->toBe(($this->oid)(2)['$oid'])
        ->and($sub->city)->toBe('Dholpur')
        ->and(str_starts_with(DB::table('users')->where('id', $sub->id)->value('password'), '$2y$10$'))->toBeTrue()
        ->and($vendor->onboarded_by)->toBe($sub->id)
        ->and($sub->zoneNames())->toBe('North')
        ->and(substr($vendor->unique_id, 2, 12))->toBe(substr($sub->unique_id, -6).substr($vendor->assignedSupervisor->unique_id, -6))
        ->and($vendor->assignedSupervisor->supervisor_id)->toBe('111111')
        ->and($vendor->route)->toBe('7')
        ->and($vendor->disabled)->toBeTrue()
        ->and(User::where('email', 'sup@x.com')->first()->supervisorRouteValues())->toBe(['7', 'LAKHANA']);

    expect(CollectionRoute::count())->toBe(2);

    $milk = MilkReport::with('history')->first();
    expect(MilkReport::count())->toBe(1)
        ->and($milk->doc_date->toDateString())->toBe('2025-09-08') // 18:30Z = midnight IST
        ->and($milk->uploaded_by)->toBe($sub->id)
        ->and($milk->milk_weight_ltr)->toBe(20.2)
        ->and($milk->history)->toHaveCount(1);

    expect(AssetsReport::first()->history->first()->battery)->toBeNull()
        ->and(IssuedAsset::first()->eko_dps)->toBe(10)
        ->and(MilkVanTimetable::first()->rows)->toHaveCount(1)
        ->and(History::where('legacy_id', ($this->oid)(60)['$oid'])->first()->actor_id)->toBe($sub->id);

    // Re-running updates in place instead of duplicating.
    $this->artisan('mongo:import', ['--path' => $this->dir])->assertSuccessful();
    expect(User::count())->toBe(4)->and(MilkReport::count())->toBe(1)->and($milk->fresh()->history)->toHaveCount(1);

    $reports = glob(storage_path('app/private/import-reports/*.json'));
    $last = json_decode(file_get_contents(end($reports)), true);
    expect($last['stats']['users']['failed'])->toBe(1)
        ->and($last['stats']['milkreports']['failed'])->toBe(1)
        ->and($last['stats']['routes']['skipped'])->toBe(1);
    array_map('unlink', $reports);
});

it('requires exactly one source', function () {
    $this->artisan('mongo:import')->assertExitCode(2);
});
