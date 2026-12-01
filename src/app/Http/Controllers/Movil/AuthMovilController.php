<?php

namespace App\Http\Controllers\Movil;

use App\Http\Controllers\Controller;
use App\Models\AdministradorPlataforma;
use App\Models\Cliente;
use App\Models\User;
use App\Support\TiempoReal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Acceso de la app móvil para clientes y para la plataforma (administrador y supervisor).
 * El personal de los restaurantes (vendedor) entra con /api/auth/login, que ya existía.
 */
class AuthMovilController extends Controller
{
    public function registrarCliente(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:clientes,email'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        $cliente = Cliente::create($datos);

        return response()->json($this->sesion($cliente, 'cliente', 'cliente'), 201);
    }

    public function loginCliente(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $cliente = Cliente::where('email', mb_strtolower($datos['email']))->first();
        if (! $cliente || ! Hash::check($datos['password'], $cliente->password)) {
            return response()->json(['message' => 'Correo o contraseña incorrectos.'], 401);
        }
        if (! $cliente->activo) {
            return response()->json(['message' => 'Cuenta desactivada.'], 403);
        }

        return response()->json($this->sesion($cliente, 'cliente', 'cliente'));
    }

    public function loginPlataforma(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $admin = AdministradorPlataforma::where('email', mb_strtolower($datos['email']))->first();
        if (! $admin || ! Hash::check($datos['password'], $admin->password)) {
            return response()->json(['message' => 'Correo o contraseña incorrectos.'], 401);
        }
        if (! $admin->activo) {
            return response()->json(['message' => 'Cuenta desactivada.'], 403);
        }
        $admin->forceFill(['ultimo_acceso_at' => now()])->save();

        // superadmin = Administrador del sistema; administrador = Supervisor (permisos limitados).
        return response()->json($this->sesion($admin, 'plataforma', $admin->rol === 'superadmin' ? 'administrador' : 'supervisor'));
    }

    public function me(Request $request): JsonResponse
    {
        $u = $request->user();

        return response()->json(['usuario' => $this->usuario($u)]);
    }

    /** Canal secreto de tiempo real: el del restaurante para el vendedor, el propio para el cliente. */
    public function canal(Request $request): JsonResponse
    {
        $u = $request->user();
        $canal = match (true) {
            $u instanceof Cliente => TiempoReal::canalCliente($u->id),
            $u instanceof User && $u->restaurante_id !== null => TiempoReal::canalRestaurante($u->restaurante_id),
            default => null,
        };
        abort_if($canal === null, 404, 'Esta cuenta no tiene canal de tiempo real.');

        return response()->json(['canal' => $canal, 'ruta' => 'vivo/'.$canal]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    private function sesion(Cliente|AdministradorPlataforma $cuenta, string $tipo, string $rol): array
    {
        // Conserva como máximo 5 sesiones por cuenta.
        $cuenta->tokens()->whereNotIn('id', $cuenta->tokens()->latest('id')->limit(4)->pluck('id'))->delete();
        $token = $cuenta->createToken('movil-'.$tipo, [$tipo], now()->addDays(30))->plainTextToken;

        return ['token' => $token, 'usuario' => $this->usuario($cuenta, $rol)];
    }

    private function usuario($cuenta, ?string $rol = null): array
    {
        if ($cuenta instanceof Cliente) {
            return ['id' => $cuenta->id, 'tipo' => 'cliente', 'rol' => 'cliente', 'nombre' => $cuenta->nombre, 'email' => $cuenta->email, 'telefono' => $cuenta->telefono];
        }

        return [
            'id' => $cuenta->id, 'tipo' => 'plataforma', 'nombre' => $cuenta->name, 'email' => $cuenta->email,
            'rol' => $rol ?? ($cuenta->rol === 'superadmin' ? 'administrador' : 'supervisor'),
            'permisos' => $cuenta->permisos_efectivos,
        ];
    }
}
