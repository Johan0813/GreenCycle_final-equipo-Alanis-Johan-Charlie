<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    private function createItem(string $name = 'Fertilizer'): Item
    {
        return Item::create([
            'name' => $name,
            'description' => 'Tree care item',
            'price' => 50,
            'item_type' => 'FERTILIZER',
        ]);
    }

    public function test_guest(): void
    {
        $this->getJson('/api/shop/items')
            ->assertUnauthorized();

        $this->getJson('/api/shop/items/1')
            ->assertUnauthorized();
    }

    public function test_items(): void
    {
        $user = User::factory()->create();

        $this->createItem('Fertilizer');
        $this->createItem('Water');

        $this->actingAs($user)
            ->getJson('/api/shop/items')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Fertilizer')
            ->assertJsonPath('data.1.name', 'Water');
    }

    public function test_item_details(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();

        $this->actingAs($user)
            ->getJson("/api/shop/items/{$item->id_item}")
            ->assertOk()
            ->assertJsonPath('data.id_item', $item->id_item)
            ->assertJsonPath('data.name', 'Fertilizer')
            ->assertJsonPath('data.price', 50);
    }

    public function test_empty_shop(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/shop/items')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_not_found(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/shop/items/999999')
            ->assertNotFound();
    }
}
