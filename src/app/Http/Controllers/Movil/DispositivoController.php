<?php

namespace App\Http\Controllers\Movil;

use App\Http\Controllers\Controller;
use App\Models\Dispositivo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Registra el token de Firebase Cloud Messaging del teléfono para la cuenta que inició sesión. */
class DispositivoController extends Controller
{
    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate(['token' => ['required', 'string', 'max:512'], 'plataforma' => ['required', 'in:android,ios,web']]);
        $dispositivo = Dispositivo::firstOrNew(['token' => $datos['token']]);
        $dispositivo->plataforma = $datos['plataforma'];
        $dispositivo->propietario()->associate($request->user());
        $dispositivo->save();

        return response()->json(['message' => 'Dispositivo registrado.'], 201);
    }

    public function eliminar(Request $request): JsonResponse
    {
        $datos = $request->validate(['token' => ['required', 'string', 'max:512']]);
        Dispositivo::where('token', $datos['token'])
            ->where('propietario_type', $request->user()->getMorphClass())
            ->where('propietario_id', $request->user()->getKey())
            ->delete();

        return response()->json(['message' => 'Dispositivo eliminado.']);
    }
}
