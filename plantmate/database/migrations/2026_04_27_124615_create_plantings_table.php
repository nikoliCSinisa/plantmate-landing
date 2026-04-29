<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('plantings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('growing_area_id')
                ->constrained()
                ->onDelete('cascade');

            $table->foreignId('plant_id')
                ->constrained()
                ->onDelete('cascade');

            $table->date('planted_at')->nullable();
            $table->date('expected_harvest_at')->nullable();

            $table->enum('status', ['active', 'harvested', 'failed', 'archived'])
                ->default('active');

            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plantings');
    }
};
