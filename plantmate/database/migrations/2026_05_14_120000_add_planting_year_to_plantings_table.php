<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plantings', function (Blueprint $table) {
            $table->unsignedSmallInteger('planting_year')
                ->nullable()
                ->after('season_id');
        });

        DB::table('plantings')->orderBy('id')->chunkById(100, function ($plantings) {
            foreach ($plantings as $planting) {
                $year = $planting->planted_at
                    ? (int) date('Y', strtotime($planting->planted_at))
                    : (int) now()->year;

                DB::table('plantings')
                    ->where('id', $planting->id)
                    ->update(['planting_year' => $year]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plantings', function (Blueprint $table) {
            $table->dropColumn('planting_year');
        });
    }
};
