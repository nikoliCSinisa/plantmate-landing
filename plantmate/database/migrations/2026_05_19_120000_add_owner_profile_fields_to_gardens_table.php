<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('gardens', function (Blueprint $table) {
            $table->string('owner_name')->nullable()->after('name');
            $table->string('owner_email')->nullable()->after('owner_name');
            $table->string('owner_avatar')->nullable()->after('owner_email');
            $table->enum('owner_gender', ['female', 'male', 'neutral'])
                ->nullable()
                ->after('owner_avatar');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gardens', function (Blueprint $table) {
            $table->dropColumn([
                'owner_name',
                'owner_email',
                'owner_avatar',
                'owner_gender',
            ]);
        });
    }
};
