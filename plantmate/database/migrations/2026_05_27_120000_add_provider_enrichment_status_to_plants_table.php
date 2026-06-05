<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->string('enrichment_status')->nullable()->after('external_id');
            $table->timestamp('last_enriched_at')->nullable()->after('enrichment_status');
            $table->string('enrichment_source')->nullable()->after('last_enriched_at');
            $table->text('last_enrichment_error')->nullable()->after('enrichment_source');
        });
    }

    public function down(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->dropColumn([
                'enrichment_status',
                'last_enriched_at',
                'enrichment_source',
                'last_enrichment_error',
            ]);
        });
    }
};
