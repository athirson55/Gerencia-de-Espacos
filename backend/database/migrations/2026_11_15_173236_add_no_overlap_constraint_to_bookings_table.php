<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // PostgreSQL supports this exclusion constraint; SQLite skips it and has no equivalent guarantee.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        // Duas reservas "vivas" do mesmo espaço não podem ter horários que se sobrepõem.
        // O intervalo é [início, fim): 10h–12h e 12h–14h NÃO conflitam.
        DB::statement("
            ALTER TABLE bookings
            ADD CONSTRAINT bookings_no_overlap
            EXCLUDE USING gist (
                space_id WITH =,
                tsrange(\"date\" + start_time, \"date\" + end_time) WITH &&
            )
            WHERE (status IN ('pendente', 'confirmada', 'em_andamento'))
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE bookings DROP CONSTRAINT IF EXISTS bookings_no_overlap');
    }
};
