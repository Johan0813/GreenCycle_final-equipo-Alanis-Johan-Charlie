<?php

namespace App\Http\Controllers;

use App\Models\Trees;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TreeHarvestController extends Controller
{
    public function harvest(Request $request, Trees $tree): JsonResponse
    {
        return DB::transaction(function () use ($request, $tree): JsonResponse {
            $tree = Trees::whereKey($tree->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (int) $tree->id_user === (int) $request->user()->id_user,
                403,
                'No tienes permiso para cosechar este arbol.'
            );

            if ($tree->status !== 'MATURE' || $tree->harvested_at !== null) {
                return response()->json([
                    'message' => 'Este arbol no está disponible para cosechar.',
                    'status' => $tree->status,
                ], 409);
            }

            $reward = (int) $tree->seedType->harvest_reward;

            $user = User::whereKey($request->user()->getKey())
                ->lockForUpdate()
                ->firstOrFail();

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
        });
    }
}
