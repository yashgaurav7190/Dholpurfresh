<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The organisation's master route list: 1-31 and the "B" routes.
 * Routes that already exist are left as they are.
 */
return new class extends Migration
{
    /** Numbers that also have a "B" route. */
    private const WITH_B = [1, 4, 6, 7, 8, 9, 10, 11, 12, 14, 15, 18, 19, 29];

    public function up(): void
    {
        $now = now();
        $rows = [];
        foreach (range(1, 31) as $number) {
            $rows[] = ['route' => (string) $number, 'created_at' => $now, 'updated_at' => $now];
            if (in_array($number, self::WITH_B, true)) {
                $rows[] = ['route' => "{$number}B", 'created_at' => $now, 'updated_at' => $now];
            }
        }

        DB::table('routes')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        // Kept on purpose: supervisors and vendors may already use these
        // routes, and some may have existed before this migration.
    }
};
