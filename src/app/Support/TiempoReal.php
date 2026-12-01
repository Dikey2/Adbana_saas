<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Eventos en tiempo real por Firebase Realtime Database (la app los recibe por WebSocket).
 * Cada destinatario tiene un canal secreto: HMAC-SHA256 de APP_KEY, imposible de adivinar.
 * Solo se publica lo mínimo (id, estado, hora); los datos completos se piden a la API con token.
 */
class TiempoReal
{
    public static function canalRestaurante(int $restauranteId): string
    {
        return self::canal('restaurante:'.$restauranteId);
    }

    public static function canalCliente(int $clienteId): string
    {
        return self::canal('cliente:'.$clienteId);
    }

    private static function canal(string $sujeto): string
    {
        return substr(hash_hmac('sha256', $sujeto, (string) config('app.key')), 0, 40);
    }

    public function publicar(string $canal, array $evento): bool
    {
        $credenciales = app(FirebaseCredenciales::class);
        $cuenta = $credenciales->cuenta();
        $base = config('services.firebase.database_url') ?: ($cuenta ? 'https://'.$cuenta['project_id'].'-default-rtdb.firebaseio.com' : null);
        if (! $cuenta || ! $base) {
            return false;
        }
        try {
            $token = $credenciales->token($cuenta, FirebaseCredenciales::DATABASE);
            // PUT reemplaza el último evento del canal: la app solo necesita saber que algo cambió.
            return Http::withToken($token)->timeout(10)
                ->put(rtrim($base, '/').'/vivo/'.$canal.'.json', $evento + ['en' => now()->getTimestampMs()])
                ->successful();
        } catch (Throwable $e) {
            Log::warning('Tiempo real: no se pudo publicar.', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
