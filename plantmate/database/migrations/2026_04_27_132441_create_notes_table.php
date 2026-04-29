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
        Schema::create('notes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('garden_id')
                ->constrained()
                ->onDelete('cascade');

            $table->foreignId('growing_area_id')
                ->nullable()
                ->constrained()
                ->onDelete('set null');

            $table->foreignId('planting_id')
                ->nullable()
                ->constrained()
                ->onDelete('set null');

            $table->foreignId('season_id')
                ->nullable()
                ->constrained()
                ->onDelete('set null');

            $table->string('title')->nullable();
            $table->text('content');

            $table->timestamp('archived_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
