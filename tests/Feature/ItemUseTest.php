<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemUseTest extends TestCase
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

    private function createItem(string $type = 'FERTILIZER'): Item
    {
        return Item::create([
            'name' => 'Fertilizer',
            'description' => 'Tree care item',
            'price' => 20,
            'item_type' => $type,
        ]);
    }

    private function createTree(
        User $user,
        int $health = 60,
        string $status = 'ACTIVE'
    ): Trees {
        $item = Item::create([
            'name' => 'Test Seed',
            'price' => 10,
            'item_type' => 'SEED',
        ]);

        $seed = SeedType::create([
            'id_item' => $item->id_item,
            'name' => 'Test Tree',
            'cares_per_level' => 5,
            'harvest_reward' => 50,
        ]);

        return Trees::create([
            'id_user' => $user->id_user,
            'id_seed_type' => $seed->id_seed_type,
            'health' => $health,
            'status' => $status,
        ]);
    }

    private function addItem(
        User $user,
        Item $item,
        int $quantity = 2
    ): Inventory {
        return Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => $quantity,
        ]);
    }

    public function test_guest(): void
    {
        $this->postJson('/api/inventory/1/use', [
            'id_tree' => 1,
        ])->assertUnauthorized();
    }

    public function test_use(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user);
        $inventory = $this->addItem($user, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertOk()
            ->assertJsonPath('tree.health', 80)
            ->assertJsonPath('tree.status', 'ACTIVE')
            ->assertJsonPath('inventory_quantity', 1);

        $this->assertEquals(80, $tree->fresh()->health);
        $this->assertEquals(1, $inventory->fresh()->quantity);
        $this->assertEquals(0, $tree->fresh()->progress);
    }

    public function test_limit(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user, 90);
        $inventory = $this->addItem($user, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertOk()
            ->assertJsonPath('tree.health', 100)
            ->assertJsonPath('inventory_quantity', 1);

        $this->assertEquals(100, $tree->fresh()->health);
        $this->assertEquals(1, $inventory->fresh()->quantity);
    }

    public function test_no_item(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertStatus(409);

        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertDatabaseCount('inventory', 0);
    }

    public function test_zero(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user);
        $inventory = $this->addItem($user, $item, 0);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertStatus(409);

        $this->assertEquals(0, $inventory->fresh()->quantity);
        $this->assertEquals(60, $tree->fresh()->health);
    }

    public function test_other_tree(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($other);
        $inventory = $this->addItem($user, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertNotFound();

        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertEquals(2, $inventory->fresh()->quantity);
    }

    public function test_other_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user);
        $inventory = $this->addItem($other, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertStatus(409);

        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertEquals(2, $inventory->fresh()->quantity);
    }

    public function test_bad_type(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem('SEED');
        $tree = $this->createTree($user);
        $inventory = $this->addItem($user, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertStatus(409);

        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertEquals(2, $inventory->fresh()->quantity);
    }

    public function test_bad_tree(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $inventory = $this->addItem($user, $item);

        foreach (['DEAD', 'MATURE', 'HARVESTED'] as $status) {
            $health = $status === 'DEAD' ? 0 : 60;
            $tree = $this->createTree($user, $health, $status);

            $this->actingAs($user)
                ->postJson("/api/inventory/{$item->id_item}/use", [
                    'id_tree' => $tree->id_tree,
                ])
                ->assertStatus(409);

            $this->assertEquals($health, $tree->fresh()->health);
        }

        $this->assertEquals(2, $inventory->fresh()->quantity);
    }

    public function test_full(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user, 100);
        $inventory = $this->addItem($user, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertStatus(409);

        $this->assertEquals(100, $tree->fresh()->health);
        $this->assertEquals(2, $inventory->fresh()->quantity);
    }

    public function test_bad_id(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $inventory = $this->addItem($user, $item);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => 999999,
            ])
            ->assertNotFound();

        $this->assertEquals(2, $inventory->fresh()->quantity);
    }

    public function test_twice(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user);
        $inventory = $this->addItem($user, $item, 1);

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertOk()
            ->assertJsonPath('inventory_quantity', 0);

        $this->postJson("/api/inventory/{$item->id_item}/use", [
            'id_tree' => $tree->id_tree,
        ])
            ->assertStatus(409);

        $this->assertEquals(80, $tree->fresh()->health);
        $this->assertEquals(0, $inventory->fresh()->quantity);
    }

    public function test_decay(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem();
        $tree = $this->createTree($user, 60);
        $inventory = $this->addItem($user, $item);

        $tree->last_cared_at = now()->subDays(4);
        $tree->save();

        $this->actingAs($user)
            ->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])
            ->assertStatus(409);

        $this->assertEquals('DEAD', $tree->fresh()->status);
        $this->assertEquals(0, $tree->fresh()->health);
        $this->assertEquals(2, $inventory->fresh()->quantity);
    }
}
