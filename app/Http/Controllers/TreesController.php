<?php

namespace App\Http\Controllers;

use App\Models\Trees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TreesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $trees = $request->user()
            ->trees()
            ->with('seedType')
            ->orderByDesc('id_tree')
            ->get();

        return response()->json([
            'data' => $trees,
        ], 200);
    }

    public function show(Request $request, Trees $tree): JsonResponse
    {
        abort_unless(
            $tree->id_user == $request->user()->id_user,
            404,
            'Árbol no encontrado.'
        );

        $tree->load('seedType');

        return response()->json([
            'data' => $tree,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_seed_type' => [
                'required',
                'integer',
                Rule::exists('seed_types', 'id_seed_type'),
            ],
        ]);

        $tree = $request->user()->trees()->create([
            'id_seed_type' => $validated['id_seed_type'],
            'level' => 0,
            'health' => 100,
            'progress' => 0,
            'status' => 'ACTIVE',
        ]);

        $tree->load('seedType');

        return response()->json([
            'message' => 'Árbol plantado correctamente.',
            'data' => $tree,
        ], 201);
    }
}
