<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\Trees;
use App\Services\ApiOperationService;
use App\Services\TreeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItemUseController extends Controller
{
    public function store(
        Request $request,
        Item $item,
        TreeSyncService $sync,
        ApiOperationService $operations
    ): JsonResponse {
        $data = $request->validate([
            'id_tree' => 'required|integer|min:1',
        ]);

        return $operations->run($request, 'item_use', [
            'id_item' => (int) $item->id_item,
            'id_tree' => (int) $data['id_tree'],
        ], function () use (
            $request,
            $item,
            $data,
            $sync
        ): JsonResponse {
            $stock = Inventory::where(
                'id_user',
                $request->user()->id_user
            )
                ->where('id_item', $item->id_item)
                ->lockForUpdate()
                ->first();

            if (! $stock || $stock->quantity < 1) {
                return response()->json([
                    'message' => 'No tienes este articulo disponible.',
                ], 409);
            }

            if (! in_array($item->item_type, [
                'FERTILIZER',
                'BOOSTER',
                'AUTO_WATER',
            ], true)) {
                return response()->json([
                    'message' => 'Este articulo no se puede aplicar al arbol.',
                ], 409);
            }

            $tree = Trees::where('id_tree', $data['id_tree'])
                ->where('id_user', $request->user()->id_user)
                ->lockForUpdate()
                ->first();

            if (! $tree) {
                return response()->json([
                    'message' => 'Arbol no encontrado.',
                ], 404);
            }

            $tree = $sync->sync($tree);

            if ($tree->status !== 'ACTIVE') {
                return response()->json([
                    'message' => 'Este arbol no puede recibir mejoras.',
                ], 409);
            }

            $at = now();

            switch ($item->item_type) {
                case 'FERTILIZER':
                    if ($tree->health >= 100) {
                        return response()->json([
                            'message' => 'Este arbol ya tiene la salud maxima.',
                        ], 409);
                    }

                    $tree->health = min(
                        100,
                        $tree->health + (int) config('game.health_gain')
                    );

                    break;

                case 'BOOSTER':
                    if (
                        $tree->boost_until &&
                        $at->lt($tree->boost_until)
                    ) {
                        return response()->json([
                            'message' => 'El acelerador ya esta activo.',
                        ], 409);
                    }

                    $tree->boost_until = $at->copy()
                        ->addHours((int) config('game.boost_hours'));

                    break;

                case 'AUTO_WATER':
                    if (
                        $tree->water_until &&
                        $at->lt($tree->water_until)
                    ) {
                        return response()->json([
                            'message' => 'El riego automatico ya esta activo.',
                        ], 409);
                    }

                    $tree->water_until = $at->copy()
                        ->addHours((int) config('game.water_hours'));

                    $tree->next_water_at = (
                        $tree->next_care_at &&
                        $at->lt($tree->next_care_at)
                    )
                        ? $tree->next_care_at->copy()
                        : $at->copy();

                    break;
            }

            $tree->save();

            $stock->quantity -= 1;
            $stock->save();

            $tree = $sync->sync($tree, $at);

            return response()->json([
                'message' => 'Articulo utilizado correctamente.',
                'tree' => [
                    'id' => $tree->id_tree,
                    'level' => $tree->level,
                    'health' => $tree->health,
                    'progress' => $tree->progress,
                    'status' => $tree->status,
                    'next_care_at' => $tree->next_care_at?->toISOString(),
                    'boost_until' => $tree->boost_until?->toISOString(),
                    'water_until' => $tree->water_until?->toISOString(),
                    'next_water_at' => $tree->next_water_at?->toISOString(),
                ],
                'inventory_quantity' => $stock->quantity,
            ], 200);
        });
    }
}
