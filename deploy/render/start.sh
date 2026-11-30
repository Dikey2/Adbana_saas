#!/bin/sh
# Arranque en Render: completa la configuración, migra la base y levanta PHP-FPM + nginx.
set -eu
cd /var/www

# Render publica la URL del servicio en RENDER_EXTERNAL_URL.
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-}}"
: "${APP_URL:?Define APP_URL o despliega en Render}"
export CORS_ALLOWED_ORIGINS="${CORS_ALLOWED_ORIGINS:-$APP_URL}"
export CARTA_ORIGINS="${CARTA_ORIGINS:-$APP_URL}"

# generateValue de Render no tiene el formato de Laravel: se deriva una clave de 32 bytes estable.
: "${APP_KEY:?APP_KEY is required}"
case "$APP_KEY" in
  base64:*) ;;
  *) export APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_KEY"), true));')" ;;
esac

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

php artisan package:discover --no-interaction >/dev/null
php artisan config:cache --no-interaction >/dev/null
php artisan route:cache --no-interaction >/dev/null
php artisan view:cache --no-interaction >/dev/null
php artisan migrate --force --no-interaction

envsubst '${PORT}' < /etc/nginx/templates/adbana.conf.template > /etc/nginx/http.d/adbana.conf
php-fpm -D
exec nginx -g 'daemon off;'
