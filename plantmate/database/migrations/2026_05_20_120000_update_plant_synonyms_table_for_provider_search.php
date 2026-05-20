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
            $table->string('provider_search_name')->nullable()->after('local_name');
            $table->string('display_name')->nullable()->after('provider_search_name');
        });

        DB::table('plant_synonyms')->orderBy('id')->chunkById(100, function ($synonyms) {
            foreach ($synonyms as $synonym) {
                DB::table('plant_synonyms')
                    ->where('id', $synonym->id)
                    ->update([
                        'provider_search_name' => $synonym->search_name,
                        'display_name' => $synonym->local_name,
                    ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('plant_synonyms', function (Blueprint $table) {
            $table->dropColumn([
                'provider_search_name',
                'display_name',
            ]);
        });
    }
};
