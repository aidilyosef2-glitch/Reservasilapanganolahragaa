<?php

namespace Database\Seeders;

use App\Models\Sport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SportSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Futsal', 'Badminton', 'Basket', 'Voli', 'Tenis', 'Mini Soccer', 'Olahraga Lainnya'] as $name) {
            Sport::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                ['tenant_id' => null, 'name' => $name, 'is_active' => true],
            );
        }
    }
}
