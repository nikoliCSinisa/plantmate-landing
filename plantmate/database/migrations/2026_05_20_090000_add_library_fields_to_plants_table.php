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
            $table->string('normalized_name')->nullable()->after('name')->index();
            $table->string('category')->nullable()->after('latin_name');
            $table->string('sun_requirement')->nullable()->after('sun_needs');
            $table->string('water_requirement')->nullable()->after('water_needs');
            $table->json('companion_good')->nullable()->after('soil_preference');
            $table->json('companion_bad')->nullable()->after('companion_good');
            $table->string('rotation_family')->nullable()->after('companion_bad');
            $table->string('source')->nullable()->after('rotation_family');
            $table->string('external_id')->nullable()->after('source');
        });

        DB::table('plants')->orderBy('id')->chunkById(100, function ($plants) {
            foreach ($plants as $plant) {
                DB::table('plants')
                    ->where('id', $plant->id)
                    ->update([
                        'normalized_name' => trim(mb_strtolower((string) $plant->name)),
                        'sun_requirement' => $plant->sun_needs,
                        'water_requirement' => $plant->water_needs,
                    ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->dropIndex(['normalized_name']);
            $table->dropColumn([
                'normalized_name',
                'category',
                'sun_requirement',
                'water_requirement',
                'companion_good',
                'companion_bad',
                'rotation_family',
                'source',
                'external_id',
            ]);
        });
    }
};
