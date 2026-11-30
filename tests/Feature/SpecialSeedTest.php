<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpecialSeedTest extends TestCase
{
    use RefreshDatabase;

    private function makeSeed(): SeedType
    {
        $item = Item::create([
            'name' => 'Special seed',
            'price' => 15,
            'item_type' => 'SEED',
        ]);

        return SeedType::create([
            'id_item' => $item->id_item,
            'name' => 'Special',
            'cares_per_level' => 3,
            'harvest_reward' => 7,
        ]);
    }

    public function test_seed_requires_own_stock(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $seed = $this->makeSeed();

        $stock = Inventory::create([
            'id_user' => $other->id_user,
            'id_item' => $seed->id_item,
            'quantity' => 1,
        ]);

        $this->actingAs($user)
            ->postJson('/api/trees', [
                'id_seed_type' => $seed->id_seed_type,
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('trees', 0);
        $this->assertEquals(1, $stock->fresh()->quantity);
    }

    public function test_plant_retry_and_special_care(): void
    {
        $user = User::factory()->create();
        $seed = $this->makeSeed();

        $stock = Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $seed->id_item,
            'quantity' => 2,
        ]);

        $data = ['id_seed_type' => $seed->id_seed_type];
        $headers = ['Idempotency-Key' => 'plant-1'];

        $this->actingAs($user);

        $first = $this->postJson('/api/trees', $data, $headers)
            ->assertCreated();

        $retry = $this->postJson('/api/trees', $data, $headers)
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->json(), $retry->json());
        $this->assertDatabaseCount('trees', 1);
        $this->assertEquals(1, $stock->fresh()->quantity);

        $tree = Trees::findOrFail($first->json('data.id_tree'));

        for ($i = 0; $i < 3; $i++) {
            $this->postJson("/api/trees/{$tree->id_tree}/care")
                ->assertOk();

            $tree->refresh();

            if ($i < 2) {
                $this->travelTo(
                    $tree->next_care_at->copy()->addSecond()
                );
            }
        }

        $this->assertEquals(1, $tree->level);
        $this->assertEquals(0, $tree->progress);

        $this->travelBack();
    }
}
