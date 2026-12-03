# Image for Render's free tier. One container runs the web server, the queue worker
# and the scheduler (see docker/start.sh), because free Render has no background workers.

FROM php:8.4-cli-bookworm

# PHP extensions: Postgres driver, pcntl (lets queue:work enforce job timeouts), zip/intl.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pcntl zip intl

COPY --from=composer:2.8 /usr/bin/composer /usr/local/bin/composer

# Node is only needed to build the frontend (Vite runs `php artisan` for Wayfinder,
# so it has to live in the same image as PHP).
COPY --from=node:24-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

WORKDIR /app

# Dependencies first, so Docker can cache them when only app code changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover \
    && npm run build \
    && rm -rf node_modules \
    && chmod +x docker/start.sh

CMD ["docker/start.sh"]
