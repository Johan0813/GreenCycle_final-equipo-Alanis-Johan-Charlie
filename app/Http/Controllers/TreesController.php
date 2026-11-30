<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\SeedType;
use App\Models\Trees;
use App\Services\ApiOperationService;
use App\Services\TreeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TreesController extends Controller
{
    public function index(Request $request, TreeSyncService $sync): JsonResponse
    {
        $trees = $request->user()
            ->trees()
            ->with('seedType')
            ->orderByDesc('id_tree')
            ->get()
            ->map(fn (Trees $tree) => $sync->sync($tree));

        return response()->json([
            'data' => $trees,
        ], 200);
    }

    public function show(Request $request, Trees $tree, TreeSyncService $sync): JsonResponse
    {
        abort_unless(
            (int) $tree->id_user === (int) $request->user()->id_user, 404,
            'Arbol no encontrado.');

        $tree = $sync->sync($tree);

        return response()->json(['data' => $tree], 200);
    }

    public function store(
        Request $request,
        ApiOperationService $operations
    ): JsonResponse {
        $data = $request->validate([
            'id_seed_type' => [
                'required',
                'integer',
                Rule::exists('seed_types', 'id_seed_type'),
            ],
        ]);

        return $operations->run($request, 'plant', [
            'id_seed_type' => (int) $data['id_seed_type'],
        ], function () use ($request, $data): JsonResponse {
            $seed = SeedType::findOrFail($data['id_seed_type']);

            if ((int) $seed->cares_per_level === 3) {
                $stock = Inventory::where(
                    'id_user',
                    $request->user()->id_user
                )
                    ->where('id_item', $seed->id_item)
                    ->lockForUpdate()
                    ->first();

                if (! $stock || $stock->quantity < 1) {
                    return response()->json([
                        'message' => 'No tienes esta semilla disponible.',
                    ], 409);
                }

                $stock->quantity -= 1;
                $stock->save();
            }

            $tree = $request->user()->trees()->create([
                'id_seed_type' => $seed->id_seed_type,
                'level' => 0,
                'health' => 100,
                'progress' => 0,
                'status' => 'ACTIVE',
            ]);

            $tree->load('seedType');

            return response()->json([
                'message' => 'Arbol plantado correctamente.',
                'data' => $tree,
            ], 201);
        });
    }
}
