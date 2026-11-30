<?php

namespace App\Support;

use App\Models\Dispositivo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envía notificaciones push con Firebase Cloud Messaging (API HTTP v1).
 * Credenciales: FIREBASE_CREDENTIALS_BASE64 = cuenta de servicio JSON en base64.
 * Sin credenciales no hace nada: la app sigue funcionando y el pedido no falla.
 */
class NotificadorPush
{
    /** @param iterable<Dispositivo> $dispositivos */
    public function enviar(iterable $dispositivos, string $titulo, string $cuerpo, array $datos = []): int
    {
        $cuenta = $this->cuentaServicio();
        if (! $cuenta) {
            return 0;
        }
        try {
            $acceso = $this->tokenAcceso($cuenta);
        } catch (Throwable $e) {
            Log::warning('FCM: no se pudo obtener el token de acceso.', ['error' => $e->getMessage()]);

            return 0;
        }
        $url = 'https://fcm.googleapis.com/v1/projects/'.$cuenta['project_id'].'/messages:send';
        $enviados = 0;
        foreach ($dispositivos as $dispositivo) {
            $respuesta = Http::withToken($acceso)->timeout(10)->post($url, ['message' => [
                'token' => $dispositivo->token,
                'notification' => ['title' => $titulo, 'body' => $cuerpo],
                'data' => array_map('strval', $datos),
                'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'pedidos']],
                'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
            ]]);
            if ($respuesta->successful()) {
                $enviados++;
            } elseif (in_array($respuesta->status(), [400, 404], true) && str_contains($respuesta->body(), 'UNREGISTERED')) {
                // El token ya no existe (app desinstalada o sesión cerrada en el teléfono).
                $dispositivo->delete();
            } else {
                Log::warning('FCM: envío rechazado.', ['estado' => $respuesta->status()]);
            }
        }

        return $enviados;
    }

    private function cuentaServicio(): ?array
    {
        $b64 = config('services.firebase.credentials_base64');
        $json = $b64 ? json_decode((string) base64_decode($b64, true), true) : null;

        return is_array($json) && isset($json['project_id'], $json['client_email'], $json['private_key']) ? $json : null;
    }

    /** OAuth 2.0 con JWT firmado RS256 (sin dependencias externas); el token dura 1 hora. */
    private function tokenAcceso(array $cuenta): string
    {
        return Cache::remember('fcm:token:'.md5($cuenta['client_email']), 3300, function () use ($cuenta) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $ahora = time();
            $cabecera = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $carga = $b64(json_encode([
                'iss' => $cuenta['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $ahora,
                'exp' => $ahora + 3600,
            ]));
            openssl_sign($cabecera.'.'.$carga, $firma, $cuenta['private_key'], OPENSSL_ALGO_SHA256);
            $respuesta = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $cabecera.'.'.$carga.'.'.$b64($firma),
            ])->throw();

            return (string) $respuesta->json('access_token');
        });
    }
}
