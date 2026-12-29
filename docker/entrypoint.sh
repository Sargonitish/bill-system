#!/usr/bin/env bash
set -euo pipefail

export PORT="${PORT:-10000}"

# Configure Apache to listen on Render's assigned PORT
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf

# Ensure runtime directories are writable by www-data
mkdir -p /var/www/html/backend/storage/backups \
         /var/www/html/backend/storage/sessions \
         /var/www/html/backend/storage/logs \
         /var/www/html/backend/public/uploads
chown -R www-data:www-data /var/www/html/backend/storage /var/www/html/backend/public/uploads

# Run idempotent schema migration and initial seed on startup
php /var/www/html/backend/database/migrate.php
php /var/www/html/backend/database/seed.php
chown -R www-data:www-data /var/www/html/backend/storage

exec apache2-foreground
