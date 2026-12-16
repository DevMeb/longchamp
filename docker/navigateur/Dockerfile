# Image des tests navigateur (Pest browser + Playwright) : `make browser`. Jamais déployée.
# Pest lance `playwright run-server` dans le même conteneur que PHP : il faut donc PHP, Node et
# Chromium ensemble, en glibc (Playwright ne fournit pas de navigateurs pour Alpine/musl).
# Même PHP que la prod (8.4.27, garde PHP2Shell), même Node que le builder de prod.

FROM node:22.23.4-bookworm-slim AS node

FROM php:8.4.27-cli-bookworm
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.27", ">=") ? 0 : 1);'
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql bcmath gd intl pcntl sockets exif \
    && rm -rf /var/lib/apt/lists/*

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Doit être la version exacte de `playwright` dans package.json (make browser le vérifie).
# 1.63.0 : à partir des versions suivantes, `playwright run-server` s'arrête quand son entrée
# standard se ferme, ce que fait Pest (correctif proposé : pestphp/pest-plugin-browser PR #348).
ARG PLAYWRIGHT_VERSION=1.63.0
ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright HOME=/tmp PLAYWRIGHT_VERSION=${PLAYWRIGHT_VERSION}
RUN npx -y playwright@${PLAYWRIGHT_VERSION} install --with-deps chromium \
    && chmod -R a+rX /ms-playwright

COPY --from=composer:2.11.2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
