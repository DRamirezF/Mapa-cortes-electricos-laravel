#!/bin/sh
set -e

# app, worker y scheduler necesitan la misma APP_KEY. Si el entorno no la trae,
# el primer contenedor que arranca la crea en un volumen compartido y los demás
# la reutilizan (config/app.php lee este archivo).
key_file=/var/lib/app/app.key

if [ -z "${APP_KEY}" ] && [ ! -s "$key_file" ]; then
    tmp_file=$(mktemp "$key_file.XXXXXX")
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$tmp_file"
    chmod 644 "$tmp_file"
    # ln es atómico y falla si el archivo ya existe: gana un solo contenedor.
    ln "$tmp_file" "$key_file" 2>/dev/null || true
    rm -f "$tmp_file"

    if [ ! -s "$key_file" ]; then
        echo "[entrypoint] No se pudo crear APP_KEY en $key_file." >&2
        exit 1
    fi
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
