<?php

use App\Models\Trees;
use App\Services\TreeSyncService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('trees:sync', function (TreeSyncService $sync) {
    Trees::query()
        ->whereIn('status', ['ACTIVE', 'MATURE'])
        ->chunkById(100, function ($trees) use ($sync) {
            foreach ($trees as $tree) {
                $sync->sync($tree);
            }
        }, 'id_tree');

    $this->info('Trees updated.');
})->purpose('Update tree health and automatic watering');

Schedule::command('trees:sync')
    ->everyMinute()
    ->withoutOverlapping();
