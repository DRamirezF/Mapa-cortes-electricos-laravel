#!/bin/sh
set -e

# app, worker and scheduler need the same APP_KEY. If the environment does not provide it,
# the first container that starts creates it in a shared volume and the others
# reuse it (config/app.php reads this file).
key_file=/var/lib/app/app.key

if [ -z "${APP_KEY}" ] && [ ! -s "$key_file" ]; then
    tmp_file=$(mktemp "$key_file.XXXXXX")
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$tmp_file"
    chmod 644 "$tmp_file"
    # ln is atomic and fails if the file already exists: only one container wins.
    ln "$tmp_file" "$key_file" 2>/dev/null || true
    rm -f "$tmp_file"

    if [ ! -s "$key_file" ]; then
        echo "[entrypoint] Could not create APP_KEY in $key_file." >&2
        exit 1
    fi
fi

# In development it runs as root on Windows volumes: we ensure storage.
if [ "$(id -u)" = "0" ]; then
    mkdir -p /var/www/html/storage/framework/cache \
             /var/www/html/storage/framework/sessions \
             /var/www/html/storage/framework/views \
             /var/www/html/storage/logs
    chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
fi

exec "$@"
