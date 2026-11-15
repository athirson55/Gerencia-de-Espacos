<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Base para a task de Disponibilidade e para as próximas (reservas).
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();   // solicitante
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('activity');
            $table->text('notes')->nullable();
            $table->string('status')->default('pendente');                     // enum BookingStatus
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            // Consulta de disponibilidade e checagem de conflito usam estes campos
            $table->index(['space_id', 'date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
