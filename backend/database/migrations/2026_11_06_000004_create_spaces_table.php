<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spaces', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category');                       // enum SpaceCategory
            $table->unsignedInteger('capacity');
            $table->string('location');
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();

            $table->foreignId('responsible_id')->constrained('users')->restrictOnDelete();

            // Regras de funcionamento (usadas na validação das reservas)
            $table->time('opens_at')->default('08:00');
            $table->time('closes_at')->default('22:00');
            $table->json('available_days');                   // ISO: 1=Seg ... 7=Dom
            $table->unsignedSmallInteger('min_advance_days')->default(0);
            $table->unsignedSmallInteger('max_duration_hours')->default(4);

            $table->boolean('requires_approval')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['category', 'is_active']);
        });

        Schema::create('amenity_space', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained()->cascadeOnDelete();

            $table->unique(['space_id', 'amenity_id']);
        });

        // "Regras de Uso": uma linha por regra (aparece na tela Detalhes do Espaço)
        Schema::create('space_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('space_rules');
        Schema::dropIfExists('amenity_space');
        Schema::dropIfExists('spaces');
    }
};
