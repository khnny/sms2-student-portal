# BCP Student Portal - HostForge / Docker image
FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev \
    && docker-php-ext-install curl pdo pdo_mysql \
    && a2enmod headers rewrite \
    # Honour the .htaccess files that block config/, src/, database/ and storage/
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    # PHP's default upload limit is 2 MB; the portal forwards uploads of up to 15 MB to SMS 2 (same limits as SMS 2)
    && printf '%s\n' 'upload_max_filesize=16M' 'post_max_size=20M' > /usr/local/etc/php/conf.d/uploads.ini \
    # Errors go to the container log, never to visitors (they see errors/page.php)
    && printf '%s\n' 'display_errors=Off' 'display_startup_errors=Off' 'log_errors=On' 'expose_php=Off' 'zend.exception_ignore_args=On' > /usr/local/etc/php/conf.d/errors.ini \
    && rm -rf /var/lib/apt/lists/*

COPY . /var/www/html/
RUN rm -rf /var/www/html/.git /var/www/html/config/local.php \
    && chown -R www-data:www-data /var/www/html/storage

WORKDIR /var/www/html/
ENV PORT=8000
CMD ["sh", "-c", "sed -i \"s/^Listen .*/Listen ${PORT:-8000}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:[0-9]*>/<VirtualHost *:${PORT:-8000}>/\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]
