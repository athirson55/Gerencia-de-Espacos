<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Dados mínimos para produção. Pode rodar quantas vezes quiser, não duplica nada.
 * Cria o primeiro gestor a partir das variáveis ADMIN_NAME, ADMIN_EMAIL e ADMIN_PASSWORD
 * (lidas com env() porque este seeder roda antes do config:cache).
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ProfileSeeder::class, AmenitySeeder::class, CresendoSpacesSeeder::class]);

        $email = mb_strtolower(trim((string) env('ADMIN_EMAIL')));
        $password = (string) env('ADMIN_PASSWORD');

        if ($email === '' || $password === '') {
            $this->command?->warn('ADMIN_EMAIL e ADMIN_PASSWORD não definidos: o primeiro gestor não foi criado.');

            return;
        }

        if (strlen($password) < 8) {
            $this->command?->warn('ADMIN_PASSWORD precisa ter pelo menos 8 caracteres: o primeiro gestor não foi criado.');

            return;
        }

        // Só cria: se o e-mail já existe, a senha dele NÃO é alterada
        $admin = User::firstOrCreate(['email' => $email], [
            'name' => (string) env('ADMIN_NAME', 'Gestor'),
            'password' => $password,
            'is_active' => true,
        ]);

        $admin->profiles()->syncWithoutDetaching(
            Profile::where('slug', Profile::GESTOR)->pluck('id')
        );

        if ($admin->wasRecentlyCreated) {
            $this->command?->info("Gestor {$email} criado.");
        }
    }
}
