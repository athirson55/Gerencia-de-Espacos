<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // "Minhas reservas" e o histórico: filtra por usuário e ordena por data
            $table->index(['user_id', 'date'], 'bookings_user_date_index');
            // Painel "reservas recentes": ordena pela data de criação
            $table->index('created_at', 'bookings_created_at_index');
            // Lembretes (roda todo minuto) e relatórios por período e status
            $table->index(['date', 'status'], 'bookings_date_status_index');
        });

        Schema::table('spaces', function (Blueprint $table) {
            // O Postgres não cria índice sozinho em chave estrangeira.
            // Usado no dashboard, nos relatórios e na permissão de cancelar.
            $table->index('responsible_id', 'spaces_responsible_index');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_user_date_index');
            $table->dropIndex('bookings_created_at_index');
            $table->dropIndex('bookings_date_status_index');
        });

        Schema::table('spaces', function (Blueprint $table) {
            $table->dropIndex('spaces_responsible_index');
        });
    }
};