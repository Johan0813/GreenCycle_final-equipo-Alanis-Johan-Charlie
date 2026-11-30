<?php

namespace App\Http\Controllers;

use App\Models\Trees;
use App\Models\User;
use App\Services\TreeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TreeHarvestController extends Controller
{
    public function harvest(
        Request $request,
        Trees $tree,
        TreeSyncService $sync
    ): JsonResponse {
        return DB::transaction(function () use (
            $request,
            $tree,
            $sync
        ): JsonResponse {
            $user = User::whereKey($request->user()->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $tree = Trees::whereKey($tree->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (int) $tree->id_user === (int) $user->id_user,
                403,
                'No tienes permiso para cosechar este arbol.'
            );

            $tree = $sync->sync($tree);

            if (
                $tree->status !== 'MATURE' ||
                $tree->harvested_at !== null ||
                $tree->level < (int) config('game.max_level')
            ) {
                return response()->json([
                    'message' => 'Este arbol no esta disponible para cosechar.',
                    'status' => $tree->status,
                ], 409);
            }

            $reward = (int) $tree->seedType->harvest_reward;

            $user->increment('coins', $reward);
            $user->refresh();

            $tree->status = 'HARVESTED';
            $tree->harvested_at = now();
            $tree->save();

            return response()->json([
                'message' => 'Arbol cosechado correctamente.',
                'reward' => $reward,
                'coins' => $user->coins,
                'tree' => [
                    'id_tree' => $tree->id_tree,
                    'status' => $tree->status,
                    'harvested_at' => $tree->harvested_at->toISOString(),
                ],
            ], 200);
        }, 5);
    }
}
