# =============================================================================
# Práctica 4.1 – Imagen de LABORATORIO de la API de pedidos (Laravel 13 + PHP 8.3)
#
#   Construir:  docker build -t is803-api:v1 .
#   Ejecutar:   docker run -d --name api-a -p 8001:8000 --env-file .env.docker -e INSTANCIA=api-a is803-api:v1
#
# Dos etapas: la primera instala las dependencias con Composer; la segunda solo
# copia el resultado, así la imagen final no lleva Composer, git ni unzip.
# =============================================================================

# ---------------------------------------------------------------------------
# Etapa 1: dependencias
# Misma imagen base que la final, para que Composer resuelva los paquetes para
# la plataforma real (PHP 8.3 y sus extensiones).
# ---------------------------------------------------------------------------
FROM php:8.3-cli AS dependencias

# git y unzip los usa Composer para descargar y descomprimir los paquetes.
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*

# Composer se toma de su imagen oficial (versión 2), sin descargar instaladores.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# 1) Solo los manifiestos. Si composer.json y composer.lock no cambian, Docker
#    reutiliza esta capa y no vuelve a descargar los paquetes en cada build.
COPY composer.json composer.lock ./

# --no-dev: solo lo que la API usa en ejecución (sin phpunit, faker, pint...).
# Se respetan las versiones exactas de composer.lock.
# --no-scripts / --no-autoloader: el código de la app todavía no está copiado.
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

# 2) El código del proyecto. .dockerignore deja fuera .env, credenciales,
#    vendor local, la base SQLite, logs, pruebas y documentación.
COPY . .

# Autoloader optimizado y descubrimiento de los paquetes de producción.
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && composer dump-autoload --no-dev --optimize \
 && php artisan package:discover --ansi

# ---------------------------------------------------------------------------
# Etapa 2: imagen final
# ---------------------------------------------------------------------------
FROM php:8.3-cli

# php:8.3-cli ya incluye las extensiones que usa Laravel (mbstring, openssl,
# pdo_sqlite, tokenizer, ctype, xml).
# Práctica 4.3: pdo_pgsql, porque la base de datos es PostgreSQL en su propio
# contenedor. libpq-dev solo se necesita para compilar la extensión y se elimina
# después; libpq5 (la biblioteca cliente) se queda.
# tini: init mínimo que reenvía las señales. Sin él, php corre como PID 1, ignora
# el SIGTERM de "docker stop" y Docker tiene que matarlo a los 10 s (código 137).
RUN apt-get update \
 && apt-get install -y --no-install-recommends tini libpq5 libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && apt-get purge -y --auto-remove libpq-dev \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Código + vendor ya preparados en la etapa 1.
COPY --from=dependencias /app /app

# Carpetas donde Laravel escribe en ejecución. El proceso no corre como root.
RUN chown -R www-data:www-data storage bootstrap/cache

# Valores por defecto NO sensibles. Todo lo demás (APP_KEY, base de datos...)
# llega al EJECUTAR el contenedor con --env-file .env.docker y -e INSTANCIA=...
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    INSTANCIA=sin-nombre

USER www-data

# Puerto en el que escucha la API DENTRO del contenedor. En el equipo anfitrión
# se publica con -p <puerto_anfitrion>:8000 (por ejemplo 8001 y 8002).
EXPOSE 8000

# Docker marca el contenedor como healthy/unhealthy consultando /api/health.
HEALTHCHECK --interval=15s --timeout=3s --start-period=10s --retries=3 \
  CMD php -r "exit(@file_get_contents('http://127.0.0.1:8000/api/health') === false ? 1 : 0);"

# tini es el PID 1 y pasa las señales a todo el grupo de procesos (-g):
# artisan serve y el servidor php -S que este arranca.
ENTRYPOINT ["tini", "-g", "--"]

# Servidor de desarrollo de PHP: válido solo para el LABORATORIO. En producción
# se usaría php-fpm + nginx (o Laravel Octane) detrás de un proxy.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
