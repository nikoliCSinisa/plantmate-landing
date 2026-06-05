<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plant_synonyms', function (Blueprint $table) {
            $table->string('alias_type')->nullable()->after('display_name');
            $table->string('source')->nullable()->after('alias_type');
        });

        DB::table('plant_synonyms')
            ->whereNull('alias_type')
            ->update([
                'alias_type' => 'local_name',
                'source' => 'seed',
            ]);
    }

    public function down(): void
    {
        Schema::table('plant_synonyms', function (Blueprint $table) {
            $table->dropColumn([
                'alias_type',
                'source',
            ]);
        });
    }
};
