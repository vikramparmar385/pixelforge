#!/bin/sh
# Container start-up on Render. Runs once per deploy or wake-up.
set -e

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Free Render has no separate background workers, so these share the container.
# They sleep when the free instance sleeps (after 15 idle minutes); Pixelforge's
# webhook retries and the poller catch up once it wakes.
php artisan queue:work --sleep=1 &
php artisan schedule:work &

# PHP's built-in server with a few workers: fine for a demo, not for real traffic.
export PHP_CLI_SERVER_WORKERS=4
exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}" --no-reload
