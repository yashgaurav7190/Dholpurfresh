<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Password / OTP / passkey sign-in, authenticator-app two-factor
 * authentication and the Super Admin's login settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('password');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
        });

        // Same shape as spatie/laravel-passkeys' migration stub.
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authenticatable_id')->constrained('users', indexName: 'passkeys_authenticatable_fk')->cascadeOnDelete();
            $table->text('name');
            $table->text('credential_id');
            $table->json('data');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('login_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('password_enabled')->default(true);
            $table->boolean('otp_enabled')->default(true);
            $table->boolean('passkey_enabled')->default(true);
            $table->boolean('two_factor_enabled')->default(true);
            $table->string('default_method', 20)->default('password');
            $table->timestamps();
        });

        // Existing databases: roles other than Super Admin keep their saved
        // permissions on reseed, so grant the new self-service permission here.
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            $permission = Permission::findOrCreate('security.manage', 'web');
            foreach (['SuperAdmin', 'Admin', 'SubAdmin', 'Supervisor'] as $name) {
                Role::where('name', $name)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
            Role::where('name', 'SuperAdmin')->where('guard_name', 'web')->first()
                ?->givePermissionTo(Permission::findOrCreate('login-settings.manage', 'web'));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('login_settings');
        Schema::dropIfExists('passkeys');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
    }
};
