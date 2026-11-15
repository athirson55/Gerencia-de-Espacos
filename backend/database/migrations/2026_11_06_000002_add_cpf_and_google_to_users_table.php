<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('cpf', 11)->nullable()->unique()->after('email'); // só dígitos
            $table->string('phone', 20)->nullable()->after('cpf');
            $table->string('google_id')->nullable()->unique()->after('phone');
            $table->boolean('is_active')->default(true)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['cpf']);
            $table->dropUnique(['google_id']);
            $table->dropColumn(['cpf', 'phone', 'google_id', 'is_active']);
        });
    }
};
