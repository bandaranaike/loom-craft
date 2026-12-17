FROM node:22-bookworm-slim AS node

FROM php:8.4-cli-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        chromium \
        curl \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libzip-dev \
        libxml2-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath curl dom exif gd intl mbstring pdo_mysql pcntl simplexml xml xmlreader xmlwriter zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/corepack /usr/local/lib/node_modules/corepack
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN ln -s /usr/local/lib/node_modules/corepack/dist/corepack.js /usr/local/bin/corepack

WORKDIR /var/www/html

FROM php-base AS build

ENV PUPPETEER_SKIP_DOWNLOAD=true

COPY composer.json ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-security-blocking \
    --no-scripts

COPY package.json pnpm-workspace.yaml ./
COPY . .

RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && corepack enable \
    && pnpm install \
    && pnpm run build

FROM node AS production-node

WORKDIR /var/www/html

ENV PUPPETEER_SKIP_DOWNLOAD=true

COPY package.json pnpm-workspace.yaml ./
RUN corepack enable \
    && pnpm install --prod

FROM php-base AS app

ENV APP_ENV=local \
    PUPPETEER_SKIP_DOWNLOAD=true \
    BROWSERSHOT_CHROME_PATH=/usr/bin/chromium \
    BROWSERSHOT_NODE_BINARY=/usr/local/bin/node \
    BROWSERSHOT_NO_SANDBOX=true \
    BROWSERSHOT_NODE_MODULE_PATH=/var/www/html/node_modules \
    COREPACK_HOME=/tmp/corepack \
    XDG_CACHE_HOME=/tmp/.cache

COPY --chown=www-data:www-data . .
COPY --from=build --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=build --chown=www-data:www-data /var/www/html/public/build ./public/build
COPY --from=production-node --chown=www-data:www-data /var/www/html/node_modules ./node_modules
COPY --chown=www-data:www-data docker/entrypoint.sh /usr/local/bin/loom-craft-entrypoint

RUN chmod +x /usr/local/bin/loom-craft-entrypoint \
    && mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && corepack enable

USER www-data

EXPOSE 8000

ENTRYPOINT ["loom-craft-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
