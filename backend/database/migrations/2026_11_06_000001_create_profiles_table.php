<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();      // voluntario | responsavel | gestor
            $table->string('name');                // Voluntário, Responsável pelo espaço, Gestor
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Um usuário pode ter mais de um perfil e escolhe qual usar na "Seleção de Perfil"
        Schema::create('profile_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_user');
        Schema::dropIfExists('profiles');
    }
};
