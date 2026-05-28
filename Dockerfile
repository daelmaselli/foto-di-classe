FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends sqlite3 libsqlite3-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_sqlite gd \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/apache/low-memory.conf /etc/apache2/conf-available/low-memory.conf
COPY docker/php/logging.ini /usr/local/etc/php/conf.d/zz-logging.ini
COPY docker/php/performance.ini /usr/local/etc/php/conf.d/zz-performance.ini
RUN a2enmod rewrite \
    && a2enconf low-memory

WORKDIR /var/www/html
