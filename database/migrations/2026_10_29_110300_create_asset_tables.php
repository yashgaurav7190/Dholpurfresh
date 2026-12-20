<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The 19 fixed asset types. Issued, used and per-VLC quantities are
     * compared column by column ("available = issued - used"), so each type
     * stays a column rather than a row in a key/value table.
     */
    private const QUANTITY_COLUMNS = [
        'eko_dps', 'bond_kanha', 'eko_bond', 'ews_platform', 'ews_display',
        'battery', 'solar_panel', 'controller', 'alu_can', 'alu_lid',
        'ss_can', 'ss_lid', 'pvc_can', 'pvc_lid', 'charger_12v',
        'keyboard', 'ss_plunger', 'stirrer', 'thermal_printer',
    ];

    public function up(): void
    {
        // Assets an Admin issued to a SubAdmin (Mongo "issued-assets-to-sub-admins").
        Schema::create('issued_assets', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->timestamp('uploaded_on');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('sub_admin_id')->unique()->constrained('users')->cascadeOnDelete();
            $this->quantities($table);
            $table->timestamps();
        });

        Schema::create('issued_asset_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issued_asset_id')->constrained()->cascadeOnDelete();
            $this->quantities($table, nullable: true);
            $table->timestamp('changed_on')->nullable();
        });

        // Running total a SubAdmin has handed out to VLCs (Mongo "used-assets-to-vendors").
        Schema::create('used_assets', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->timestamp('uploaded_on');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('sub_admin_id')->unique()->constrained('users')->cascadeOnDelete();
            $this->quantities($table);
            $table->timestamps();
        });

        Schema::create('used_asset_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('used_asset_id')->constrained()->cascadeOnDelete();
            $this->quantities($table, nullable: true);
            $table->timestamp('changed_on')->nullable();
        });

        // Assets held by one VLC under one RT No (Mongo "assetsreports").
        Schema::create('assets_reports', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->timestamp('uploaded_on');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('vlc_code', 50);
            $table->string('rt_no', 50)->default('');
            $table->string('vlc_name')->default('');
            $this->quantities($table);
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->unique(['vlc_code', 'rt_no']);
            $table->index(['uploaded_by', 'uploaded_on']);
        });

        Schema::create('assets_report_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assets_report_id')->constrained()->cascadeOnDelete();
            $table->string('vlc_name')->nullable();
            $this->quantities($table, nullable: true);
            $table->text('remark')->nullable();
            $table->timestamp('changed_on')->nullable();
        });
    }

    private function quantities(Blueprint $table, bool $nullable = false): void
    {
        foreach (self::QUANTITY_COLUMNS as $column) {
            $nullable
                ? $table->unsignedInteger($column)->nullable()
                : $table->unsignedInteger($column)->default(0);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assets_report_histories');
        Schema::dropIfExists('assets_reports');
        Schema::dropIfExists('used_asset_histories');
        Schema::dropIfExists('used_assets');
        Schema::dropIfExists('issued_asset_histories');
        Schema::dropIfExists('issued_assets');
    }
};
