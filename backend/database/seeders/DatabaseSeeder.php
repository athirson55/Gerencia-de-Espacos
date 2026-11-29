<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ProfileSeeder::class, AmenitySeeder::class]);

        // Usuários de teste (senha: "password")
        $gestor = User::firstOrCreate(['email' => 'gestor@sesfa.test'], [
            'name' => 'Cicero Wittor', 'cpf' => '11111111111', 'password' => 'password',
        ]);
        $responsavel = User::firstOrCreate(['email' => 'responsavel@sesfa.test'], [
            'name' => 'Maria Responsável', 'cpf' => '22222222222', 'password' => 'password',
        ]);
        $voluntario = User::firstOrCreate(['email' => 'voluntario@sesfa.test'], [
            'name' => 'João Voluntário', 'cpf' => '33333333333', 'password' => 'password',
        ]);

        $gestor->profiles()->syncWithoutDetaching(Profile::pluck('id'));      // exemplo de usuário multi-perfil
        $responsavel->profiles()->syncWithoutDetaching(
            Profile::whereIn('slug', [Profile::RESPONSAVEL, Profile::VOLUNTARIO])->pluck('id')
        );
        $voluntario->profiles()->syncWithoutDetaching(
            Profile::where('slug', Profile::VOLUNTARIO)->pluck('id')
        );

        $this->call(CresendoSpacesSeeder::class);
    }
}
