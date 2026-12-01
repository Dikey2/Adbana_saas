<?php

namespace App\Http\Controllers\Movil;

use App\Http\Controllers\Controller;
use App\Models\Restaurante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** El dueño ubica su restaurante en el mapa desde la app; los clientes lo ven en "Restaurantes cerca". */
class UbicacionMovilController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $conf = $request->user()->restaurante?->configuracion ?? [];

        return response()->json(['latitud' => $conf['latitud'] ?? null, 'longitud' => $conf['longitud'] ?? null, 'direccion' => $conf['direccion'] ?? null]);
    }

    public function update(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $restaurante = DB::transaction(function () use ($request, $datos) {
            $r = Restaurante::whereKey($request->user()->restaurante_id)->lockForUpdate()->firstOrFail();
            $r->forceFill(['configuracion' => array_merge($r->configuracion ?? [], [
                'latitud' => round((float) $datos['latitud'], 6),
                'longitud' => round((float) $datos['longitud'], 6),
            ])])->save();

            return $r;
        });
        Cache::forget('carta:'.$restaurante->slug);

        return response()->json(['latitud' => $restaurante->configuracion['latitud'], 'longitud' => $restaurante->configuracion['longitud']]);
    }
}
