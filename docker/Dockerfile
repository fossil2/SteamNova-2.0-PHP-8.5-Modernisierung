FROM php:8.5-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j1 \
        pdo_mysql \
        mysqli \
        gd \
        bcmath \
        zip \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*
