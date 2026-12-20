<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Milk collection rows (Mongo "milkreports"). The embedded `history`
     * array becomes milk_report_histories, one row per edit.
     */
    public function up(): void
    {
        Schema::create('milk_reports', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->timestamp('uploaded_on');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->date('doc_date');
            $table->string('shift', 20);
            $table->string('vlc_uploader_code', 50);
            $table->string('vlc_name');
            $table->decimal('milk_weight_ltr', 14, 4);
            $table->decimal('fat_percentage', 8, 4);
            $table->decimal('snf_percentage', 8, 4);
            $table->boolean('edited')->default(false);
            $table->timestamps();

            $table->index(['uploaded_by', 'doc_date', 'shift']);
            $table->index(['vlc_uploader_code', 'doc_date']);
            $table->index('uploaded_on');
        });

        Schema::create('milk_report_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milk_report_id')->constrained()->cascadeOnDelete();
            $table->date('doc_date')->nullable();
            $table->string('shift', 20)->nullable();
            $table->string('vlc_uploader_code', 50)->nullable();
            $table->string('vlc_name')->nullable();
            $table->decimal('milk_weight_ltr', 14, 4)->nullable();
            $table->decimal('fat_percentage', 8, 4)->nullable();
            $table->decimal('snf_percentage', 8, 4)->nullable();
            $table->timestamp('edited_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milk_report_histories');
        Schema::dropIfExists('milk_reports');
    }
};
