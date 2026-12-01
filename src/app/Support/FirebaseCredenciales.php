<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cuenta de servicio de Firebase (FIREBASE_CREDENTIALS_BASE64) y tokens OAuth 2.0 firmados con RS256,
 * sin dependencias externas. La usan las notificaciones push (FCM) y el tiempo real (Realtime Database).
 */
class FirebaseCredenciales
{
    public const FCM = 'https://www.googleapis.com/auth/firebase.messaging';
    public const DATABASE = 'https://www.googleapis.com/auth/firebase.database https://www.googleapis.com/auth/userinfo.email';

    public function cuenta(): ?array
    {
        $b64 = config('services.firebase.credentials_base64');
        $json = $b64 ? json_decode((string) base64_decode($b64, true), true) : null;

        return is_array($json) && isset($json['project_id'], $json['client_email'], $json['private_key']) ? $json : null;
    }

    /** Token de acceso válido ~1 hora; se cachea 55 minutos por alcance. */
    public function token(array $cuenta, string $alcance): string
    {
        return Cache::remember('firebase:token:'.md5($cuenta['client_email'].$alcance), 3300, function () use ($cuenta, $alcance) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $ahora = time();
            $cabecera = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $carga = $b64(json_encode([
                'iss' => $cuenta['client_email'],
                'scope' => $alcance,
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
