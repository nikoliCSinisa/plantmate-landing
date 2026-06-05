<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $this->rebuildSqlitePlantingsTable(nullable: true);
            return;
        }

        Schema::table('plantings', function (Blueprint $table) {
            $table->dropForeign(['growing_area_id']);
        });

        Schema::table('plantings', function (Blueprint $table) {
            $table->foreignId('growing_area_id')->nullable()->change();
        });

        Schema::table('plantings', function (Blueprint $table) {
            $table->foreign('growing_area_id')
                ->references('id')
                ->on('growing_areas')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $this->rebuildSqlitePlantingsTable(nullable: false);
            return;
        }

        Schema::table('plantings', function (Blueprint $table) {
            $table->dropForeign(['growing_area_id']);
        });

        Schema::table('plantings', function (Blueprint $table) {
            $table->foreignId('growing_area_id')->nullable(false)->change();
        });

        Schema::table('plantings', function (Blueprint $table) {
            $table->foreign('growing_area_id')
                ->references('id')
                ->on('growing_areas')
                ->cascadeOnDelete();
        });
    }

    private function rebuildSqlitePlantingsTable(bool $nullable): void
    {
        Schema::disableForeignKeyConstraints();
        $hasGrowingAreaId = Schema::hasColumn('plantings', 'growing_area_id');

        Schema::create('plantings_new', function (Blueprint $table) use ($nullable) {
            $table->id();
            $table->foreignId('growing_area_id')
                ->nullable($nullable)
                ->constrained()
                ->onDelete($nullable ? 'set null' : 'cascade');
            $table->foreignId('plant_id')
                ->constrained()
                ->onDelete('cascade');
            $table->date('planted_at')->nullable();
            $table->date('expected_harvest_at')->nullable();
            $table->enum('status', ['active', 'harvested', 'failed', 'archived'])
                ->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->foreignId('season_id')
                ->nullable()
                ->constrained()
                ->onDelete('set null');
            $table->unsignedSmallInteger('planting_year')->nullable();
            $table->json('awareness_snapshot')->nullable();
        });

        $growingAreaSelect = $hasGrowingAreaId ? 'growing_area_id' : 'null as growing_area_id';

        DB::statement("
            INSERT INTO plantings_new (
                id, growing_area_id, plant_id, planted_at, expected_harvest_at,
                status, notes, created_at, updated_at, season_id, planting_year, awareness_snapshot
            )
            SELECT
                id, {$growingAreaSelect}, plant_id, planted_at, expected_harvest_at,
                status, notes, created_at, updated_at, season_id, planting_year, awareness_snapshot
            FROM plantings
        ");

        Schema::drop('plantings');
        Schema::rename('plantings_new', 'plantings');
        Schema::enableForeignKeyConstraints();
    }
};
