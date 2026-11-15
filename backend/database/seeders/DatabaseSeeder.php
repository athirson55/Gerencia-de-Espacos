<?php

namespace Database\Seeders;

use App\Enums\SpaceCategory;
use App\Models\Amenity;
use App\Models\Profile;
use App\Models\Space;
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

        // Espaços de exemplo
        $sala = Space::firstOrCreate(['name' => 'Sala 101'], [
            'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A, 1º andar',
            'description' => 'Sala equipada com projetor e ar-condicionado.',
            'responsible_id' => $responsavel->id,
            'available_days' => [1, 2, 3, 4, 5],
            'min_advance_days' => 1, 'max_duration_hours' => 4,
            'requires_approval' => false,
        ]);
        $sala->amenities()->syncWithoutDetaching(
            Amenity::whereIn('name', ['Projetor', 'Ar-condicionado', 'Wi-Fi'])->pluck('id')
        );
        if ($sala->rules()->count() === 0) {
            $sala->rules()->createMany([
                ['description' => 'Manter o ambiente limpo', 'position' => 1],
                ['description' => 'Respeitar o horário de reserva', 'position' => 2],
                ['description' => 'Não é permitido o consumo de alimentos no ambiente', 'position' => 3],
            ]);
        }

        $aud = Space::firstOrCreate(['name' => 'Auditório'], [
            'category' => SpaceCategory::Auditorio, 'capacity' => 200,
            'location' => 'Bloco B, térreo',
            'responsible_id' => $responsavel->id,
            'available_days' => [1, 2, 3, 4, 5, 6],
            'min_advance_days' => 3, 'max_duration_hours' => 6,
            'requires_approval' => true,
        ]);
        $aud->amenities()->syncWithoutDetaching(
            Amenity::whereIn('name', ['Projetor', 'Som ambiente', 'Ar-condicionado'])->pluck('id')
        );
    }
}
