<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ignored_duplicate_groups')) {
            Schema::create('ignored_duplicate_groups', function (Blueprint $table) {
                $table->id();
                $table->string('group_signature')->unique();
                $table->string('group_key')->nullable();
                $table->json('plant_ids');
                $table->json('signals')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ignored_duplicate_groups');
    }
};
