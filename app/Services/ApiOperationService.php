<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ApiOperationService
{
    public function run(
        Request $request,
        string $operation,
        array $payload,
        Closure $action
    ): JsonResponse {
        $data = Validator::make([
            'idempotency_key' => $request->header('Idempotency-Key'),
        ], [
            'idempotency_key' => [
                'required',
                'string',
                'max:100',
                'regex:/\A[A-Za-z0-9_-]+\z/',
            ],
        ], [
            'idempotency_key.required' =>
                'Debes enviar una clave unica en el encabezado Idempotency-Key.',
        ])->validate();

        $key = $data['idempotency_key'];

        $hash = hash(
            'sha256',
            json_encode($payload, JSON_THROW_ON_ERROR)
        );

        return DB::transaction(function () use (
            $request,
            $operation,
            $key,
            $hash,
            $action
        ): JsonResponse {
            $user = User::whereKey($request->user()->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $saved = DB::table('api_operations')
                ->where('id_user', $user->getKey())
                ->where('operation', $operation)
                ->where('request_key', $key)
                ->first();

            if ($saved !== null) {
                if (! hash_equals($saved->request_hash, $hash)) {
                    return response()->json([
                        'message' => 'Esta clave ya se utilizo con otros datos.',
                        'code' => 'IDEMPOTENCY_KEY_REUSED',
                    ], 409);
                }

                return response()->json(
                    json_decode(
                        $saved->response_body,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    ),
                    $saved->response_status
                )->header('Idempotency-Replayed', 'true');
            }

            $response = $action();

            DB::table('api_operations')->insert([
                'id_user' => $user->getKey(),
                'operation' => $operation,
                'request_key' => $key,
                'request_hash' => $hash,
                'response_body' => json_encode(
                    $response->getData(true),
                    JSON_THROW_ON_ERROR
                ),
                'response_status' => $response->getStatusCode(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $response->header('Idempotency-Replayed', 'false');
        }, 5);
    }
}