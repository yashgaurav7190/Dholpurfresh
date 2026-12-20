<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sales rows (Mongo "salesreports") and their edit history.
     */
    public function up(): void
    {
        Schema::create('sales_reports', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->timestamp('uploaded_on');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('item_code', 100);
            $table->string('item_name');
            $table->string('vlc_uploader_code', 50);
            $table->decimal('quantity', 14, 4);
            $table->date('doc_date');
            $table->boolean('edited')->default(false);
            $table->timestamps();

            $table->index(['uploaded_by', 'doc_date']);
            $table->index(['vlc_uploader_code', 'doc_date']);
            $table->index('uploaded_on');
        });

        Schema::create('sales_report_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_report_id')->constrained()->cascadeOnDelete();
            $table->string('item_code', 100)->nullable();
            $table->string('item_name')->nullable();
            $table->string('vlc_uploader_code', 50)->nullable();
            $table->decimal('quantity', 14, 4)->nullable();
            $table->date('doc_date')->nullable();
            $table->timestamp('edited_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_report_histories');
        Schema::dropIfExists('sales_reports');
    }
};
