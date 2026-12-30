FROM php:8.3-cli

# System deps + PHP extensions required by the WordPress test suite.
# NOTE: no mysql-client needed — the mysqli/pdo_mysql PHP extensions talk to
# the DB directly; the CLI client is only used by the separate db container.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip subversion less libzip-dev zip \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install mysqli pdo_mysql zip opcache

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /test

# PHP test dependencies (phpunit + WP polyfills).
COPY composer.json /test/composer.json
RUN composer install --no-interaction --prefer-dist --no-progress

# Download WordPress core + the matching test library into /test/wp.
COPY setup-tests.sh /test/setup-tests.sh
RUN chmod +x /test/setup-tests.sh && WP_VERSION="${WP_VERSION:-6.7.2}" /test/setup-tests.sh

# PHPUnit config + bootstrap live with the suite (mounted at /test/suite).
COPY phpunit.xml.dist /test/phpunit.xml.dist
COPY bootstrap.php /test/bootstrap.php

CMD ["vendor/bin/phpunit"]