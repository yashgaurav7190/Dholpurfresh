<?php

use App\Models\User;
use App\Support\UniqueUserId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** 32-character public user ID (see App\Support\UniqueUserId), also for existing users. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('unique_id', UniqueUserId::LENGTH)->nullable()->unique()->after('id')
                ->comment('Public ID; contains the Sub Admin / supervisor codes');
        });

        // Parents first: a supervisor's ID contains their Sub Admin's code, a vendor's both.
        foreach (['SuperAdmin', 'Admin', 'SubAdmin', 'Supervisor', 'Vendor'] as $role) {
            User::where('role', $role)->whereNull('unique_id')->eachById(
                fn (User $user) => DB::table('users')->where('id', $user->id)->update(['unique_id' => UniqueUserId::generate($user)]),
            );
        }

        Schema::table('users', fn (Blueprint $table) => $table->char('unique_id', UniqueUserId::LENGTH)->nullable(false)
            ->comment('Public ID; contains the Sub Admin / supervisor codes')->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('unique_id'));
    }
};
