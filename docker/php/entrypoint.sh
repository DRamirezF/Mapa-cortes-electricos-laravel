#!/bin/sh
set -e

# En producción no hay .env en la imagen: las variables llegan por el entorno
# (docker compose env_file). Solo es un error si no hay ninguna de las dos cosas.
if [ ! -f /var/www/html/.env ] && [ -z "${APP_KEY}" ]; then
    echo "[entrypoint] Falta .env (o APP_KEY en el entorno)." >&2
    exit 1
fi

# En desarrollo se corre como root sobre volúmenes de Windows: aseguramos storage.
if [ "$(id -u)" = "0" ]; then
    mkdir -p /var/www/html/storage/framework/cache \
             /var/www/html/storage/framework/sessions \
             /var/www/html/storage/framework/views \
             /var/www/html/storage/logs
    chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
fi

exec "$@"
