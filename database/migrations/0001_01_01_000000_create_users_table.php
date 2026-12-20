<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Users of every role (SuperAdmin, Admin, SubAdmin, Supervisor, Vendor).
     *
     * Mirrors the Mongo "users" collection. The embedded `address` document is
     * flattened into columns (it is always exactly one address), the
     * `supervisorRoutes` array lives in `supervisor_routes`, and OTPs are
     * stored hashed instead of in plain text.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique()->comment('Original MongoDB ObjectId');
            $table->string('name');
            $table->string('nick_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone_no', 20);
            $table->string('role', 20)->index()->comment('Account type; mirrors the assigned Spatie role');
            $table->string('vendor_id', 20)->nullable()->unique();
            $table->string('supervisor_id', 20)->nullable()->unique();
            $table->string('zone')->nullable()->unique();
            $table->string('route', 100)->nullable()->index()->comment('Vendor route value (see routes.route)');

            $table->string('address_line')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pincode', 10)->nullable();

            $table->foreignId('onboarded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('otp_hash')->nullable();
            $table->unsignedSmallInteger('otp_attempts')->default(0)->comment('OTPs sent in the current window');
            $table->unsignedSmallInteger('otp_failed_attempts')->default(0);
            $table->timestamp('otp_sent_at')->nullable();
            $table->timestamp('otp_expires_at')->nullable();

            $table->string('password')->nullable();
            $table->string('password_otp_hash')->nullable();
            $table->timestamp('password_otp_expires_at')->nullable();

            $table->boolean('disabled')->default(false);
            $table->boolean('deleted')->default(false)->comment('Soft-delete flag (supervisors)');
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index(['role', 'onboarded_by']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
