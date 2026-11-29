# syntax=docker/dockerfile:1.7
#
# VetorFlex — imagem de produção (ver docs/PRODUCTION-CHECKLIST.md e docs/DEPLOYMENT.md).
#
# Alvos:
#   app  → PHP-FPM com as extensões da aplicação; a mesma imagem roda o worker de filas e o agendador.
#   web  → Nginx com os arquivos públicos compilados, encaminhando o PHP para o serviço `app`.
#
# Segredos nunca entram na imagem: o .env de produção é montado/injetado em tempo de execução.

ARG PHP_VERSION=8.4

# ---------------------------------------------------------------------------------------------------------------------
# Base PHP com extensões (pdo_mysql, redis, gd, intl, bcmath, zip, pcntl, opcache).
FROM php:${PHP_VERSION}-fpm-alpine AS php-base
RUN set -eux; \
    apk add --no-cache icu-libs libzip libpng libjpeg-turbo libwebp freetype fcgi tzdata; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev linux-headers; \
    docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl gd zip pcntl opcache; \
    pecl install redis; \
    docker-php-ext-enable redis; \
    apk del .build-deps; \
    rm -rf /tmp/pear /var/cache/apk/*
ENV TZ=America/Sao_Paulo
COPY docker/php/conf.d/zz-vetorflex.ini /usr/local/etc/php/conf.d/zz-vetorflex.ini
COPY docker/php/php-fpm.d/zz-vetorflex.conf /usr/local/etc/php-fpm.d/zz-vetorflex.conf
WORKDIR /var/www/html

# ---------------------------------------------------------------------------------------------------------------------
# Dependências PHP (sem pacotes de desenvolvimento).
FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

# ---------------------------------------------------------------------------------------------------------------------
# Front-end: o Vite gera as rotas tipadas (Wayfinder) chamando o artisan, por isso usa a base PHP + Node.
FROM php-base AS frontend
RUN apk add --no-cache nodejs npm
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
RUN cp .env.example .env \
    && composer dump-autoload --no-interaction --classmap-authoritative \
    && php artisan key:generate --force --no-interaction \
    && npm ci --no-audit --no-fund \
    && npm run build \
    && rm -f .env

# ---------------------------------------------------------------------------------------------------------------------
# Aplicação (PHP-FPM, worker e agendador).
FROM php-base AS app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=frontend --chown=www-data:www-data /var/www/html/public/build ./public/build
RUN set -eux; \
    composer dump-autoload --no-dev --no-interaction --classmap-authoritative; \
    rm -f /usr/bin/composer .env; \
    rm -rf node_modules tests docker/nginx storage/logs/* bootstrap/cache/*.php; \
    mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; \
    chown -R www-data:www-data storage bootstrap/cache
COPY docker/entrypoint.sh /usr/local/bin/vetorflex-entrypoint
RUN chmod +x /usr/local/bin/vetorflex-entrypoint
USER www-data
EXPOSE 9000
HEALTHCHECK --interval=15s --timeout=5s --retries=5 CMD SCRIPT_NAME=/fpm-ping SCRIPT_FILENAME=/fpm-ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1
ENTRYPOINT ["vetorflex-entrypoint"]
CMD ["php-fpm", "-F"]

# ---------------------------------------------------------------------------------------------------------------------
# Servidor web com os arquivos públicos (o PHP é processado no serviço `app`).
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --retries=5 CMD wget -q -O /dev/null http://127.0.0.1/up || exit 1
