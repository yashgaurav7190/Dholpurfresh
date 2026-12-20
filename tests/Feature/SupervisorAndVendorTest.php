<?php

use App\Models\AssetsReport;
use App\Models\MilkReport;
use App\Models\SalesReport;
use App\Models\User;

function milk(User $by, string $code, string $date, string $shift, float $w): void
{
    $r = new MilkReport(['uploaded_on' => now(), 'doc_date' => $date, 'shift' => $shift, 'vlc_uploader_code' => $code,
        'vlc_name' => 'V', 'milk_weight_ltr' => $w, 'fat_percentage' => 4, 'snf_percentage' => 8]);
    $r->uploaded_by = $by->id;
    $r->save();
}

beforeEach(function () {
    $this->sub = User::factory()->subAdmin()->create();
    $this->onRoute = User::factory()->vendor($this->sub, '7')->create(['vendor_id' => '111111']);
    $this->offRoute = User::factory()->vendor($this->sub, '8')->create(['vendor_id' => '222222']);
    $this->supervisor = User::factory()->supervisor($this->sub)->create();
    $this->supervisor->supervisorRoutes()->create(['route' => '7', 'position' => 0]);
    milk($this->sub, '111111', '2025-09-08', 'Morning', 10);
    milk($this->sub, '111111', '2025-09-08', 'Evening', 5);
    milk($this->sub, '222222', '2025-09-08', 'Morning', 99);
});

it('shows a supervisor only vendors on their routes, with milk stats', function () {
    actAs($this->supervisor);
    $this->getJson('/api/supervisor/get-dashboard-details')->assertOk()
        ->assertJson(['allVendorsCount' => 1, 'milkWeightSum' => 15, 'supervisorRoutes' => [7]]);
    $this->getJson('/api/supervisor/get-all-vendors?page=1&limit=10')->assertOk()
        ->assertJsonCount(1, 'vendors')->assertJsonPath('vendors.0.totalMilkQuantity', 15)->assertJsonPath('pagination.total', 1);
    $this->getJson('/api/supervisor/get-all-vendors-by-routes?route=8')->assertStatus(403);
    $this->getJson('/api/supervisor/get-milk-reports')->assertJson(['milkWeightSum' => 15, 'total' => 2]);
    $this->getJson('/api/supervisor/get-uploaded-milk-report')->assertJson(['totalReports' => 2]);
});

it('builds per-day milk stats for an in-scope vendor and hides others', function () {
    actAs($this->supervisor);
    $this->getJson('/api/supervisor/vendor/111111/reports?startDate=2025-09-07&endDate=2025-09-08')->assertOk()
        ->assertJsonPath('eachDayMilkStats.1', ['date' => '2025-09-08', 'MORNING' => 10, 'EVENING' => 5])
        ->assertJsonPath('totalMilkQuantity', 15)->assertJsonCount(2, 'milkReports');
    $this->getJson('/api/supervisor/vendor/222222/reports')->assertNotFound();
});

it('gives a vendor only their own reports', function () {
    $s = new SalesReport(['uploaded_on' => now(), 'item_code' => 'CF', 'item_name' => 'Feed', 'vlc_uploader_code' => '111111', 'quantity' => 2, 'doc_date' => '2025-09-08']);
    $s->uploaded_by = $this->sub->id;
    $s->save();
    $a = new AssetsReport(['uploaded_on' => now(), 'vlc_code' => '222222', 'rt_no' => '', 'eko_dps' => 1]);
    $a->uploaded_by = $this->sub->id;
    $a->save();

    actAs($this->onRoute);
    $this->getJson('/api/vendor/get-milk-report')->assertOk()->assertJsonPath('pagination.total', 2)
        ->assertJsonPath('data.0.shift', 'Morning')->assertJsonPath('data.0.docDate', '08-09-2025');
    $this->getJson('/api/vendor/get-sales-report')->assertJsonPath('pagination.total', 1);
    $this->getJson('/api/vendor/get-issued-assets')->assertJsonCount(0, 'data');
    $this->getJson('/api/vendor/profile-details')->assertJsonPath('data.vendorId', '111111');
});
