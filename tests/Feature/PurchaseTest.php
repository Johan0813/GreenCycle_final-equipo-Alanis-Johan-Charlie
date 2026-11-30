<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    private function createItem(int $price = 30): Item
    {
        return Item::create([
            'name' => 'Fertilizer',
            'description' => 'Tree care item',
            'price' => $price,
            'item_type' => 'FERTILIZER',
        ]);
    }

    public function test_guest(): void
    {
        $this->postJson('/api/shop/purchases', [
            'id_item' => 1,
        ])->assertUnauthorized();
    }

    public function test_buy(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->createItem();

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
                'quantity' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('coins', 40)
            ->assertJsonPath('inventory_quantity', 2);

        $this->assertEquals(40, $user->fresh()->coins);

        $this->assertDatabaseHas('purchases', [
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 2,
            'total_price' => 60,
        ]);

        $this->assertDatabaseHas('inventory', [
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 2,
        ]);
    }

    public function test_no_coins(): void
    {
        $user = User::factory()->create(['coins' => 10]);
        $item = $this->createItem();

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
            ])
            ->assertStatus(409);

        $this->assertEquals(10, $user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('inventory', 0);
    }

    public function test_inventory(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->createItem();

        Inventory::create(['id_user' => $user->id_user, 'id_item' => $item->id_item, 'quantity' => 2,
        ]);

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
                'quantity' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('coins', 10)
            ->assertJsonPath('inventory_quantity', 5);

        $this->assertDatabaseHas('inventory', ['id_user' => $user->id_user, 'id_item' => $item->id_item, 'quantity' => 5,
        ]);

        $this->assertDatabaseCount('inventory', 1);
    }

    public function test_other_user(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $other = User::factory()->create(['coins' => 100]);
        $item = $this->createItem();

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', ['id_item' => $item->id_item, 'id_user' => $other->id_user])
            ->assertCreated();

        $this->assertDatabaseHas('purchases', ['id_user' => $user->id_user, 'id_item' => $item->id_item]);

        $this->assertDatabaseMissing('purchases', [
            'id_user' => $other->id_user,
        ]);

        $this->assertEquals(100, $other->fresh()->coins);
    }

    public function test_bad_item(): void
    {
        $user = User::factory()->create(['coins' => 100]);

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => 999999,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_item']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_bad_quantity(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->createItem();

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
                'quantity' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $this->postJson('/api/shop/purchases', [
            'id_item' => $item->id_item,
            'quantity' => 101,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_bad_price(): void
    {
        $user = User::factory()->create(['coins' => 100]);
        $item = $this->createItem(-10);

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', [
                'id_item' => $item->id_item,
            ])
            ->assertStatus(409);

        $this->assertEquals(100, $user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_second_buy(): void
    {
        $user = User::factory()->create(['coins' => 50]);
        $item = $this->createItem(30);

        $this->actingAs($user)
            ->postJson('/api/shop/purchases', ['id_item' => $item->id_item])
            ->assertCreated();

        $this->postJson('/api/shop/purchases', ['id_item' => $item->id_item])
            ->assertStatus(409);

        $this->assertEquals(20, $user->fresh()->coins);

        $this->assertDatabaseHas('inventory', ['id_user' => $user->id_user, 'id_item' => $item->id_item, 'quantity' => 1]);

        $this->assertDatabaseCount('purchases', 1);
    }
}
