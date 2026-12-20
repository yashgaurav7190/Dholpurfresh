<?php

use App\Enums\Role;
use App\Models\User;
use Tests\Support\Xlsx;

it('uploads a fixed inventory catalog, issues it and records usage', function () {
    $sub = User::factory()->subAdmin()->create();
    actingAsRole(Role::Admin);
    $this->postJson('/api/admin/fixed-inventory', ['subAdminId' => $sub->id, 'items' => [['itemName' => 'Chair', 'issuedQuantity' => 2]]])
        ->assertStatus(400)->assertJson(['message' => 'Upload the Fixed Inventory master list before issuing quantities.']);

    $this->postJson('/api/admin/fixed-inventory/upload', ['subAdminId' => $sub->id, 'file' => Xlsx::upload([['Item Name', 'Qty'], ['Chair', 4], ['Table', 1]])])
        ->assertOk()->assertJsonPath('data.catalog', ['Chair', 'Table'])->assertJsonPath('data.items.0.issuedQuantity', 4);
    $this->postJson('/api/admin/fixed-inventory', ['subAdminId' => $sub->id, 'items' => [['itemName' => 'Sofa', 'issuedQuantity' => 1]]])->assertStatus(400);

    actAs($sub);
    $this->postJson('/api/sub-admin/fixed-inventory/use', ['itemName' => 'chair', 'quantity' => 3])->assertOk()->assertJsonPath('data.items.0.usedQuantity', 3);
    $this->postJson('/api/sub-admin/fixed-inventory/use', ['itemName' => 'chair', 'quantity' => 2])->assertStatus(400);

    actingAsRole(Role::Admin);
    $this->postJson('/api/admin/fixed-inventory', ['subAdminId' => $sub->id, 'items' => [['itemName' => 'Chair', 'issuedQuantity' => 2]]])
        ->assertStatus(400);
    $this->getJson("/api/admin/fixed-inventory?subAdminId={$sub->id}")->assertJsonPath('data.items.0.history.1.action', 'USED');
});

it('uploads, merges, edits and deletes milk van timetable rows', function () {
    actingAsRole(Role::SubAdmin);
    $this->getJson('/api/sub-admin/milk-van-timetable')->assertOk()->assertJson(['timetable' => null]);
    $header = ['Route Name', 'RT NO.', 'Vehicle No.'];
    $this->postJson('/api/sub-admin/milk-van-timetable', ['file' => Xlsx::upload([['Name', 'Vehicle'], ['a', 'b']])])->assertStatus(400);

    $this->postJson('/api/sub-admin/milk-van-timetable', ['file' => Xlsx::upload([$header, ['Lakhana', 6, 'RJ11'], ['Bari', 7, 'RJ12']])])
        ->assertOk()->assertJsonCount(2, 'timetable.rows')->assertJsonPath('timetable.rows.0.routeNumber', '6');
    $rows = $this->postJson('/api/sub-admin/milk-van-timetable', ['file' => Xlsx::upload([$header, ['Bari', 7, 'RJ99'], ['New', 8, 'RJ13']])])
        ->assertOk()->assertJsonCount(3, 'timetable.rows')->json('timetable.rows');
    expect($rows[1]['Vehicle No.'])->toBe('RJ99');

    $this->putJson('/api/sub-admin/milk-van-timetable/8', ['row' => ['Route Name' => 'Renamed', 'RT NO.' => '8', 'Vehicle No.' => 'X']])
        ->assertOk()->assertJsonPath('timetable.rows.2.Route Name', 'Renamed');
    $this->deleteJson('/api/sub-admin/milk-van-timetable/6')->assertOk()->assertJsonCount(2, 'timetable.rows');
    $this->deleteJson('/api/sub-admin/milk-van-timetable/6')->assertNotFound();
});
