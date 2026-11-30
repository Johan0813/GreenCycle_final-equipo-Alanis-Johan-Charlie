<?php

namespace App\Http\Controllers;

use App\Services\TreeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function index(
        Request $request,
        TreeSyncService $sync
    ): JsonResponse {
        $stock = $request->user()
            ->inventory()
            ->with('item')
            ->where('quantity', '>', 0)
            ->orderBy('id_inventory')
            ->get();

        $trees = $request->user()
            ->trees()
            ->where('status', 'ACTIVE')
            ->where(function ($query) {
                $query->whereNotNull('boost_until')
                    ->orWhereNotNull('water_until');
            })
            ->get();

        $effects = [];
        $at = now();

        foreach ($trees as $tree) {
            $tree = $sync->sync($tree, $at);

            if ($tree->status !== 'ACTIVE') {
                continue;
            }

            if ($tree->boost_until && $at->lt($tree->boost_until)) {
                $effects[] = [
                    'id_tree' => $tree->id_tree,
                    'type' => 'BOOSTER',
                    'expires_at' => $tree->boost_until->toISOString(),
                ];
            }

            if ($tree->water_until && $at->lt($tree->water_until)) {
                $effects[] = [
                    'id_tree' => $tree->id_tree,
                    'type' => 'AUTO_WATER',
                    'expires_at' => $tree->water_until->toISOString(),
                    'next_water_at' => $tree->next_water_at?->toISOString(),
                ];
            }
        }

        return response()->json([
            'data' => $stock,
            'effects' => $effects,
        ], 200);
    }
}
