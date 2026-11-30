<?php

namespace App\Services;

use App\Models\Trees;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class TreeSyncService
{
    public function __construct(
        private TreeHealthService $health,
        private TreeStateService $state,
        private TreeCareService $care
    ) {}

    public function sync(
        Trees $tree,
        ?CarbonInterface $at = null
    ): Trees {
        $at ??= now();

        return DB::transaction(function () use ($tree, $at): Trees {
            $tree = Trees::whereKey($tree->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $tree->load('seedType');

            while (
                $tree->status === 'ACTIVE' &&
                $tree->next_water_at &&
                $tree->water_until &&
                $tree->next_water_at->lte($at) &&
                $tree->next_water_at->lt($tree->water_until)
            ) {
                $time = $tree->next_water_at->copy();

                if (
                    $tree->next_care_at &&
                    $time->lt($tree->next_care_at)
                ) {
                    $tree->next_water_at = $tree->next_care_at->copy();

                    continue;
                }

                $this->health->applyDecay($tree, $time);
                $this->state->updateState($tree);

                if ($tree->status !== 'ACTIVE') {
                    break;
                }

                if (! $this->care->apply($tree, $time)) {
                    $tree->next_water_at = null;

                    break;
                }
            }

            $this->health->applyDecay($tree, $at);
            $this->state->updateState($tree);

            if (
                $tree->status !== 'ACTIVE' ||
                ! $tree->water_until ||
                $tree->water_until->lte($at)
            ) {
                $tree->next_water_at = null;
            }

            $tree->save();

            return $tree;
        }, 5);
    }
}
