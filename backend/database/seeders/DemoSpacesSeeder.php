<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoSpacesSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CresendoSpacesSeeder::class);
    }
}
