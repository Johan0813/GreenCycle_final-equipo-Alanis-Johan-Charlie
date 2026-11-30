<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreeApiTest extends TestCase
{
    use RefreshDatabase;

    private function createSeedType(): SeedType
    {
        $item = Item::create([
            'name' => 'Semilla de prueba',
            'price' => 100,
            'item_type' => 'SEED',
        ]);

        return SeedType::create([
            'id_item' => $item->id_item,
            'name' => 'Árbol de prueba',
            'cares_per_level' => 5,
            'harvest_reward' => 50,
        ]);
    }

    public function test_guest_cannot_access_trees(): void
    {
        $this->getJson('/api/trees')
            ->assertUnauthorized();

        $this->getJson('/api/trees/1')
            ->assertUnauthorized();

        $this->postJson('/api/trees', [
            'id_seed_type' => 1,
        ])->assertUnauthorized();
    }

    public function test_user_only_sees_own_trees(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $seed = $this->createSeedType();

        $ownTree = Trees::create([
            'id_user' => $user->id_user,
            'id_seed_type' => $seed->id_seed_type,
        ]);

        Trees::create([
            'id_user' => $otherUser->id_user,
            'id_seed_type' => $seed->id_seed_type,
        ]);

        $this->actingAs($user)
            ->getJson('/api/trees')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_tree', $ownTree->id_tree);
    }

    public function test_user_can_view_own_tree(): void
    {
        $user = User::factory()->create();
        $seed = $this->createSeedType();

        $tree = Trees::create([
            'id_user' => $user->id_user,
            'id_seed_type' => $seed->id_seed_type,
        ]);

        $this->actingAs($user)
            ->getJson("/api/trees/{$tree->id_tree}")
            ->assertOk()
            ->assertJsonPath('data.id_tree', $tree->id_tree);
    }

    public function test_user_cannot_view_another_users_tree(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $seed = $this->createSeedType();

        $tree = Trees::create([
            'id_user' => $owner->id_user,
            'id_seed_type' => $seed->id_seed_type,
        ]);

        $this->actingAs($otherUser)
            ->getJson("/api/trees/{$tree->id_tree}")
            ->assertNotFound();
    }

    public function test_user_can_plant_tree(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $seed = $this->createSeedType();

        $this->actingAs($user)
            ->postJson('/api/trees', [
                'id_seed_type' => $seed->id_seed_type,
                'id_user' => $otherUser->id_user,
            ])
            ->assertCreated()
            ->assertJsonPath('data.id_user', $user->id_user)
            ->assertJsonPath('data.level', 0)
            ->assertJsonPath('data.health', 100)
            ->assertJsonPath('data.progress', 0)
            ->assertJsonPath('data.status', 'ACTIVE');

        $this->assertDatabaseHas('trees', [
            'id_user' => $user->id_user,
            'id_seed_type' => $seed->id_seed_type,
            'level' => 0,
            'health' => 100,
            'progress' => 0,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_planting_requires_valid_seed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/trees', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_seed_type']);

        $this->postJson('/api/trees', [
            'id_seed_type' => 999999,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_seed_type']);

        $this->assertDatabaseCount('trees', 0);
    }
}
