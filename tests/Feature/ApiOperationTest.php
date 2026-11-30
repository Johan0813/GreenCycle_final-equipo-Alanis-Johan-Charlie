<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiOperationTest extends TestCase
{
    use RefreshDatabase;

    private function item(): Item
    {
        return Item::create([
            'name' => 'Fertilizer',
            'price' => 5,
            'item_type' => 'FERTILIZER',
        ]);
    }

    public function test_buy_retry(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->item();
        $data = ['id_item' => $item->id_item];
        $headers = ['Idempotency-Key' => 'buy-1'];

        $this->actingAs($user);

        $first = $this->postJson(
            '/api/shop/purchases',
            $data,
            $headers
        )->assertCreated();

        $retry = $this->postJson(
            '/api/shop/purchases',
            $data,
            $headers
        )
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->json(), $retry->json());
        $this->assertEquals(95, $user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('api_operations', 1);

        $this->assertDatabaseHas('inventory', [
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 1,
        ]);

        $this->postJson('/api/shop/purchases', $data, [
            'Idempotency-Key' => 'buy-2',
        ])->assertCreated();

        $this->assertEquals(90, $user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 2);
    }

    public function test_use_retry(): void
    {
        $user = User::factory()->create();
        $item = $this->item();

        $seedItem = Item::create([
            'name' => 'Basic seed',
            'price' => 0,
            'item_type' => 'SEED',
        ]);

        $seed = SeedType::create([
            'id_item' => $seedItem->id_item,
            'name' => 'Basic',
            'cares_per_level' => 5,
            'harvest_reward' => 10,
        ]);

        $tree = Trees::create([
            'id_user' => $user->id_user,
            'id_seed_type' => $seed->id_seed_type,
            'health' => 40,
        ]);

        $stock = Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 3,
        ]);

        $url = "/api/inventory/{$item->id_item}/use";
        $data = ['id_tree' => $tree->id_tree];
        $headers = ['Idempotency-Key' => 'use-1'];

        $this->actingAs($user);

        $first = $this->postJson($url, $data, $headers)
            ->assertOk();

        $retry = $this->postJson($url, $data, $headers)
            ->assertOk()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->json(), $retry->json());
        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertEquals(2, $stock->fresh()->quantity);
        $this->assertDatabaseCount('api_operations', 1);
    }

    public function test_key_conflict(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->item();
        $headers = ['Idempotency-Key' => 'buy-1'];

        $this->actingAs($user);

        $this->postJson('/api/shop/purchases', [
            'id_item' => $item->id_item,
            'quantity' => 1,
        ], $headers)->assertCreated();

        $this->postJson('/api/shop/purchases', [
            'id_item' => $item->id_item,
            'quantity' => 2,
        ], $headers)
            ->assertStatus(409)
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');

        $this->assertEquals(95, $user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('api_operations', 1);
    }

    public function test_key_required(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->item();

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
            ], [
                'Idempotency-Key' => '',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertEquals(100, $user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('api_operations', 0);
    }
}
