<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('plants', 'is_duplicate')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->boolean('is_duplicate')
                    ->default(false)
                    ->after('validation_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plants', 'is_duplicate')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->dropColumn('is_duplicate');
            });
        }
    }
};
