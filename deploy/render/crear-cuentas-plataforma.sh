#!/bin/zsh
# Crea en la base de Render las cuentas de Administrador y Supervisor de la app móvil.
# Uso: RENDER_DB_URL='postgresql://…render.com/adbana' zsh deploy/render/crear-cuentas-plataforma.sh
# Genera contraseñas aleatorias, guarda solo su hash bcrypt y las muestra una vez al final.
set -eu
: "${RENDER_DB_URL:?Define RENDER_DB_URL con la External Database URL de adbana-db}"
cd "$(dirname "$0")/../.."

hash() { docker compose exec -T app php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT, ["cost" => 12]);' "$1"; }
PA="Admin-$(openssl rand -hex 3)-2026"
PS="Super-$(openssl rand -hex 3)-2026"

psql "${RENDER_DB_URL}?sslmode=require" -v ON_ERROR_STOP=1 -q -v ha="$(hash "$PA")" -v hs="$(hash "$PS")" <<'SQL'
insert into administradores_plataforma (name, email, password, rol, activo, permisos, sesion_version, created_at, updated_at) values
  ('Administrador Adbana', 'admin@adbana.pe', :'ha', 'superadmin', true, null, 0, now(), now()),
  ('Supervisor Adbana', 'supervisor@adbana.pe', :'hs', 'administrador', true,
   '{"resumen":true,"restaurantes":true,"gestionar_restaurantes":true}', 0, now(), now())
on conflict (email) do nothing;
SQL

echo "Cuentas creadas en Render (guárdalas, no se vuelven a mostrar):"
echo "  Administrador: admin@adbana.pe / $PA"
echo "  Supervisor:    supervisor@adbana.pe / $PS"
