<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('growing_areas', function (Blueprint $table) {
            $table->foreignId('merged_into_growing_area_id')
                ->nullable()
                ->after('position')
                ->constrained('growing_areas')
                ->nullOnDelete();
            $table->timestamp('merged_at')->nullable()->after('merged_into_growing_area_id');
        });
    }

    public function down(): void
    {
        Schema::table('growing_areas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_growing_area_id');
            $table->dropColumn('merged_at');
        });
    }
};
