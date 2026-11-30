<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use App\Services\TreeSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreeEffectTest extends TestCase
{
    use RefreshDatabase;

    private function makeTree(User $user): Trees
    {
        $item = Item::create([
            'name' => 'Basic seed',
            'price' => 0,
            'item_type' => 'SEED',
        ]);

        $seed = SeedType::create([
            'id_item' => $item->id_item,
            'name' => 'Basic',
            'cares_per_level' => 5,
            'harvest_reward' => 10,
        ]);

        return Trees::create([
            'id_user' => $user->id_user,
            'id_seed_type' => $seed->id_seed_type,
        ]);
    }

    private function makeItem(User $user, string $type): Item
    {
        $item = Item::create([
            'name' => $type,
            'price' => $type === 'BOOSTER' ? 5 : 8,
            'item_type' => $type,
        ]);

        Inventory::create([
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 2,
        ]);

        return $item;
    }

    public function test_boost_cooldown_and_expiry(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->create();
        $tree = $this->makeTree($user);
        $item = $this->makeItem($user, 'BOOSTER');

        $this->actingAs($user);

        $this->postJson("/api/trees/{$tree->id_tree}/care")
            ->assertOk();

        $next = $tree->fresh()->next_care_at->copy();

        $this->postJson("/api/inventory/{$item->id_item}/use", [
            'id_tree' => $tree->id_tree,
        ])->assertOk();

        $tree->refresh();

        $this->assertTrue($next->equalTo($tree->next_care_at));
        $this->assertTrue(
            now()->addHours(2)->equalTo($tree->boost_until)
        );

        $this->postJson("/api/inventory/{$item->id_item}/use", [
            'id_tree' => $tree->id_tree,
        ])->assertStatus(409);

        $this->assertDatabaseHas('inventory', [
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 1,
        ]);

        $this->travelTo($next);

        $this->postJson("/api/trees/{$tree->id_tree}/care")
            ->assertOk();

        $tree->refresh();

        $this->assertEquals(
            1800,
            $tree->next_care_at->getTimestamp()
                - $tree->last_cared_at->getTimestamp()
        );

        $this->travelTo($tree->boost_until->copy());

        $this->postJson("/api/trees/{$tree->id_tree}/care")
            ->assertOk();

        $tree->refresh();

        $this->assertEquals(
            3600,
            $tree->next_care_at->getTimestamp()
                - $tree->last_cared_at->getTimestamp()
        );

        $this->travelBack();
    }

    public function test_water_expiry_and_repeat(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->create();
        $tree = $this->makeTree($user);
        $item = $this->makeItem($user, 'AUTO_WATER');
        $url = "/api/inventory/{$item->id_item}/use";
        $data = ['id_tree' => $tree->id_tree];
        $headers = ['Idempotency-Key' => 'water-1'];

        $this->actingAs($user);

        $this->postJson($url, $data, $headers)->assertOk();

        $this->postJson($url, $data, $headers)
            ->assertOk()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->postJson($url, $data)->assertStatus(409);

        $this->assertEquals(1, $tree->fresh()->progress);

        $this->postJson("/api/trees/{$tree->id_tree}/care")
            ->assertStatus(409);

        $this->travelTo($tree->fresh()->water_until->copy());

        $tree = app(TreeSyncService::class)->sync($tree);

        $this->assertEquals(1, $tree->level);
        $this->assertEquals(1, $tree->progress);
        $this->assertNull($tree->next_water_at);

        $tree = app(TreeSyncService::class)->sync($tree);

        $this->assertEquals(1, $tree->level);
        $this->assertEquals(1, $tree->progress);

        $this->assertDatabaseHas('inventory', [
            'id_user' => $user->id_user,
            'id_item' => $item->id_item,
            'quantity' => 1,
        ]);

        $this->travelBack();
    }

    public function test_boost_and_water_together(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->create();
        $tree = $this->makeTree($user);
        $boost = $this->makeItem($user, 'BOOSTER');
        $water = $this->makeItem($user, 'AUTO_WATER');

        $this->actingAs($user);

        foreach ([$boost, $water] as $item) {
            $this->postJson("/api/inventory/{$item->id_item}/use", [
                'id_tree' => $tree->id_tree,
            ])->assertOk();
        }

        $this->travelTo($tree->fresh()->water_until->copy());

        $tree = app(TreeSyncService::class)->sync($tree);

        $this->assertEquals(1, $tree->level);
        $this->assertEquals(3, $tree->progress);
        $this->assertNull($tree->next_water_at);

        $this->travelBack();
    }

    public function test_sync_command(): void
        {
            $this->travelTo(now()->startOfSecond());

            $user = User::factory()->create();
            $tree = $this->makeTree($user);

            $this->travelTo(now()->addDay());

            $this->artisan('trees:sync')->assertExitCode(0);

            $this->assertEquals(80, $tree->fresh()->health);

            $this->artisan('trees:sync')->assertExitCode(0);

            $this->assertEquals(80, $tree->fresh()->health);

            $this->travelTo(now()->addDays(4));

            $this->artisan('trees:sync')->assertExitCode(0);

            $this->assertEquals(0, $tree->fresh()->health);
            $this->assertSame('DEAD', $tree->fresh()->status);

            $this->travelBack();
}
}
