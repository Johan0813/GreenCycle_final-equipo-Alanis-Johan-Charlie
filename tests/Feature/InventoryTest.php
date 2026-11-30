<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    /**
     * A basic feature test example.
     */

    /*public function test_example(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }*/
    use RefreshDatabase;

    private function createItem(string $name = 'Fertilizer'): Item
    {
        return Item::create([
            'name' => $name,
            'description' => 'Tree care item',
            'price' => 20,
            'item_type' => 'FERTILIZER',
        ]);
    }

    public function test_guest(): void
    {
        $this->getJson('/api/inventory')
            ->assertUnauthorized();
    }

    public function test_empty(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_items(): void
    {
        $user = User::factory()->create();
        $first = $this->createItem('Fertilizer');
        $second = $this->createItem('Water');

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $first->id_item,
            'quantity' => 3,
        ]);

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $second->id_item,
            'quantity' => 2,
        ]);

        $this->actingAs($user)
            ->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.quantity', 3)
            ->assertJsonPath('data.0.item.name', 'Fertilizer')
            ->assertJsonPath('data.1.quantity', 2)
            ->assertJsonPath('data.1.item.name', 'Water');
    }

    public function test_other_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->createItem();

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 2,
        ]);

        Inventory::create([
            'id_user' => $other->id_user,
            'id_item' => $item->id_item,
            'quantity' => 9,
        ]);

        $this->actingAs($user)
            ->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quantity', 2)
            ->assertJsonPath('data.0.id_user', $user->id_user);
    }

    public function test_zero(): void
    {
        $user = User::factory()->create();
        $first = $this->createItem('Fertilizer');
        $second = $this->createItem('Water');

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $first->id_item,
            'quantity' => 0,
        ]);

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $second->id_item,
            'quantity' => 4,
        ]);

        $this->actingAs($user)
            ->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.item.name', 'Water')
            ->assertJsonPath('data.0.quantity', 4);
    }

    public function test_after_buy(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->createItem();

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
                'quantity' => 2,
            ])
            ->assertCreated();

        $this->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.item.name', 'Fertilizer')
            ->assertJsonPath('data.0.quantity', 2);

        $this->assertEquals(60, $user->fresh()->coins);
    }

    public function test_duplicate(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 2,
        ]);

        $this->expectException(QueryException::class);

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 3,
        ]);
    }
}
