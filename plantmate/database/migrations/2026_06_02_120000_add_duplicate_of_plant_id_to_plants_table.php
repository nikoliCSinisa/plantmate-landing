<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('plants', 'duplicate_of_plant_id')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->foreignId('duplicate_of_plant_id')
                    ->nullable()
                    ->after('is_duplicate')
                    ->constrained('plants')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plants', 'duplicate_of_plant_id')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->dropConstrainedForeignId('duplicate_of_plant_id');
            });
        }
    }
};
