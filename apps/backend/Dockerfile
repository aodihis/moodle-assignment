FROM php:8.4-cli

# libpq-dev builds pdo_pgsql; unzip is used by Composer.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# The repository is mounted here by docker-compose.yml, so no source is copied.
WORKDIR /app/apps/backend
