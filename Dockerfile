# TRASH-In web (PHP + Apache)
FROM php:8.3-apache

# PDO MySQL driver + mbstring
RUN apt-get update \
 && apt-get install -y --no-install-recommends libonig-dev \
 && docker-php-ext-install pdo_mysql mbstring \
 && rm -rf /var/lib/apt/lists/*

# Block inc/ and database/ in Apache itself (.htaccess is ignored by default in this image),
# trust the reverse proxy's headers for the real client IP / HTTPS, hide version info.
COPY docker/apache.conf /etc/apache2/conf-available/trashin.conf
RUN a2enconf trashin \
 && a2enmod headers remoteip \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && sed -i 's/^expose_php = .*/expose_php = Off/' "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html

# Not needed at runtime
RUN rm -rf docker Dockerfile docker-compose.yml .dockerignore .env.example README.md \
 && rm -f inc/config.php

HEALTHCHECK --interval=30s --timeout=5s --retries=3 \
  CMD curl -fsS http://127.0.0.1/login.php >/dev/null || exit 1

EXPOSE 80
