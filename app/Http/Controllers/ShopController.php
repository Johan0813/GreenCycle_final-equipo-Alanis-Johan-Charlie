<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\JsonResponse;

class ShopController extends Controller
{
    public function index(): JsonResponse
    {
        $items = Item::query()
            ->orderBy('id_item')
            ->get();

        return response()->json([
            'data' => $items,
        ], 200);
    }

    public function show(Item $item): JsonResponse
    {
        return response()->json([
            'data' => $item,
        ], 200);
    }
}
