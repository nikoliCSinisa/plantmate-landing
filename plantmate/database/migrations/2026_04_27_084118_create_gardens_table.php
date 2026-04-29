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
        Schema::create('gardens', function (Blueprint $table) {
            $table->id();

            $table->string('name');

            $table->string('location')->nullable();

            $table->enum('garden_type', ['classic', 'raised_beds', 'mixed'])
                ->default('classic');

            $table->string('soil_type')->nullable();

            $table->text('climate_note')->nullable();

            $table->float('size')->nullable(); // m2 opcionalno

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gardens');
    }
};
