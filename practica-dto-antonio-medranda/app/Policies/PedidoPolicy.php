<?php

namespace App\Policies;

use App\Models\Pedido;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * AUTORIZACIÓN de pedidos: qué puede hacer cada usuario YA autenticado.
 *
 * La autenticación (¿quién eres?) la resuelve el middleware auth:sanctum.
 * Esta clase responde ¿qué puedes hacer? según el rol y el dueño del pedido.
 * Laravel la asocia sola al modelo Pedido por convención de nombres.
 */
class PedidoPolicy
{
    /** Ver un pedido: su dueño o un administrador. */
    public function view(User $usuario, Pedido $pedido): Response
    {
        return $usuario->esAdmin() || $pedido->usuario_id === $usuario->id
            ? Response::allow()
            : Response::deny('No tienes permiso para ver este pedido.');
    }

    /** Eliminar un pedido: solo un administrador. */
    public function delete(User $usuario, Pedido $pedido): Response
    {
        return $usuario->esAdmin()
            ? Response::allow()
            : Response::deny('Solo un administrador puede eliminar pedidos.');
    }
}
