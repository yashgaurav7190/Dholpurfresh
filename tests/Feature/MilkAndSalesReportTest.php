<?php

use App\Enums\Role;
use App\Models\MilkReport;
use App\Models\SalesReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Xlsx;

beforeEach(fn () => Storage::fake('local'));

it('imports a milk register sheet and rejects duplicate or extra shifts', function () {
    actingAsRole(Role::SubAdmin);
    $d = now()->subDay()->format('d/m/Y');
    $file = fn ($shift) => Xlsx::milk([
        [$d, $shift, '290626', 'SANGEETA DEVI', 20.2, 4.5, 7.4],
        [$d, $shift, '290627', 'RAM', 10, 4.1, 8.0],
        ['', '', '', '', '', '', ''],
    ]);

    $this->postJson('/api/sub-admin/upload-excel-file', ['file' => $file('Morning')])
        ->assertOk()->assertJson(['rowsLength' => 2])->assertJsonPath('rows.0.docDate', now()->subDay()->toDateString());
    $this->postJson('/api/sub-admin/upload-excel-file', ['file' => $file('Morning')])
        ->assertStatus(400)->assertJsonPath('conflicts.0.shift', 'Morning');
    $this->postJson('/api/sub-admin/upload-excel-file', ['file' => $file('Evening')])->assertOk();
    $this->postJson('/api/sub-admin/upload-excel-file', ['file' => $file('Night')])->assertStatus(400)->assertJsonStructure(['conflict']);
    expect(MilkReport::count())->toBe(4);
    expect(Storage::disk('local')->allFiles('uploads/milk-reports'))->toHaveCount(2);
});

it('rejects future dates and non-excel files', function () {
    actingAsRole(Role::SubAdmin);
    $this->postJson('/api/sub-admin/upload-excel-file', ['file' => Xlsx::milk([[now()->addDays(2)->format('d/m/Y'), 'Morning', '1', 'A', 1, 1, 1]])])
        ->assertStatus(400)->assertJsonFragment(['error' => 'One or more records have a Doc Date in the future. Please ensure all Doc Dates are today or earlier.']);
    $this->postJson('/api/sub-admin/upload-excel-file', ['file' => UploadedFile::fake()->create('x.pdf', 10)])
        ->assertStatus(400)->assertJson(['message' => 'Only Excel files are allowed!']);
});

it('lists, searches, summarises, edits with history and deletes milk reports', function () {
    $me = actingAsRole(Role::SubAdmin);
    $this->postJson('/api/sub-admin/manual-milk-report-entry', ['docDate' => '2025-09-08', 'shift' => 'Noon', 'vlcUploaderCode' => '1', 'vlcName' => 'A', 'milkWeightLtr' => 1, 'fatPercentage' => 1, 'snfPercentage' => 1])
        ->assertStatus(400)->assertJson(['message' => "Allowed Shift values are 'Morning' or 'Evening'."]);
    $id = $this->postJson('/api/sub-admin/manual-milk-report-entry', ['docDate' => '2025-09-08', 'shift' => 'Morning', 'vlcUploaderCode' => '290626', 'vlcName' => 'Sangeeta', 'milkWeightLtr' => 20.25, 'fatPercentage' => 4.5, 'snfPercentage' => 7.4])
        ->assertCreated()->json('data._id');
    $this->postJson('/api/sub-admin/manual-milk-report-entry', ['docDate' => '2025-09-09', 'shift' => 'Evening', 'vlcUploaderCode' => '290627', 'vlcName' => 'Ram', 'milkWeightLtr' => 10, 'fatPercentage' => 4, 'snfPercentage' => 8])->assertCreated();

    $this->getJson('/api/sub-admin/get-uploaded-milk-report?search=sangee')->assertOk()
        ->assertJsonPath('pagination.totalReports', 1)->assertJsonPath('summary.totalMilkWeightLtr', 30.25);
    $this->getJson('/api/sub-admin/get-uploaded-milk-report?search=08-09-2025')->assertJsonPath('pagination.totalReports', 1);
    $this->getJson('/api/sub-admin/get-uploaded-milk-report?shift=Evening&startDate=2025-09-09&endDate=2025-09-09')
        ->assertJsonPath('summary.totalRecords', 1);

    $this->putJson("/api/sub-admin/update-milk-report/{$id}", ['milkWeightLtr' => 21])->assertOk()
        ->assertJsonPath('data.edited', true)->assertJsonPath('data.history.0.milkWeightLtr', 20.25);

    // Another sub-admin cannot edit or delete it.
    actAs(User::factory()->subAdmin()->create());
    $this->putJson("/api/sub-admin/update-milk-report/{$id}", ['milkWeightLtr' => 1])->assertNotFound();
    $this->deleteJson("/api/sub-admin/delete-milk-report/{$id}")->assertNotFound();

    actAs($me);
    $this->postJson('/api/sub-admin/bulk-delete-milk-reports', ['date' => '2025-09-09', 'shift' => 'All'])->assertOk()->assertJson(['deletedCount' => 1]);
    $this->postJson('/api/sub-admin/bulk-delete-milk-reports', ['date' => '2025-09-09', 'shift' => 'All'])->assertNotFound();
    $this->deleteJson("/api/sub-admin/delete-milk-report/{$id}")->assertOk();
    expect(MilkReport::count())->toBe(0);
});

it('imports, adds, edits and deletes sales reports', function () {
    actingAsRole(Role::SubAdmin);
    $this->postJson('/api/sub-admin/upload-sales-report', ['file' => Xlsx::sales([
        ['08/09/2025', '290626', 'CF01', 'Cattle Feed', 3],
        ['bad', '290626', 'CF01', 'Cattle Feed', 3],
    ])])->assertOk()->assertJson(['rowsLength' => 1]);

    $id = $this->postJson('/api/sub-admin/add-sales-report', ['itemCode' => 'MM', 'itemName' => 'Mineral Mix', 'vlcUploaderCode' => '290627', 'quantity' => 2, 'docDate' => '09/09/2025'])
        ->assertCreated()->assertJsonPath('report.docDate', '2025-09-09')->json('report._id');
    $this->getJson('/api/sub-admin/get-uploaded-sales-report?search=mineral')->assertJson(['totalReports' => 1]);
    $this->putJson("/api/sub-admin/update-sales-report/{$id}", ['quantity' => 5])->assertOk()->assertJsonPath('data.history.0.quantity', 2);
    $this->deleteJson("/api/sub-admin/delete-sales-report/{$id}")->assertOk();
    expect(SalesReport::count())->toBe(1);
});
