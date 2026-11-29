<?php

namespace Database\Seeders;

use App\Models\Space;
use Illuminate\Database\Seeder;

class CresendoSpacesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Sala Ninho', 'Sala Florecer', 'Sala Aurora'] as $name) {
            Space::firstOrCreate(
                ['name' => $name],
                [
                    'category' => null,
                    'capacity' => null,
                    'location' => null,
                    'description' => null,
                    'responsible_id' => null,
                    'opens_at' => null,
                    'closes_at' => null,
                    'available_days' => null,
                    'min_advance_days' => null,
                    'max_duration_hours' => null,
                    'requires_approval' => null,
                    'is_active' => false,
                ],
            );
        }
    }
}
