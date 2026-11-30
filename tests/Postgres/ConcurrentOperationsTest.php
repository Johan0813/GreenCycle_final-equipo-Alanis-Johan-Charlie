<?php

namespace Tests\Postgres;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\SeedType;
use App\Models\Trees;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentOperationsTest extends TestCase
{
    private Connection $database;

    private string $schema;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $schema = 'greencycle_test_'.Str::random(20);
        $this->database = PostgresTestDatabase::connect($schema);
        $this->database->statement('CREATE SCHEMA "'.$schema.'"');
        $this->schema = $schema;
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $this->user = User::factory()->create(['coins' => 100]);
        $this->token = $this->user->createToken('postgres-test')->plainTextToken;
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->schema)) {
                $this->database->statement('DROP SCHEMA "'.$this->schema.'" CASCADE');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_harvests_reward_only_once(): void
    {
        $tree = $this->createTree($this->createSeed(), [
            'level' => config('game.max_level'),
            'status' => 'MATURE',
        ]);

        $responses = $this->sendConcurrently($tree, "/api/trees/{$tree->getKey()}/harvest", [], ['first', 'second']);

        $this->assertEqualsCanonicalizing([200, 409], array_column($responses, 'status'));
        $this->assertEquals(150, $this->user->fresh()->coins);
        $this->assertSame('HARVESTED', $tree->fresh()->status);
        $this->assertNotNull($tree->fresh()->harvested_at);
    }

    public function test_concurrent_care_requests_respect_the_cooldown(): void
    {
        $tree = $this->createTree($this->createSeed(), ['health' => 40]);

        $responses = $this->sendConcurrently($tree, "/api/trees/{$tree->getKey()}/care", [], ['first', 'second']);

        $this->assertEqualsCanonicalizing([200, 409], array_column($responses, 'status'));
        $tree->refresh();
        $this->assertSame(1, $tree->progress);
        $this->assertSame(60, $tree->health);
        $this->assertNotNull($tree->next_care_at);
    }

    public function test_concurrent_purchase_retries_charge_only_once(): void
    {
        $item = $this->createItem('FERTILIZER', 70);

        $responses = $this->sendConcurrently($this->user, '/api/shop/purchases', [
            'id_item' => $item->getKey(),
        ], ['purchase', 'purchase']);

        $this->assertReplayed($responses, 201);
        $this->assertSinglePurchase($item);
    }

    public function test_concurrent_purchases_cannot_overspend_the_balance(): void
    {
        $item = $this->createItem('FERTILIZER', 70);

        $responses = $this->sendConcurrently($this->user, '/api/shop/purchases', [
            'id_item' => $item->getKey(),
        ], ['first', 'second']);

        $this->assertEqualsCanonicalizing([201, 409], array_column($responses, 'status'));
        $this->assertSinglePurchase($item);
    }

    public function test_concurrent_item_use_retries_apply_the_effect_only_once(): void
    {
        $tree = $this->createTree($this->createSeed(), ['health' => 40]);
        $item = $this->createItem('FERTILIZER');
        $stock = $this->stock($item, 2);

        $responses = $this->sendConcurrently($stock, "/api/inventory/{$item->getKey()}/use", [
            'id_tree' => $tree->getKey(),
        ], ['use', 'use']);

        $this->assertReplayed($responses, 200);
        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertEquals(1, $stock->fresh()->quantity);
    }

    public function test_concurrent_item_uses_cannot_overspend_stock(): void
    {
        $tree = $this->createTree($this->createSeed(), ['health' => 40]);
        $item = $this->createItem('FERTILIZER');
        $stock = $this->stock($item, 1);

        $responses = $this->sendConcurrently($stock, "/api/inventory/{$item->getKey()}/use", [
            'id_tree' => $tree->getKey(),
        ], ['first', 'second']);

        $this->assertEqualsCanonicalizing([200, 409], array_column($responses, 'status'));
        $this->assertEquals(60, $tree->fresh()->health);
        $this->assertEquals(0, $stock->fresh()->quantity);
    }

    public function test_concurrent_planting_retries_consume_only_one_seed(): void
    {
        $seed = $this->createSeed(caresPerLevel: 3);
        $stock = $this->stock($seed->item, 2);

        $responses = $this->sendConcurrently($stock, '/api/trees', [
            'id_seed_type' => $seed->getKey(),
        ], ['plant', 'plant']);

        $this->assertReplayed($responses, 201);
        $this->assertDatabaseCount('trees', 1);
        $this->assertEquals(1, $stock->fresh()->quantity);
    }

    private function sendConcurrently(Model $record, string $uri, array $payload, array $keys): array
    {
        $workers = [];
        $this->database->beginTransaction();

        try {
            // Hold the row until PostgreSQL reports both requests are waiting for a lock.
            $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            foreach ($keys as $key) {
                $worker = new Process([PHP_BINARY, __DIR__.'/request.php'], base_path());
                $worker->setTimeout(25);
                $worker->setInput(json_encode([
                    'schema' => $this->schema,
                    'token' => $this->token,
                    'uri' => $uri,
                    'payload' => $payload,
                    'key' => $key,
                ], JSON_THROW_ON_ERROR));
                $worker->start();
                $workers[] = $worker;
            }

            $this->waitForLocks(...$workers);
            $this->database->commit();

            return array_map(function (Process $worker): array {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                [, $response] = explode("\n", $worker->getOutput(), 2);

                return json_decode($response, true, flags: JSON_THROW_ON_ERROR);
            }, $workers);
        } finally {
            if ($this->database->transactionLevel() > 0) {
                $this->database->rollBack();
            }

            foreach ($workers as $worker) {
                $worker->stop(0);
            }
        }
    }

    private function waitForLocks(Process $first, Process $second): void
    {
        $deadline = hrtime(true) + 10_000_000_000;

        do {
            foreach ([$first, $second] as $worker) {
                if (! $worker->isRunning()) {
                    $this->fail($worker->getErrorOutput().$worker->getOutput());
                }
            }

            $firstPid = (int) strstr($first->getOutput(), "\n", true);
            $secondPid = (int) strstr($second->getOutput(), "\n", true);

            if ($firstPid && $secondPid && (int) $this->database->scalar(
                'select count(distinct pid) from pg_locks where not granted and pid in (?, ?)',
                [$firstPid, $secondPid],
            ) === 2) {
                return;
            }

            usleep(20_000);
        } while (hrtime(true) < $deadline);

        $this->fail('Both API requests must be waiting for a PostgreSQL lock before the row is released.');
    }

    private function assertReplayed(array $responses, int $status): void
    {
        $this->assertSame([$status, $status], array_column($responses, 'status'));
        $this->assertEqualsCanonicalizing(['false', 'true'], array_column($responses, 'replayed'));
        $this->assertSame($responses[0]['body'], $responses[1]['body']);
    }

    private function assertSinglePurchase(Item $item): void
    {
        $this->assertEquals(30, $this->user->fresh()->coins);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseHas('inventory', [
            'id_user' => $this->user->getKey(),
            'id_item' => $item->getKey(),
            'quantity' => 1,
        ]);
    }

    private function createItem(string $type, int $price = 0): Item
    {
        return Item::create(['name' => $type, 'item_type' => $type, 'price' => $price]);
    }

    private function createSeed(int $caresPerLevel = 5): SeedType
    {
        return SeedType::create([
            'id_item' => $this->createItem('SEED')->getKey(),
            'name' => 'Test seed',
            'cares_per_level' => $caresPerLevel,
            'harvest_reward' => 50,
        ]);
    }

    private function createTree(SeedType $seed, array $attributes): Trees
    {
        return $this->user->trees()->create($attributes + ['id_seed_type' => $seed->getKey()]);
    }

    private function stock(Item $item, int $quantity): Inventory
    {
        return $this->user->inventory()->create(['id_item' => $item->getKey(), 'quantity' => $quantity]);
    }
}
