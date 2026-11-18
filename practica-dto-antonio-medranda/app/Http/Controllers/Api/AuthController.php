<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * AUTENTICACIÓN con Laravel Sanctum (tokens personales).
 *
 * - El token se entrega UNA sola vez, en la respuesta del login.
 * - En la base de datos solo se guarda su hash (SHA-256), nunca el token en claro.
 * - Los logs registran el usuario y el id del token, nunca la contraseña ni el token.
 */
class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $email = (string) $request->validated('email');
        $usuario = User::where('email', $email)->first();

        if (! $usuario || ! Hash::check((string) $request->validated('password'), $usuario->password)) {
            Log::warning('Inicio de sesión fallido', [
                'email' => $this->enmascararEmail($email),
                'ip' => $request->ip(),
            ]);

            // Mismo mensaje si el correo no existe o la contraseña es incorrecta:
            // no revela qué cuentas existen.
            return response()->json(['message' => 'Credenciales inválidas.'], 401);
        }

        $minutos = (int) config('sanctum.expiration');
        $token = $usuario->createToken(
            $request->input('dispositivo', 'api'),
            ['*'],
            $minutos > 0 ? now()->addMinutes($minutos) : null,
        );

        Log::info('Inicio de sesión correcto', [
            'usuario_id' => $usuario->id,
            'token_id' => $token->accessToken->id,
        ]);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expira_en' => $token->accessToken->expires_at?->toIso8601String(),
            'usuario' => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'email' => $usuario->email,
                'rol' => $usuario->rol,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $usuario = $request->user();

        return response()->json([
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'rol' => $usuario->rol,
        ]);
    }

    /** Revoca el token usado en la petición: deja de servir de inmediato. */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada. El token fue revocado.']);
    }

    /** cliente.web@demo.test -> cl*********@demo.test */
    private function enmascararEmail(string $email): string
    {
        $arroba = strpos($email, '@') ?: strlen($email);

        return Str::mask($email, '*', 2, max($arroba - 2, 1));
    }
}
