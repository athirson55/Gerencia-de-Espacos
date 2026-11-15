<?php

namespace Database\Seeders;

use App\Models\Profile;
use Illuminate\Database\Seeder;

class ProfileSeeder extends Seeder
{
    public function run(): void
    {
        $profiles = [
            ['slug' => Profile::VOLUNTARIO, 'name' => 'Voluntário', 'description' => 'Consulte espaços e solicite reservas.'],
            ['slug' => Profile::RESPONSAVEL, 'name' => 'Responsável pelo espaço', 'description' => 'Gerencie o espaço e as reservas dos seus ambientes.'],
            ['slug' => Profile::GESTOR, 'name' => 'Gestor', 'description' => 'Acesso total ao sistema, relatórios e configurações.'],
        ];

        foreach ($profiles as $p) {
            Profile::updateOrCreate(['slug' => $p['slug']], $p);
        }
    }
}
