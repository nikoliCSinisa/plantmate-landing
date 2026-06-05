<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->text('care_notes')->nullable()->after('fertilization_notes');
            $table->unsignedTinyInteger('sun_level')->nullable()->after('sun_requirement');
            $table->unsignedTinyInteger('water_level')->nullable()->after('water_requirement');
            $table->unsignedTinyInteger('soil_level')->nullable()->after('soil_preference');
        });

        DB::table('plants')
            ->whereNull('care_notes')
            ->whereNotNull('fertilization_notes')
            ->update([
                'care_notes' => DB::raw('fertilization_notes'),
            ]);
    }

    public function down(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->dropColumn([
                'care_notes',
                'sun_level',
                'water_level',
                'soil_level',
            ]);
        });
    }
};
