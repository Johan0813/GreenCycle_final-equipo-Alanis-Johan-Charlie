<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Item;
use App\Models\Purchase;
use App\Models\User;
use App\Services\ApiOperationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PurchaseController extends Controller
{
    public function store(
        Request $request,
        ApiOperationService $operations
    ): JsonResponse {
        $data = $request->validate([
            'id_item' => [
                'required',
                'integer',
                Rule::exists('items', 'id_item'),
            ],
            'quantity' => 'sometimes|integer|min:1|max:100',
        ]);

        $quantity = (int) ($data['quantity'] ?? 1);

        return $operations->run($request, 'purchase', [
            'id_item' => (int) $data['id_item'],
            'quantity' => $quantity,
        ], function () use ($request, $data, $quantity): JsonResponse {
            $user = User::whereKey($request->user()->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $item = Item::findOrFail($data['id_item']);

            $price = (int) $item->price;
            $total = $price * $quantity;

            if ($price < 0 || $total > 2147483647) {
                return response()->json([
                    'message' => 'El precio del articulo no es valido.',
                ], 409);
            }

            if ($user->coins < $total) {
                return response()->json([
                    'message' => 'No tienes monedas suficientes.',
                ], 409);
            }

            $user->coins -= $total;
            $user->save();

            $purchase = Purchase::create([
                'id_user' => $user->id_user,
                'id_item' => $item->id_item,
                'quantity' => $quantity,
                'total_price' => $total,
            ]);

            $stock = Inventory::where('id_user', $user->id_user)
                ->where('id_item', $item->id_item)
                ->lockForUpdate()
                ->first();

            if ($stock) {
                $stock->quantity += $quantity;
                $stock->save();
            } else {
                $stock = Inventory::create([
                    'id_user' => $user->id_user,
                    'id_item' => $item->id_item,
                    'quantity' => $quantity,
                ]);
            }

            return response()->json([
                'message' => 'Compra realizada correctamente.',
                'data' => $purchase,
                'coins' => $user->coins,
                'inventory_quantity' => $stock->quantity,
            ], 201);
        });
    }
}
