<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fixed inventory per SubAdmin (Mongo "fixedInventories"). The embedded
     * items and their history arrays are normalised. `catalog` (the ordered
     * master item list, replaced wholesale on every upload) and `uploaded_rows`
     * (the raw Excel rows, whose columns vary per file) stay JSON.
     */
    public function up(): void
    {
        Schema::create('fixed_inventories', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->foreignId('sub_admin_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('uploaded_file_name')->default('');
            $table->json('uploaded_rows')->nullable();
            $table->json('catalog')->nullable();
            $table->timestamps();
        });

        Schema::create('fixed_inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_inventory_id')->constrained()->cascadeOnDelete();
            $table->string('item_name');
            $table->unsignedInteger('issued_quantity')->default(0);
            $table->unsignedInteger('used_quantity')->default(0);
            $table->timestamps();

            $table->unique(['fixed_inventory_id', 'item_name']);
        });

        Schema::create('fixed_inventory_item_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_inventory_item_id')->constrained()->cascadeOnDelete();
            $table->enum('action', ['ISSUED', 'UPDATED', 'USED', 'DELETED']);
            $table->unsignedInteger('quantity')->default(0);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_on')->useCurrent();
            $table->string('note')->default('');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_inventory_item_histories');
        Schema::dropIfExists('fixed_inventory_items');
        Schema::dropIfExists('fixed_inventories');
    }
};
