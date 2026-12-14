FROM php:8.4-cli

# libpq-dev builds pdo_pgsql; unzip is used by Composer. PCOV measures test coverage and is off
# unless a command turns it on.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql \
    && pecl install pcov-1.0.12 \
    && docker-php-ext-enable pcov \
    && printf 'pcov.enabled=0\npcov.directory=/app\n' >> /usr/local/etc/php/conf.d/docker-php-ext-pcov.ini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# The repository is mounted here by docker-compose.yml, so no source is copied.
WORKDIR /app/apps/backend
