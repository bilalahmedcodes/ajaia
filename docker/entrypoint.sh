#!/bin/sh
set -e

# Apache reads ${PORT} from the environment (configured at build time).
export PORT="${PORT:-10000}"

# Use the platform's public URL unless APP_URL was set explicitly.
if [ -z "$APP_URL" ] && [ -n "$RENDER_EXTERNAL_URL" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi
if [ -z "$APP_URL" ] && [ -n "$RAILWAY_PUBLIC_DOMAIN" ]; then
    export APP_URL="https://$RAILWAY_PUBLIC_DOMAIN"
fi
if [ -z "$APP_URL" ] && [ -n "$SPACE_HOST" ]; then
    # Hugging Face Spaces
    export APP_URL="https://$SPACE_HOST"
fi

# Platform-generated secrets are random strings, not Laravel's "base64:<32 bytes>"
# format. Derive a valid 32-byte key from whatever we were given.
if [ -n "$APP_KEY" ] && [ "${APP_KEY#base64:}" = "$APP_KEY" ]; then
    export APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
fi
if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set" >&2
    exit 1
fi

# Managed MySQL (e.g. Aiven) needs TLS with a provider CA. Paste the PEM into
# MYSQL_CA_PEM and we write it to disk for PDO.
if [ -n "$MYSQL_CA_PEM" ]; then
    printf '%s\n' "$MYSQL_CA_PEM" > /tmp/mysql-ca.pem
    export MYSQL_ATTR_SSL_CA=/tmp/mysql-ca.pem
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
# Only possible (and only needed) when running as root.
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage bootstrap/cache
fi

# The database may still be starting (docker compose / cold boot): retry briefly.
i=0
until php artisan migrate --force; do
    i=$((i + 1))
    if [ "$i" -ge 10 ]; then
        echo "Database not reachable, giving up." >&2
        exit 1
    fi
    echo "Waiting for database... ($i)"
    sleep 3
done

# Idempotent: creates demo users/docs only if they don't exist yet.
if [ "${SEED_DEMO_DATA:-true}" = "true" ]; then
    php artisan db:seed --force
fi

exec "$@"
