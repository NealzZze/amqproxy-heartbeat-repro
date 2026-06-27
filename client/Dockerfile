FROM php:8.3-cli

# php-amqplib needs mbstring; unzip/git let composer unpack packages
# (the slim php image has neither the zip extension nor an unzip binary).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev unzip git \
    && docker-php-ext-install -j"$(nproc)" bcmath sockets mbstring \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json ./
RUN composer install --no-interaction --no-progress
COPY consumer.php publisher.php ./
