# The demo API of Trama. Two images come out of this file:
#   api   what is published and run: PHP, the code, nothing else.
#   dev   the same PHP with Composer, for the check.
ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli-alpine AS base

WORKDIR /app

FROM base AS dev

RUN apk add --no-cache git unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

FROM base AS api

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json ./
COPY src src
RUN composer dump-autoload --no-dev --classmap-authoritative && rm /usr/bin/composer

COPY public public
COPY openapi.yaml ./

# The database is a file inside the container. It starts from the same data
# every time the container starts.
ENV DATABASE_PATH=/tmp/demo.sqlite \
    SESSION_LIFETIME=3600 \
    PHP_CLI_SERVER_WORKERS=4

EXPOSE 4324

USER nobody

# The database is written before the server takes its first request.
CMD ["sh", "-c", "rm -f \"$DATABASE_PATH\" && php -r 'require \"vendor/autoload.php\"; DemoApi\\Database::open((string) getenv(\"DATABASE_PATH\"));' && exec php -S 0.0.0.0:4324 public/index.php"]
