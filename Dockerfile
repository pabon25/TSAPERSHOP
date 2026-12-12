FROM composer:2 AS dependencies

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

FROM php:8.3-apache

ENV SQLITE_PATH=/var/www/html/storage/tsaper-shop.sqlite

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev \
    && docker-php-ext-install pdo_sqlite \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

RUN printf '%s\n' \
    '<Directory "/var/www/html">' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    > /etc/apache2/conf-available/tsaper-shop.conf \
    && a2enconf tsaper-shop

COPY --from=dependencies /app/vendor/ /var/www/html/vendor/
COPY . /var/www/html/

RUN mkdir -p /var/www/html/storage /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads

VOLUME ["/var/www/html/storage", "/var/www/html/uploads"]

EXPOSE 80

CMD ["apache2-foreground"]