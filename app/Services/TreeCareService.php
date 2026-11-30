<?php

namespace App\Services;

use App\Models\Trees;
use Carbon\CarbonInterface;

class TreeCareService
{
    public function apply(Trees $tree, CarbonInterface $at): bool
    {
        if ($tree->status !== 'ACTIVE' || $tree->health <= 0) {
            return false;
        }

        if ($tree->next_care_at && $at->lt($tree->next_care_at)) {
            return false;
        }

        $tree->loadMissing('seedType');

        $tree->progress += 1;

        if ($tree->progress >= (int) $tree->seedType->cares_per_level) {
            $tree->level += 1;
            $tree->progress = 0;
        }

        $limit = (int) config('game.max_level');

        if ($tree->level >= $limit) {
            $tree->level = $limit;
            $tree->status = 'MATURE';
        }

        $tree->health = min(
            100,
            $tree->health + (int) config('game.health_gain')
        );

        $minutes = (int) config('game.care_minutes');

        if ($tree->boost_until && $at->lt($tree->boost_until)) {
            $minutes = (int) config('game.boost_minutes');
        }

        $tree->last_cared_at = $at->copy();
        $tree->next_care_at = $at->copy()->addMinutes($minutes);

        if (
            $tree->status === 'ACTIVE' &&
            $tree->water_until &&
            $tree->next_care_at->lt($tree->water_until)
        ) {
            $tree->next_water_at = $tree->next_care_at->copy();
        } else {
            $tree->next_water_at = null;
        }

        $tree->save();

        return true;
    }
}
