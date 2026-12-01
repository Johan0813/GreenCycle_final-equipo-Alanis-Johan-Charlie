<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\SeedType;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        DB::transaction(function (): void {
            $user = User::factory()->create([
                'name' => 'Jorge Miranda',
                'email' => 'miranda@proyecto.com',
                'coins' => 100,
            ]);

            $basicSeedItem = Item::create([
                'name' => 'Semilla básica',
                'description' => 'Semilla para plantar un árbol básico.',
                'price' => 0,
                'item_type' => 'SEED',
            ]);

            $basicSeed = SeedType::create([
                'id_item' => $basicSeedItem->id_item,
                'name' => 'Árbol básico',
                'cares_per_level' => 5,
                'harvest_reward' => 50,
            ]);

            $specialSeedItem = Item::create([
                'name' => 'Semilla especial',
                'description' => 'Se compra en la tienda y se consume al plantarla.',
                'price' => 25,
                'item_type' => 'SEED',
            ]);

            SeedType::create([
                'id_item' => $specialSeedItem->id_item,
                'name' => 'Árbol especial',
                'cares_per_level' => 3,
                'harvest_reward' => 75,
            ]);

            $products = [
                [
                    'name' => 'Fertilizante',
                    'description' => 'Recupera salud de un árbol activo.',
                    'price' => 20,
                    'item_type' => 'FERTILIZER',
                ],
                [
                    'name' => 'Acelerador',
                    'description' => 'Reduce temporalmente el tiempo entre cuidados.',
                    'price' => 30,
                    'item_type' => 'BOOSTER',
                ],
                [
                    'name' => 'Riego automático',
                    'description' => 'Aplica cuidados automáticos durante un tiempo limitado.',
                    'price' => 40,
                    'item_type' => 'AUTO_WATER',
                ],
            ];

            foreach ($products as $product) {
                Item::create($product);
            }

            $user->trees()->create([
                'id_seed_type' => $basicSeed->id_seed_type,
                'health' => 60,
                'status' => 'ACTIVE',
            ]);

            $user->trees()->create([
                'id_seed_type' => $basicSeed->id_seed_type,
                'level' => config('game.max_level'),
                'status' => 'MATURE',
            ]);
        });
    }
}
