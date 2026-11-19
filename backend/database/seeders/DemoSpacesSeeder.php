<?php

namespace Database\Seeders;

use App\Enums\SpaceCategory;
use App\Models\Amenity;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSpacesSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::where('email', 'responsavel@sesfa.test')->firstOrFail();

        $spaces = [
            ['name' => 'Sala 102', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 20,
                'location' => 'Bloco A · 1º andar', 'days' => [1, 2, 3, 4, 5], 'approval' => false,
                'description' => 'Espaço acolhedor para reuniões de equipe e atividades em pequenos grupos.',
                'amenities' => ['TV', 'Ar-condicionado', 'Wi-Fi']],
            ['name' => 'Quadra poliesportiva', 'category' => SpaceCategory::Quadra, 'capacity' => 60,
                'location' => 'Área externa', 'days' => [1, 2, 3, 4, 5, 6, 7], 'approval' => true,
                'description' => 'Esporte e convivência em um espaço dedicado às atividades coletivas.',
                'amenities' => ['Iluminação', 'Vestiário']],
            ['name' => 'Laboratório de informática', 'category' => SpaceCategory::Laboratorio, 'capacity' => 25,
                'location' => 'Bloco C · 1º andar', 'days' => [1, 2, 3, 4, 5], 'approval' => true,
                'description' => 'Tecnologia a serviço da aprendizagem, com estações de trabalho para atividades práticas.',
                'amenities' => ['Computadores', 'Projetor', 'Ar-condicionado']],
        ];

        foreach ($spaces as $data) {
            $space = Space::firstOrCreate(['name' => $data['name']], [
                'category' => $data['category'],
                'capacity' => $data['capacity'],
                'location' => $data['location'],
                'description' => $data['description'],
                'responsible_id' => $owner->id,
                'opens_at' => '08:00',
                'closes_at' => '22:00',
                'available_days' => $data['days'],
                'min_advance_days' => 1,
                'max_duration_hours' => 4,
                'requires_approval' => $data['approval'],
            ]);

            $space->amenities()->syncWithoutDetaching(
                Amenity::whereIn('name', $data['amenities'])->pluck('id')
            );
        }
    }
}