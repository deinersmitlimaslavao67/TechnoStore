# Etapa 1: Instalar dependencias PHP con Composer (esta etapa NO va a la imagen final)
FROM composer:2.8 AS vendor
WORKDIR /app

# Primero copiamos solo composer.json y composer.lock para aprovechar la caché de capas
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Etapa 2: Imagen final de ejecución (PHP 8.1 + Apache)
FROM php:8.1-apache
WORKDIR /var/www/html

# Instalamos el driver PDO para MySQL (requerido por config.php) y activamos mod_rewrite
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite

# Traemos únicamente las librerías instaladas desde la Etapa 1
COPY --from=vendor /app/vendor ./vendor

# Copiamos el código del backend después de las dependencias
COPY backend ./backend

# Damos permisos de escritura a Apache sobre las carpetas de imágenes subidas
RUN chown -R www-data:www-data /var/www/html/backend/endpoints/img /var/www/html/backend/endpoints/logo

EXPOSE 80
CMD ["apache2-foreground"]