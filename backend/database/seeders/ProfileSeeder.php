<?php

namespace Database\Seeders;

use App\Models\Profile;
use Illuminate\Database\Seeder;

class ProfileSeeder extends Seeder
{
    public function run(): void
    {
        $profiles = [
            ['slug' => Profile::VOLUNTARIO, 'name' => 'Profissional', 'description' => 'Consulte espaços, solicite locações e acompanhe apenas suas próprias reservas.'],
            ['slug' => Profile::RESPONSAVEL, 'name' => 'Responsável pelo espaço', 'description' => 'Gerencie o espaço e as reservas dos seus ambientes.'],
            ['slug' => Profile::GESTOR, 'name' => 'Gestor', 'description' => 'Acesso total ao sistema, relatórios e configurações.'],
            ['slug' => Profile::FUNCIONARIO, 'name' => 'Funcionário autorizado', 'description' => 'Acesso limitado aos módulos e operações liberados pelo administrador.'],
        ];

        foreach ($profiles as $p) {
            Profile::updateOrCreate(['slug' => $p['slug']], $p);
        }
    }
}
