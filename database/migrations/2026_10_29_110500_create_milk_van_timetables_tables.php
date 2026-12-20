<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One uploaded milk van timetable per SubAdmin (Mongo "milkVanTimetables").
     * Columns come from whatever the uploaded sheet contains, so each row's
     * cells are JSON keyed by column name; the RT NO is promoted to a column
     * because rows are edited and deleted by it.
     */
    public function up(): void
    {
        Schema::create('milk_van_timetables', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->foreignId('sub_admin_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('original_file_name');
            $table->string('sheet_name');
            $table->json('columns');
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('milk_van_timetable_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milk_van_timetable_id')->constrained()->cascadeOnDelete();
            $table->string('route_number', 100);
            $table->unsignedInteger('position')->default(0);
            $table->json('data');
            $table->timestamps();

            $table->unique(['milk_van_timetable_id', 'route_number'], 'mvt_rows_timetable_route_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milk_van_timetable_rows');
        Schema::dropIfExists('milk_van_timetables');
    }
};
