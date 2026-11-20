# Obraz aplikacji webowej. Etapy: base (wspólny), dev (WSL: Xdebug, pakiety dev), prod (test/produkcja).
# Wybór etapu: WEB_TARGET w .env (docker-compose.yml). Kod aplikacji jest zawsze podmontowany z web/app.

# Dokładna wersja PHP: zmiana tagu przebudowuje obraz przy wdrożeniu (deploy.sh) i wymusza pobranie nowego obrazu
FROM php:8.4.28-apache AS base

# git: synchronizacja repozytoriów GUI-Generic (app:sources:sync); libicu-dev: rozszerzenie intl (tłumaczenia ICU)
RUN apt-get update && apt-get install -y libzip-dev unzip curl libpng-dev libjpeg-dev libfreetype6-dev libicu-dev \
    git postfix less htop mc nano net-tools telnet

RUN docker-php-ext-install mysqli && docker-php-ext-enable mysqli \
    && docker-php-ext-install pdo_mysql && docker-php-ext-enable pdo_mysql \
    && docker-php-ext-install zip && docker-php-ext-enable zip \
    && docker-php-ext-install intl && docker-php-ext-enable intl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install gd && docker-php-ext-enable gd \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN printf "<VirtualHost *:80> \n\
    DocumentRoot /var/www/html/public \n\
    <Directory /var/www/html/public> \n\
        Options Indexes FollowSymLinks \n\
        AllowOverride All \n\
        Require all granted \n\
    </Directory> \n\
</VirtualHost>" > /etc/apache2/sites-available/000-default.conf

RUN a2enmod rewrite

COPY ./php/ggb.ini /usr/local/etc/php/conf.d/zz-ggb.ini

# Klient Dockera dla usługi scheduler (polecenia w kontenerze arduino_cli); gniazdo Dockera ma tylko scheduler
COPY --from=docker:27-cli /usr/local/bin/docker /usr/local/bin/docker

WORKDIR /var/www/html

RUN apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

EXPOSE 80


FROM base AS dev

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && pecl install xdebug && docker-php-ext-enable xdebug \
    && rm -rf /tmp/pear

COPY ./xdebug.ini /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini
COPY ./update_xdebug_ip.sh /usr/local/bin/update_xdebug_ip.sh
RUN chmod +x /usr/local/bin/update_xdebug_ip.sh

CMD sh -c "/usr/local/bin/update_xdebug_ip.sh && cd /var/www/html && composer install && mkdir -p var/cache var/log && chmod -R 777 var/ && apache2-foreground"


FROM base AS prod

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Composer bez pakietów deweloperskich — także przy composer install uruchamianym przez deploy.sh
ENV COMPOSER_NO_DEV=1

CMD sh -c "cd /var/www/html && composer install --no-interaction --no-progress && mkdir -p var/cache var/log && chmod -R 777 var/ && apache2-foreground"
