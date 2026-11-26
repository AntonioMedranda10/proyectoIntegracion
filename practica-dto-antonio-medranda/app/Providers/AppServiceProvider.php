<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Login: 5 intentos por minuto por combinación de correo e IP (contra fuerza bruta).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        // Práctica 3.2: un cliente no puede publicar eventos como "pedido.pagado".
        Gate::define('gestionar-mensajes', fn (User $usuario) => $usuario->esAdmin()
            ? Response::allow()
            : Response::deny('Solo un administrador o un servicio interno puede publicar o consultar mensajes.'));
    }
}
