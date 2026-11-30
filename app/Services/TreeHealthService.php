<?php

namespace App\Services;

use App\Models\Trees;
use Carbon\CarbonInterface;

class TreeHealthService
{
    public function applyDecay(
        Trees $tree,
        ?CarbonInterface $at = null
    ): int {
        if (! in_array($tree->status, ['ACTIVE', 'MATURE'], true)) {
            return 0;
        }

        $at ??= now();

        $start = $tree->last_cared_at ?? $tree->created_at;

        if ($start === null) {
            return 0;
        }

        if (
            $tree->last_decay_at !== null &&
            $tree->last_decay_at->gt($start)
        ) {
            $start = $tree->last_decay_at;
        }

        $seconds = $start->diffInSeconds($at, false);
        $periods = (int) floor($seconds / 86400);

        if ($periods < 1) {
            return 0;
        }

        $before = $tree->health;

        $tree->health = max(
            0,
            $tree->health - ($periods * 20)
        );

        $tree->last_decay_at = $start->copy()
            ->addHours($periods * 24);

        $tree->save();

        return $before - $tree->health;
    }
}
