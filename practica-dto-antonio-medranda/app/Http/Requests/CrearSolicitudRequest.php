<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Contrato de POST /api/solicitudes (Práctica 3.4).
 * Si la validación falla, responde 422: no se guarda nada y no se emite ningún evento.
 */
class CrearSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La ruta exige token (auth:sanctum); cualquier usuario autenticado puede abrir una solicitud.
        return true;
    }

    public function rules(): array
    {
        return [
            'asunto' => ['required', 'string', 'min:5', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser un texto.',
            'min.string' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max.string' => 'El campo :attribute no puede superar :max caracteres.',
        ];
    }
}
