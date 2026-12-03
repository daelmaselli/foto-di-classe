FROM php:8.6-fpm-alpine

# Runtime libs required by compiled extensions.
RUN apk upgrade --no-cache && apk add --no-cache \
    libjpeg-turbo \
    libpng \
    libwebp \
    libwebpdemux \
    libwebpmux \
    oniguruma \
    sqlite-libs

# Build and enable PHP extensions at image build time.
RUN set -eux; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        oniguruma-dev \
        sqlite-dev; \
    docker-php-ext-configure gd --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" gd mbstring pdo_sqlite; \
    apk del .build-deps

# Bundle PHP/FPM runtime configuration into the image.
COPY docker/php/logging.ini /usr/local/etc/php/conf.d/zz-logging.ini
COPY docker/php/performance.ini /usr/local/etc/php/conf.d/zz-performance.ini
COPY docker/php-fpm/zz-pool.conf /usr/local/etc/php-fpm.d/zz-pool.conf

WORKDIR /var/www/html
