# Immagine di sviluppo: stesse estensioni dell'hosting di produzione (§3),
# senza Imagick, APCu o Redis.
FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip \
        libjpeg62-turbo-dev libpng-dev libwebp-dev libavif-dev libfreetype6-dev \
        libicu-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd intl zip exif opcache \
    && rm -rf /var/lib/apt/lists/*

# Stessi moduli Apache della produzione (§3): mod_rewrite e mod_expires; mod_headers assente
# (gli header si impostano da PHP), quindi disattivato anche qui per non nascondere errori.
RUN a2enmod rewrite expires && (a2dismod -f headers || true)

# Porta 8081: l'app servita in una sottocartella (vedi vhost.conf)
RUN echo "Listen 8081" >> /etc/apache2/ports.conf \
    && mkdir -p /var/www/subroot/sottocartella \
    && ln -s /var/www/html/api/public /var/www/subroot/sottocartella/cms

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY php.ini /usr/local/etc/php/conf.d/zz-mycms.ini
COPY vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
