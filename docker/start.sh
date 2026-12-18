#!/bin/sh
set -e

php artisan migrate --force
php artisan optimize
php artisan storage:link

# The storage volume holds files written by root (these steps), which
# php-fpm's www-data workers must be able to rewrite
chown -R www-data:www-data /app/storage

php-fpm --daemonize

# nginx runs as PID 1, so it gets the container's stop signal
exec nginx
