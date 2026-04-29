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
        Schema::create('growing_areas', function (Blueprint $table) {
            $table->id();

            $table->foreignId('garden_id')
                ->constrained()
                ->onDelete('cascade');

            $table->string('name');

            $table->enum('type', ['field', 'bed', 'greenhouse', 'other'])
                ->default('field');

            $table->text('description')->nullable();

            $table->integer('position')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('growing_areas');
    }
};
