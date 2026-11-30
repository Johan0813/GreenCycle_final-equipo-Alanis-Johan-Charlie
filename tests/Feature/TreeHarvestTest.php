<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreeHarvestTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    private function createTree(User $user, string $status = 'MATURE'): Trees
    {
        $item = Item::create([
            'name' => 'Test Seed',
            'price' => 100,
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
            'level' => $status === 'ACTIVE' ? 0 : 10,
            'status' => $status,
        ]);
    }

    public function test_guest(): void
    {
        $this->postJson('/api/trees/1/harvest')
            ->assertUnauthorized();
    }

    public function test_harvest(): void
    {
        $user = User::factory()->create(['coins' => 10]);
        $tree = $this->createTree($user);

        $this->actingAs($user)
            ->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertOk()
            ->assertJsonPath('reward', 50)
            ->assertJsonPath('coins', 60)
            ->assertJsonPath('tree.status', 'HARVESTED');

        $this->assertEquals(60, $user->fresh()->coins);
        $this->assertEquals('HARVESTED', $tree->fresh()->status);
        $this->assertNotNull($tree->fresh()->harvested_at);
    }

    public function test_double_harvest(): void
    {
        $user = User::factory()->create(['coins' => 0]);
        $tree = $this->createTree($user);

        $this->actingAs($user)
            ->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertOk();

        $this->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertStatus(409);

        $this->assertEquals(50, $user->fresh()->coins);
    }

    public function test_not_mature(): void
    {
        $user = User::factory()->create(['coins' => 0]);
        $tree = $this->createTree($user, 'ACTIVE');

        $this->actingAs($user)
            ->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertStatus(409);

        $this->assertEquals(0, $user->fresh()->coins);
        $this->assertEquals('ACTIVE', $tree->fresh()->status);
    }

    public function test_other_user(): void
    {
        $owner = User::factory()->create(['coins' => 0]);
        $otherUser = User::factory()->create(['coins' => 0]);
        $tree = $this->createTree($owner);

        $this->actingAs($otherUser)
            ->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertForbidden();

        $this->assertEquals(0, $otherUser->fresh()->coins);
        $this->assertEquals(0, $owner->fresh()->coins);
        $this->assertEquals('MATURE', $tree->fresh()->status);
    }

    public function test_already_harvested(): void
    {
        $user = User::factory()->create(['coins' => 0]);
        $tree = $this->createTree($user, 'HARVESTED');

        $tree->update(['harvested_at' => now()]);

        $this->actingAs($user)
            ->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertStatus(409);

        $this->assertEquals(0, $user->fresh()->coins);
    }

    public function test_harvest_date(): void
    {
        $user = User::factory()->create(['coins' => 0]);
        $tree = $this->createTree($user);

        $tree->update(['harvested_at' => now()]);

        $this->actingAs($user)
            ->postJson("/api/trees/{$tree->id_tree}/harvest")
            ->assertStatus(409);

        $this->assertEquals(0, $user->fresh()->coins);
    }

    public function test_not_found(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/trees/999999/harvest')
            ->assertNotFound();
    }
}
