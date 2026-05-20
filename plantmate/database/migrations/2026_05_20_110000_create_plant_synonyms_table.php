<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plant_synonyms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('local_name');
            $table->string('search_name');
            $table->string('language')->nullable();
            $table->timestamps();

            $table->unique(['local_name', 'search_name']);
            $table->index('local_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_synonyms');
    }
};
