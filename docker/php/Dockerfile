# Image de production Le Longchamp (squelette DevMeb/laravel-socle).
# Toutes les images sont figées sur une version précise.

# ── Stage 1 : Build des assets Vite ──
FROM node:22.23.4-alpine AS vite_builder
WORKDIR /app
COPY package*.json vite.config.* ./
COPY resources ./resources
COPY public ./public
RUN npm ci && npm run build

# ── Stage 2 : Base PHP-FPM (Laravel) ──
FROM php:8.4.27-fpm-alpine AS base
# PHP2Shell (CVE-2026-109618 / CVE-2026-109619) : le build échoue sous 8.4.27
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.27", ">=") ? 0 : 1);'
RUN apk add --no-cache git curl zip unzip libpng-dev libjpeg-turbo-dev freetype-dev icu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql bcmath opcache gd intl pcntl
COPY --from=composer:2.11.2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

# ── Développement local (docker-compose.dev.yml, make dev) : même PHP que la prod ──
# Le dépôt est monté sur /var/www/html ; l'utilisateur est celui de l'hôte (UID/GID du Makefile).
FROM base AS dev
ENV HOME=/tmp
RUN printf 'display_errors = On\nmemory_limit = 512M\n' > /usr/local/etc/php/conf.d/dev.ini
# sockets : exigée par pestphp/pest-plugin-browser (dépendance de dev) pour que `composer install`
# passe dans ce conteneur ; les tests navigateur eux-mêmes tournent dans docker/navigateur/Dockerfile
RUN apk add --no-cache --virtual .entetes-noyau linux-headers \
    && docker-php-ext-install sockets \
    && apk del .entetes-noyau
EXPOSE 8000
# --no-reload : sans lui, `artisan serve` retire à ses processus PHP toute variable d'environnement
# hors de sa liste (ServeCommand::$passthroughVariables) dès qu'un .env existe ; les DB_* et MAIL_*
# de docker-compose.dev.yml disparaîtraient et le site retomberait sur SQLite. Le .env reste relu
# à chaque requête (une clé générée est prise en compte sans redémarrage).
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]

# ── Stage 3 : Image PHP-FPM de production (services app, queue et scheduler) ──
FROM base AS production
RUN echo "expose_php = Off" > /usr/local/etc/php/conf.d/security.ini
COPY . .
COPY --from=vite_builder /app/public/build ./public/build
# @ssr-debut
# Bundle SSR aussi dans l'image PHP : Inertia vérifie sa présence avant d'appeler le service ssr
COPY --from=vite_builder /app/bootstrap/ssr ./bootstrap/ssr
# @ssr-fin
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# ── Stage 4 : Nginx (sert les assets statiques, relaie le PHP au FPM) ──
FROM nginx:1.30.6-alpine AS nginx
RUN mkdir -p /var/www/html/public
COPY docker/nginx/default.prod.conf /etc/nginx/conf.d/default.conf
COPY --from=production /var/www/html/public /var/www/html/public

# @ssr-debut
# ── Stage 5 : Rendu serveur (SSR) : Node seul, avec le bundle autonome (aucun node_modules) ──
FROM node:22.23.4-alpine AS ssr
WORKDIR /app
COPY --from=vite_builder /app/bootstrap/ssr ./bootstrap/ssr
USER node
EXPOSE 13714
CMD ["node", "bootstrap/ssr/ssr.js"]
# @ssr-fin
