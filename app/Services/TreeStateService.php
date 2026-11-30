<?php

namespace App\Services;

use App\Models\Trees;

class TreeStateService
{
    public function updateState(Trees $tree): void
    {
        if (! in_array($tree->status, ['ACTIVE', 'MATURE'], true)) {
            return;
        }

        if ($tree->health <= 0) {
            $tree->health = 0;
            $tree->status = 'DEAD';
            $tree->save();
        }
    }
}
