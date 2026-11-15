<?php

namespace Database\Seeders;

use App\Models\Amenity;
use Illuminate\Database\Seeder;

class AmenitySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Projetor', 'Ar-condicionado', 'Wi-Fi', 'Som ambiente', 'Vestiário',
                  'Iluminação', 'TV', 'Quadro branco', 'Computadores'] as $name) {
            Amenity::firstOrCreate(['name' => $name]);
        }
    }
}
