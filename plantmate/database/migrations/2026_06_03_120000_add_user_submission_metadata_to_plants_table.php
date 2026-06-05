<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            if (!Schema::hasColumn('plants', 'submitted_by_user')) {
                $table->boolean('submitted_by_user')->default(false)->after('source');
            }

            if (!Schema::hasColumn('plants', 'submitted_by_user_id')) {
                $table->foreignId('submitted_by_user_id')
                    ->nullable()
                    ->after('submitted_by_user')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('plants', 'submitted_from_garden_id')) {
                $table->foreignId('submitted_from_garden_id')
                    ->nullable()
                    ->after('submitted_by_user_id')
                    ->constrained('gardens')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('plants', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('submitted_from_garden_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            if (Schema::hasColumn('plants', 'submitted_from_garden_id')) {
                $table->dropConstrainedForeignId('submitted_from_garden_id');
            }

            if (Schema::hasColumn('plants', 'submitted_by_user_id')) {
                $table->dropConstrainedForeignId('submitted_by_user_id');
            }

            if (Schema::hasColumn('plants', 'submitted_at')) {
                $table->dropColumn('submitted_at');
            }

            if (Schema::hasColumn('plants', 'submitted_by_user')) {
                $table->dropColumn('submitted_by_user');
            }
        });
    }
};
