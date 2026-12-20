<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit trail (Mongo "histories") and the single maintenance flag
     * (Mongo "maintenances"). Mongo's "expiredTokens" blacklist is not needed:
     * Sanctum deletes the token on logout.
     */
    public function up(): void
    {
        Schema::create('histories', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 20)->nullable()->index();
            $table->string('action_type', 50)->index();
            $table->string('target_type', 50)->nullable()->index();
            $table->string('target_id', 64)->nullable()->comment('Target primary key, or legacy ObjectId for imported rows');
            $table->json('details')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('sub_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('maintenance_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_maintenance_mode')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_settings');
        Schema::dropIfExists('histories');
    }
};
