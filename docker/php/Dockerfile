FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    && { \
        echo 'date.timezone = Asia/Tokyo'; \
        echo 'default_charset = "UTF-8"'; \
        echo 'display_errors = Off'; \
        echo 'log_errors = On'; \
    } > /usr/local/etc/php/conf.d/kemoguard.ini

WORKDIR /var/www/html
