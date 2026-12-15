# Local development image: PHP 8.1 (what this Laravel 9 app targets) with MySQL support.
FROM php:8.1-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libpng-dev \
    && docker-php-ext-install pdo_mysql zip gd \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_HOME=/tmp/composer \
    HOME=/tmp

WORKDIR /app
CMD ["sh", "docker/start.sh"]
