<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plant_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->string('locale')->default('sr');
            $table->string('name');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['plant_id', 'locale']);
        });

        $timestamp = now();

        DB::table('plants')
            ->orderBy('id')
            ->chunkById(100, function ($plants) use ($timestamp) {
                foreach ($plants as $plant) {
                    $name = trim((string) ($plant->name ?? ''));

                    if ($name === '') {
                        continue;
                    }

                    DB::table('plant_translations')->updateOrInsert(
                        [
                            'plant_id' => $plant->id,
                            'locale' => 'sr',
                        ],
                        [
                            'name' => $name,
                            'is_primary' => true,
                            'updated_at' => $timestamp,
                            'created_at' => $timestamp,
                        ],
                    );
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_translations');
    }
};
