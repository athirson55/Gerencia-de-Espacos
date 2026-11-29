<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spaces', function (Blueprint $table) {
            $table->string('category')->nullable()->default(null)->change();
            $table->unsignedInteger('capacity')->nullable()->change();
            $table->string('location')->nullable()->change();
            $table->foreignId('responsible_id')->nullable()->change();
            $table->time('opens_at')->nullable()->default(null)->change();
            $table->time('closes_at')->nullable()->default(null)->change();
            $table->json('available_days')->nullable()->change();
            $table->unsignedSmallInteger('min_advance_days')->nullable()->default(null)->change();
            $table->unsignedSmallInteger('max_duration_hours')->nullable()->default(null)->change();
            $table->boolean('requires_approval')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        // Initial branded spaces are removable only while still unconfigured.
        \Illuminate\Support\Facades\DB::table('spaces')
            ->whereIn('name', ['Sala Ninho', 'Sala Florecer', 'Sala Aurora'])
            ->whereNull('capacity')
            ->whereNull('responsible_id')
            ->delete();

        Schema::table('spaces', function (Blueprint $table) {
            $table->string('category')->nullable(false)->change();
            $table->unsignedInteger('capacity')->nullable(false)->change();
            $table->string('location')->nullable(false)->change();
            $table->foreignId('responsible_id')->nullable(false)->change();
            $table->time('opens_at')->nullable(false)->default('08:00')->change();
            $table->time('closes_at')->nullable(false)->default('22:00')->change();
            $table->json('available_days')->nullable(false)->change();
            $table->unsignedSmallInteger('min_advance_days')->nullable(false)->default(0)->change();
            $table->unsignedSmallInteger('max_duration_hours')->nullable(false)->default(4)->change();
            $table->boolean('requires_approval')->nullable(false)->default(false)->change();
        });
    }
};
