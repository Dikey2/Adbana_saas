<?php

namespace App\Http\Middleware;

use App\Models\AdministradorPlataforma;
use App\Models\Cliente;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limita una ruta a un tipo de cuenta: `personal` (usuarios de restaurante), `cliente` o `plataforma`.
 * Los tres usan tokens Sanctum; sin este filtro, el token de un cliente llegaría a rutas del personal.
 */
class TipoCuenta
{
    public function handle(Request $request, Closure $next, string ...$tipos): Response
    {
        $usuario = $request->user();
        $tipo = match (true) {
            $usuario instanceof User => 'personal',
            $usuario instanceof Cliente => 'cliente',
            $usuario instanceof AdministradorPlataforma => 'plataforma',
            default => null,
        };
        if (! $tipo || ! in_array($tipo, $tipos, true)) {
            return response()->json(['message' => 'Esta cuenta no tiene acceso a esta sección.'], 403);
        }
        if (! $usuario->activo || ($usuario instanceof AdministradorPlataforma && $usuario->trashed())) {
            return response()->json(['message' => 'Cuenta desactivada.'], 403);
        }

        return $next($request);
    }
}
