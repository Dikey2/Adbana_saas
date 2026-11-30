<?php

namespace App\Http\Controllers\Movil;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Restaurante;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Vistas de Administrador y Supervisor en la app móvil. */
class PlataformaMovilController extends Controller
{
    public function resumen(Request $request): JsonResponse
    {
        $this->exigir($request, 'resumen');
        $hoy = now()->startOfDay();

        return response()->json([
            'restaurantes' => Restaurante::count(),
            'restaurantes_activos' => Restaurante::where('activo', true)->count(),
            'restaurantes_publicados' => Restaurante::where('activo', true)->where('publicado', true)->count(),
            'clientes' => Cliente::count(),
            'personal' => User::whereNotNull('restaurante_id')->count(),
            'pedidos_hoy' => Pedido::withoutGlobalScopes()->where('created_at', '>=', $hoy)->count(),
            'ventas_hoy' => (string) Pedido::withoutGlobalScopes()->where('created_at', '>=', $hoy)->where('estado', '!=', 'cancelado')->sum('total'),
        ]);
    }

    public function restaurantes(Request $request): JsonResponse
    {
        $this->exigir($request, 'restaurantes');
        $lista = Restaurante::withCount(['productos' => fn ($q) => $q->withoutGlobalScopes()->where('activo', true)->where('es_insumo', false)])
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'slug', 'telefono', 'activo', 'publicado', 'configuracion', 'created_at']);

        return response()->json(['data' => $lista]);
    }

    /** Supervisor y Administrador validan restaurantes: activar/suspender y publicar/ocultar. */
    public function actualizarRestaurante(Request $request, int $id): JsonResponse
    {
        $this->exigir($request, 'gestionar_restaurantes');
        $datos = $request->validate(['activo' => ['sometimes', 'boolean'], 'publicado' => ['sometimes', 'boolean']]);
        $restaurante = Restaurante::findOrFail($id);
        $restaurante->forceFill($datos)->save();
        Cache::forget('carta:'.$restaurante->slug);

        return response()->json($restaurante->only(['id', 'nombre', 'slug', 'activo', 'publicado']));
    }

    /** Solo el Administrador gestiona las cuentas de clientes. */
    public function clientes(Request $request): JsonResponse
    {
        $this->exigir($request, 'administradores');

        return response()->json(['data' => Cliente::withCount('pedidos')->orderByDesc('id')->limit(200)->get(['id', 'nombre', 'email', 'telefono', 'activo', 'created_at'])]);
    }

    public function actualizarCliente(Request $request, int $id): JsonResponse
    {
        $this->exigir($request, 'administradores');
        $datos = $request->validate(['activo' => ['required', 'boolean']]);
        $cliente = Cliente::findOrFail($id);
        $cliente->forceFill($datos)->save();
        if (! $datos['activo']) {
            $cliente->tokens()->delete();
        }

        return response()->json($cliente->only(['id', 'nombre', 'email', 'activo']));
    }

    private function exigir(Request $request, string $permiso): void
    {
        abort_unless($request->user()->tienePermiso($permiso), 403, 'Tu rol no tiene permiso para esta acción.');
    }
}
