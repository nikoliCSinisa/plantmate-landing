<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');

            Schema::create('seasons_tmp', function (Blueprint $table) {
                $table->id();
                $table->foreignId('garden_id')
                    ->constrained()
                    ->onDelete('cascade');
                $table->string('name');
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();
            });

            DB::table('seasons')->orderBy('id')->get()->each(function ($season) {
                DB::table('seasons_tmp')->insert([
                    'id' => $season->id,
                    'garden_id' => $season->garden_id,
                    'name' => $season->name,
                    'start_date' => $season->start_date,
                    'end_date' => $season->end_date,
                    'status' => $season->status,
                    'created_at' => $season->created_at,
                    'updated_at' => $season->updated_at,
                ]);
            });

            Schema::drop('seasons');
            Schema::rename('seasons_tmp', 'seasons');

            DB::statement('PRAGMA foreign_keys=ON');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE seasons MODIFY status VARCHAR(20) NOT NULL DEFAULT 'active'");

            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE seasons ALTER COLUMN status TYPE VARCHAR(20)');
            DB::statement("ALTER TABLE seasons ALTER COLUMN status SET DEFAULT 'active'");

            return;
        }

        Schema::table('seasons', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->change();
        });
    }

    public function down(): void
    {
        DB::table('seasons')
            ->where('status', 'inactive')
            ->update(['status' => 'archived']);

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');

            Schema::create('seasons_tmp', function (Blueprint $table) {
                $table->id();
                $table->foreignId('garden_id')
                    ->constrained()
                    ->onDelete('cascade');
                $table->string('name');
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->enum('status', ['active', 'archived'])->default('active');
                $table->timestamps();
            });

            DB::table('seasons')->orderBy('id')->get()->each(function ($season) {
                DB::table('seasons_tmp')->insert([
                    'id' => $season->id,
                    'garden_id' => $season->garden_id,
                    'name' => $season->name,
                    'start_date' => $season->start_date,
                    'end_date' => $season->end_date,
                    'status' => $season->status,
                    'created_at' => $season->created_at,
                    'updated_at' => $season->updated_at,
                ]);
            });

            Schema::drop('seasons');
            Schema::rename('seasons_tmp', 'seasons');

            DB::statement('PRAGMA foreign_keys=ON');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE seasons MODIFY status ENUM('active','archived') NOT NULL DEFAULT 'active'");

            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE seasons ALTER COLUMN status TYPE VARCHAR(20)');
            return;
        }

        Schema::table('seasons', function (Blueprint $table) {
            $table->enum('status', ['active', 'archived'])->default('active')->change();
        });
    }
};
