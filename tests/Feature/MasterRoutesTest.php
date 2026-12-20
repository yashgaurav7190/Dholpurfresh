<?php

use App\Models\CollectionRoute;

it('adds the master routes without touching existing ones', function () {
    $existing = CollectionRoute::create(['route' => '7']);
    $migration = require database_path('migrations/2026_12_20_110000_add_master_routes.php');
    $migration->up();
    $migration->up();

    $expected = preg_split('/[\s,]+/', '1, 1B, 2, 3, 4, 4B, 5, 6, 6B, 7, 7B, 8, 8B, 9, 9B, 10, 10B, 11, 11B, 12, 12B, 13, 14, 14B,
        15, 15B, 16, 17, 18, 18B, 19, 19B, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 29B, 30, 31');
    expect(CollectionRoute::pluck('route')->sort(SORT_STRING)->values()->all())->toBe(collect($expected)->sort(SORT_STRING)->values()->all())
        ->and($expected)->toHaveCount(45)
        ->and(CollectionRoute::where('route', '7')->value('id'))->toBe($existing->id);
});
