#!/bin/sh
set -e

PORT="${PORT:-8080}"
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Initialize MySQL 8 schema/routines/seed on first boot when cloud DB env vars are present
if [ -n "${DB_HOST}${MYSQLHOST}${MYSQL_HOST}${MYSQL_URL}${DATABASE_URL}" ]; then
    php /var/www/html/scripts/init_cloud_db.php || echo "[entrypoint] DB auto-init skipped or failed; check DB env vars."
fi

exec apache2-foreground
