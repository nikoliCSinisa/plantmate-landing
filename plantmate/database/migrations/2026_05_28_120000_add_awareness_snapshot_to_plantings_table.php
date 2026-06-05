<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plantings', function (Blueprint $table) {
            $table->json('awareness_snapshot')
                ->nullable()
                ->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('plantings', function (Blueprint $table) {
            $table->dropColumn('awareness_snapshot');
        });
    }
};
