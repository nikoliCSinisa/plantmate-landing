<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('plants', 'validation_status')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->string('validation_status')
                    ->default('pending')
                    ->after('enrichment_source');
            });
        }

        DB::table('plants')
            ->whereNull('validation_status')
            ->update([
                'validation_status' => 'pending',
            ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('plants', 'validation_status')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->dropColumn('validation_status');
            });
        }
    }
};
