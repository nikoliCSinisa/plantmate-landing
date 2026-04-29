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
        Schema::create('plants', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('latin_name')->nullable();

            $table->text('description')->nullable();

            $table->string('sun_needs')->nullable();
            $table->string('water_needs')->nullable();
            $table->string('soil_preference')->nullable();

            $table->string('sowing_months')->nullable();
            $table->string('harvest_months')->nullable();

            $table->text('common_pests')->nullable();
            $table->text('common_diseases')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plants');
    }
};
