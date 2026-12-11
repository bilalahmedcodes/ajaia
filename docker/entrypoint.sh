#!/bin/sh
set -e

# Render (and most PaaS) tell us which port to bind via $PORT.
sed -i "s/Listen 80$/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf

# Managed MySQL (e.g. Aiven) needs TLS with a provider CA. Paste the PEM into
# MYSQL_CA_PEM and we write it to disk for PDO.
if [ -n "$MYSQL_CA_PEM" ]; then
    printf '%s\n' "$MYSQL_CA_PEM" > /tmp/mysql-ca.pem
    export MYSQL_ATTR_SSL_CA=/tmp/mysql-ca.pem
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

php artisan migrate --force

# Idempotent: creates demo users/docs only if they don't exist yet.
if [ "${SEED_DEMO_DATA:-true}" = "true" ]; then
    php artisan db:seed --force
fi

exec "$@"
