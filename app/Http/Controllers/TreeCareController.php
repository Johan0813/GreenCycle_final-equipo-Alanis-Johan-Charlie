<?php

namespace App\Http\Controllers;

use App\Models\Trees;
use App\Services\TreeCareService;
use App\Services\TreeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TreeCareController extends Controller
{
    public function care(
        Trees $tree,
        TreeSyncService $sync,
        TreeCareService $care
    ): JsonResponse {
        return DB::transaction(function () use (
            $tree,
            $sync,
            $care
        ): JsonResponse {
            $tree = Trees::whereKey($tree->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('care', $tree);

            $tree = $sync->sync($tree);

            if ($tree->status !== 'ACTIVE') {
                return response()->json([
                    'message' => 'Este arbol no puede recibir cuidados.',
                    'status' => $tree->status,
                ], 409);
            }

            if (! $care->apply($tree, now())) {
                return response()->json([
                    'message' => 'El arbol se encuentra en periodo de enfriamiento.',
                    'next_care_at' => $tree->next_care_at?->toISOString(),
                ], 409);
            }

            return response()->json([
                'message' => 'Cuidado aplicado con exito.',
                'tree' => [
                    'id' => $tree->id_tree,
                    'level' => $tree->level,
                    'health' => $tree->health,
                    'progress' => $tree->progress,
                    'status' => $tree->status,
                    'next_care_at' => $tree->next_care_at->toISOString(),
                ],
            ], 200);
        }, 5);
    }
}
