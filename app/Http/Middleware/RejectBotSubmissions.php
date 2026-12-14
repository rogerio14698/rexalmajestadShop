<?php

namespace App\Http\Middleware;

use App\Support\FormTrap;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechaza envíos de bots (señuelo relleno, token ausente, manipulado, demasiado rápido o caducado).
 * El parámetro indica en qué campo se muestra el error: bot.trap:email
 */
class RejectBotSubmissions
{
    public function handle(Request $request, Closure $next, string $errorField = 'email'): Response
    {
        if (FormTrap::passes($request)) {
            return $next($request);
        }

        // Sin IP ni datos personales: solo la ruta, para detectar oleadas.
        Log::info('Formulario rechazado por la trampa anti-bot.', ['route' => $request->route()?->getName()]);

        return back()
            ->withInput($request->except(['password', 'password_confirmation', FormTrap::TOKEN_FIELD]))
            ->withErrors([$errorField => 'No hemos podido validar el formulario. Recarga la página e inténtalo de nuevo.']);
    }
}
