<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Contrato de SOLICITUD de "Registrar un pedido".
 *
 * Laravel deserializa el cuerpo JSON y aplica estas reglas antes de llegar al
 * controlador. Si alguna falla, responde 422 con el detalle por campo y el
 * controlador nunca se ejecuta (no se guarda nada).
 */
class RegistrarPedidoRequest extends FormRequest
{
    public const METODOS_PAGO = ['tarjeta', 'efectivo', 'transferencia'];

    public function authorize(): bool
    {
        // La ruta ya exige un token válido (auth:sanctum); cualquier usuario autenticado puede comprar.
        return true;
    }

    public function rules(): array
    {
        return [
            // usuario_id ya NO se acepta del cliente: se toma del token (ver PedidoDTO).
            // Si alguien lo envía, se ignora; así nadie registra pedidos a nombre de otro.
            'metodo_pago' => ['required', 'string', 'in:'.implode(',', self::METODOS_PAGO)],
            'direccion_entrega' => ['required', 'string', 'min:5', 'max:200'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            // integer:strict exige un número JSON (3), no un texto ("3").
            'items.*.producto_id' => ['required', 'integer:strict', 'distinct', 'exists:productos,id'],
            'items.*.cantidad' => ['required', 'integer:strict', 'min:1', 'max:50'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser un texto.',
            'integer' => 'El campo :attribute debe ser un número entero (sin comillas).',
            'array' => 'El campo :attribute debe ser una lista.',
            'in' => 'El campo :attribute debe ser uno de: :values.',
            'exists' => 'El :attribute indicado no existe.',
            'distinct' => 'El :attribute está repetido en el pedido.',
            'items.min' => 'El pedido debe tener al menos un producto.',
            'items.max' => 'El pedido no puede tener más de :max productos.',
            'min.string' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max.string' => 'El campo :attribute no puede superar :max caracteres.',
            'min.numeric' => 'El campo :attribute debe ser al menos :min.',
            'max.numeric' => 'El campo :attribute no puede ser mayor que :max.',
        ];
    }

    public function attributes(): array
    {
        return [
            'metodo_pago' => 'metodo_pago',
            'direccion_entrega' => 'direccion_entrega',
            'items.*.producto_id' => 'producto_id',
            'items.*.cantidad' => 'cantidad',
        ];
    }
}
