# syntax=docker/dockerfile:1

# TaskFlow API production image.
# Base image: serversideup/php (NGINX + PHP-FPM, runs as www-data).
# Works on Render and on any Docker host.

FROM serversideup/php:8.5-cli AS builder

USER root

WORKDIR /var/www/html

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Install production PHP dependencies first for better build caching.
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY . .
RUN php artisan package:discover --ansi


FROM serversideup/php:8.5-fpm-nginx AS runtime

WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=builder /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data --from=builder /var/www/html/bootstrap/cache ./bootstrap/cache

# Map the port from the PORT env var (Render default: 10000) to NGINX.
COPY --chmod=755 docker/render-entrypoint.sh /usr/local/bin/render-entrypoint.sh

# Run storage link, migrations (php artisan migrate --force), and
# php artisan optimize on container start.
ENV AUTORUN_ENABLED=true \
    PHP_OPCACHE_ENABLE=1 \
    SSL_MODE=off \
    NGINX_HTTP_PORT=8080

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/render-entrypoint.sh"]
CMD ["/init"]
