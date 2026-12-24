# Imagem de desenvolvimento e teste. VARIANTE: apache, fpm ou cli.
ARG PHP_VERSION=8.3
ARG VARIANTE=cli
FROM php:${PHP_VERSION}-${VARIANTE}

RUN apt-get update \
  && apt-get install -y --no-install-recommends libpng-dev libjpeg-dev libwebp-dev libzip-dev unzip git libonig-dev \
  && docker-php-ext-configure gd --with-jpeg --with-webp \
  && docker-php-ext-install -j"$(nproc)" pdo_mysql gd zip pcntl \
  && (php -m | grep -qi 'zend opcache' || docker-php-ext-install opcache) \
  && (php -m | grep -qi mbstring || docker-php-ext-install mbstring) \
  && rm -rf /var/lib/apt/lists/* \
  && if command -v a2enmod >/dev/null; then a2enmod rewrite headers expires; fi

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/agentpress.ini
COPY apache.conf /etc/apache2/sites-available/000-default.conf
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/composer-cache
WORKDIR /app
