# iSage PHP 8.4. Rebuild monthly for security updates: isage-dc build --pull app
FROM php:8.4-fpm-bookworm
RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev unzip \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j1 bcmath gd intl opcache pcntl pdo_mysql zip \
 && pecl install redis \
 && docker-php-ext-enable redis
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY isage.ini /usr/local/etc/php/conf.d/zz-isage.ini
COPY isage.conf /usr/local/etc/isage-fpm.conf
CMD ["php-fpm", "-F", "-y", "/usr/local/etc/isage-fpm.conf"]
