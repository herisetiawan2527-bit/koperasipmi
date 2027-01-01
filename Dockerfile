# Satu image untuk aplikasi dan penjadwal. Basisnya PHP 8.4 FPM + Nginx, berjalan tanpa root di port 8080.
FROM composer:2 AS paket
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-req=ext-*
COPY app app
COPY database database
RUN composer dump-autoload --no-dev --optimize --no-scripts --ignore-platform-reqs

FROM node:22-alpine AS tampilan
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources resources
COPY public public
RUN npm run build

FROM serversideup/php:8.4-fpm-nginx-alpine
ENV PHP_OPCACHE_ENABLE=1 \
    PHP_DATE_TIMEZONE=Asia/Jakarta \
    HEALTHCHECK_PATH=/up \
    NGINX_LISTEN_IP_PROTOCOL=ipv4 \
    SHOW_WELCOME_MESSAGE=false
WORKDIR /var/www/html
COPY . .
COPY --from=paket /app/vendor vendor
COPY --from=tampilan /app/public/build public/build
USER root
COPY docker/nginx-keamanan.conf /etc/nginx/server-opts.d/security.conf
COPY docker/mulai.sh /etc/entrypoint.d/60-koperasi.sh
RUN chmod +x /etc/entrypoint.d/60-koperasi.sh \
    && mkdir -p storage/app/cadangan storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
