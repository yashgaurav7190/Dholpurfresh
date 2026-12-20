<?php

use App\Enums\Role;
use App\Models\AssetsReport;
use App\Models\UsedAsset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Xlsx;

beforeEach(function () {
    Storage::fake('local');
    $this->sub = User::factory()->subAdmin()->create();
    actingAsRole(Role::Admin);
    $this->postJson('/api/admin/add-issued-assets', ['subAdminId' => $this->sub->id, 'ekoDps' => 10, 'battery' => 5])->assertCreated();
    $this->postJson('/api/admin/add-issued-assets', ['subAdminId' => $this->sub->id])->assertStatus(409);
    actAs($this->sub);
});

it('records assets for a VLC within the issued stock', function () {
    $this->postJson('/api/sub-admin/add-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 11])
        ->assertStatus(400)->assertJsonPath('detailedErrors.0.field', 'ekoDps')->assertJsonPath('detailedErrors.0.available', 10);

    $this->postJson('/api/sub-admin/add-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 4, 'battery' => 2])->assertOk();
    $this->postJson('/api/sub-admin/add-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 1])->assertStatus(409);
    expect(UsedAsset::first()->eko_dps)->toBe(4);

    // Raise to 10: 6 more needed, 6 available.
    $this->postJson('/api/sub-admin/update-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 10])->assertOk()
        ->assertJsonPath('data.history.0.ekoDps', '4');
    $this->postJson('/api/sub-admin/update-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 11])->assertStatus(400);
    $this->postJson('/api/sub-admin/update-assets-report', ['vlcCode' => '290626', 'rtNo' => '6', 'ekoDps' => 10])
        ->assertStatus(400)->assertJson(['message' => 'No changes detected. Provide new values to update.']);
    expect(UsedAsset::first()->eko_dps)->toBe(10);

    $this->getJson('/api/sub-admin/get-issued-assets-report')->assertOk()->assertJsonPath('usedAssets.ekoDps', 10);
    $this->getJson('/api/sub-admin/get-asset-by-vlc-code?vlcCode=290626')->assertJsonCount(1, 'records');
});

it('imports an assets sheet, merging repeated rows and checking stock', function () {
    $header = ['VLC CODE', 'RT NO', 'VLC NAME', 'DPS', 'BATTERY', 'REMARK'];
    $this->postJson('/api/sub-admin/upload-assets-excel', ['file' => Xlsx::upload([$header, ['1', '1', 'A', 20, 0, '']])])
        ->assertStatus(400)->assertJsonPath('detailedErrors.0.field', 'ekoDps');

    $this->postJson('/api/sub-admin/upload-assets-excel', ['file' => Xlsx::upload([
        $header, ['1', '1', 'A', 3, 1, 'x'], ['', '', 'filler', '', '', 'note'], ['1', '1', 'A', 5, 1, 'y'], ['2', '', 'B', 2, 2, ''],
    ])])->assertOk()->assertJson(['inserted' => 2, 'updated' => 0])->assertJsonCount(1, 'merged')->assertJsonCount(1, 'skipped');

    expect(UsedAsset::first()->only(['eko_dps', 'battery']))->toBe(['eko_dps' => 7, 'battery' => 3]);

    $this->postJson('/api/sub-admin/upload-assets-excel', ['file' => Xlsx::upload([$header, ['1', '1', 'A', 1, 0, '']])])
        ->assertOk()->assertJson(['updated' => 1]);
    expect(UsedAsset::first()->eko_dps)->toBe(3)->and(AssetsReport::count())->toBe(2);

    $this->postJson('/api/sub-admin/upload-assets-excel', ['file' => Xlsx::upload([$header, ['', '', '', 2, 0, '']])])
        ->assertStatus(400)->assertJsonPath('detailedErrors.0.row', 2);
});

it('does not let an admin lower issued stock below what is used', function () {
    $this->postJson('/api/sub-admin/add-assets-report', ['vlcCode' => '9', 'battery' => 4])->assertOk();
    actingAsRole(Role::Admin);
    $id = $this->getJson("/api/admin/get-issued-assets-report?subAdminId={$this->sub->id}")->json('data._id');
    $this->postJson('/api/admin/update-issued-assets', ['_id' => $id, 'battery' => 3])->assertStatus(400);
    $this->postJson('/api/admin/update-issued-assets', ['_id' => $id, 'battery' => 8])->assertOk()
        ->assertJsonPath('data.battery', 8)->assertJsonPath('data.history.0.battery', '5');
    $this->getJson('/api/admin/get-all-issued-assets-report')->assertOk()->assertJsonPath('data.0.subAdminId.email', $this->sub->email);
});
