FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    unzip \
    curl \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo_mysql mysqli gd zip

RUN a2enmod rewrite headers \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html

# Limiti upload welcome media (video fino a 250 MB)
RUN printf '%s\n' \
    'upload_max_filesize = 260M' \
    'post_max_size = 260M' \
    'memory_limit = 512M' \
    'max_execution_time = 300' \
    'max_input_time = 300' \
    > /usr/local/etc/php/conf.d/hostiq-uploads.ini

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

EXPOSE 80
