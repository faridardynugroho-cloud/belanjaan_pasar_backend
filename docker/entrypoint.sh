#!/bin/sh
set -e
php artisan package:discover --ansi || true
php artisan config:cache
php artisan route:cache || true
php artisan view:cache || true
exec "$@"
