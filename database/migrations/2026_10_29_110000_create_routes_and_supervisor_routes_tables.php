<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master route list (Mongo "routes") and the routes assigned to each
     * supervisor (the Mongo `users.supervisorRoutes` array).
     *
     * Routes are stored as strings: Mongo held a mix of numbers and strings and
     * every comparison in the Node code normalised them with String().
     */
    public function up(): void
    {
        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->char('legacy_id', 24)->nullable()->unique();
            $table->string('route', 100)->unique();
            $table->timestamps();
        });

        Schema::create('supervisor_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('route', 100)->index();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'route']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supervisor_routes');
        Schema::dropIfExists('routes');
    }
};
