<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;

/**
 * Contrato del MENSAJE de un evento de pedido (Práctica 3.2).
 *
 * Se valida ANTES de filtrar y enrutar: si falta un campo indispensable, la
 * respuesta es 422 y el mensaje no llega ni al filtro ni al enrutador.
 */
class MensajePedidoRequest extends FormRequest
{
    public const PRIORIDADES = ['alta', 'media', 'baja'];

    public const ESTADOS = ['activo', 'anulado'];

    public function authorize(): bool
    {
        // El permiso (solo administrador o servicio interno) lo exige la ruta con can:gestionar-mensajes.
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'string', 'max:50'],
            // "tipo" no se limita a una lista: un tipo desconocido es válido y va a no_enrutables.
            'tipo' => ['required', 'string', 'max:60'],
            'prioridad' => ['required', 'string', 'in:'.implode(',', self::PRIORIDADES)],
            'estado' => ['required', 'string', 'in:'.implode(',', self::ESTADOS)],
            'correlation_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._-]{1,100}$/'],
            'datos' => ['required', 'array'],
            'datos.pedido_id' => ['required', 'integer:strict', 'exists:pedidos,id'],
            'datos.total' => ['required', 'numeric'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser un texto.',
            'array' => 'El campo :attribute debe ser un objeto JSON.',
            'integer' => 'El campo :attribute debe ser un número entero (sin comillas).',
            'numeric' => 'El campo :attribute debe ser un número.',
            'in' => 'El campo :attribute debe ser uno de: :values.',
            'exists' => 'El :attribute indicado no existe.',
            'regex' => 'El campo :attribute solo admite letras, números, punto, guion y guion bajo (máximo 100).',
            'max.string' => 'El campo :attribute no puede superar :max caracteres.',
        ];
    }

    /** El rechazo por contrato también queda en el log del canal, sin el contenido del mensaje. */
    protected function failedValidation(Validator $validator): void
    {
        Log::channel('mensajeria')->warning('Mensaje rechazado por contrato (validación)', [
            'mensaje_id' => is_string($this->input('id')) ? $this->input('id') : null,
            'campos' => array_keys($validator->errors()->messages()),
        ]);

        parent::failedValidation($validator);
    }
}
