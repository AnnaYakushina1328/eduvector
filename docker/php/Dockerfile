FROM composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f
RUN if ! php -m | grep -qi '^pdo_mysql$'; then docker-php-ext-install pdo_mysql; fi
RUN apk add --no-cache icu-dev && docker-php-ext-install intl
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
ENTRYPOINT []
