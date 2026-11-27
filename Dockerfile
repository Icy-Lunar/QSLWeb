FROM php:8.5.13-apache-bookworm

RUN apt-get update \
    && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod headers rewrite expires

COPY docker/apache.conf /etc/apache2/conf-available/qsl-security.conf
COPY docker/php-security.ini /usr/local/etc/php/conf.d/zz-qsl-security.ini
RUN a2enconf qsl-security

ENV QSL_APP_ROOT=/opt/qsl

WORKDIR /opt/qsl
COPY app/ /opt/qsl/app/
COPY config/ /opt/qsl/config/
RUN mkdir -p /opt/qsl/storage \
    && chown -R www-data:www-data /opt/qsl/storage

COPY index.php exchange.php scan.php track.php favicon.ico /var/www/html/
COPY admin/ /var/www/html/admin/
COPY api/ /var/www/html/api/
COPY assets/ /var/www/html/assets/
COPY .htaccess /var/www/html/.htaccess

WORKDIR /var/www/html

