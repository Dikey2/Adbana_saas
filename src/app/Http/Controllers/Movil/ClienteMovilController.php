<?php

namespace App\Http\Controllers\Movil;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Datos del cliente autenticado en la app móvil. */
class ClienteMovilController extends Controller
{
    public function pedidos(Request $request): JsonResponse
    {
        $pedidos = Pedido::withoutGlobalScopes()
            ->where('cliente_id', $request->user()->id)
            ->with(['detalles' => fn ($q) => $q->select('id', 'pedido_id', 'nombre_producto', 'cantidad', 'subtotal')])
            ->join('restaurantes', 'restaurantes.id', '=', 'pedidos.restaurante_id')
            ->orderByDesc('pedidos.created_at')
            ->limit(50)
            ->get(['pedidos.id', 'pedidos.estado', 'pedidos.tipo', 'pedidos.total', 'pedidos.created_at', 'restaurantes.nombre as restaurante', 'restaurantes.slug']);

        return response()->json(['data' => $pedidos]);
    }
}
