<?php

namespace App\Http\Controllers\Api;

use App\DTO\PedidoDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarPedidoRequest;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use App\Services\RegistrarPedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Todas las rutas de este controlador exigen un token válido (auth:sanctum).
 * La autorización por dueño o rol la decide PedidoPolicy.
 */
class PedidoController extends Controller
{
    /** GET /api/pedidos -> el cliente ve solo los suyos; el administrador, todos. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $usuario = $request->user();

        $pedidos = Pedido::with('items')
            ->when(! $usuario->esAdmin(), fn ($consulta) => $consulta->where('usuario_id', $usuario->id))
            ->latest('id')
            ->get();

        return PedidoResource::collection($pedidos);
    }

    /** POST /api/pedidos -> 201. El pedido se registra a nombre del usuario del token. */
    public function store(RegistrarPedidoRequest $request, RegistrarPedidoService $servicio): JsonResponse
    {
        $pedido = $servicio->ejecutar(PedidoDTO::desdeRequest($request));

        return (new PedidoResource($pedido))
            ->additional(['mensaje' => 'Pedido registrado correctamente.'])
            ->response()
            ->setStatusCode(201)
            ->header('Location', url("/api/pedidos/{$pedido->id}"));
    }

    /** GET /api/pedidos/{id} -> 200 | 403 si el pedido es de otro cliente | 404. */
    public function show(Pedido $pedido): PedidoResource
    {
        Gate::authorize('view', $pedido);

        return new PedidoResource($pedido->load('items'));
    }

    /** DELETE /api/pedidos/{id} -> 200 solo para administradores; devuelve el stock. */
    public function destroy(Pedido $pedido): JsonResponse
    {
        Gate::authorize('delete', $pedido);

        DB::transaction(function () use ($pedido) {
            foreach ($pedido->items as $item) {
                $item->producto?->increment('stock', $item->cantidad);
            }
            $pedido->delete();
        });

        return response()->json([
            'message' => 'Pedido eliminado. El stock fue devuelto al inventario.',
            'pedido_id' => $pedido->id,
        ]);
    }
}
