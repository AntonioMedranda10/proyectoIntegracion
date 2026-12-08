# Práctica 4.1 – Arquitecturas de ejecución y aislamiento

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 · **Guía del grupo 3, tema 4.1**

La API de pedidos (Laravel 13, PHP 8.3) se empaqueta en una imagen Docker. Con la misma imagen se arrancan dos contenedores que publican puertos distintos en el equipo anfitrión. Al detener uno, el otro sigue respondiendo: cada contenedor es un proceso aislado, con su propio sistema de archivos, su propio nombre de host y su propia red.

## Endpoint de salud

`GET /api/health` es público y no usa la base de datos. Devuelve **200** con este cuerpo:

```json
{
  "status": "ok",
  "servicio": "API de pedidos IS-803",
  "instancia": "api-a",
  "host": "3f2a9c1b7d4e",
  "entorno": "production",
  "hora": "2026-12-07T20:05:00-05:00"
}
```

Dos campos sirven para distinguir las instancias:

- `instancia` sale de la variable de entorno `INSTANCIA`, que se pasa con `-e` al arrancar cada contenedor.
- `host` es el nombre de host del proceso. Dentro de Docker es el id corto del contenedor.

## Archivos

| Archivo | Para qué sirve |
|---|---|
| `Dockerfile` | Imagen en dos etapas basada en `php:8.3-cli`. La primera instala las dependencias con `composer install --no-dev`; la segunda solo copia el resultado. |
| `.dockerignore` | Deja fuera del contexto de construcción `.env*`, las credenciales, `vendor/`, la base SQLite, los logs, las pruebas y la documentación. |
| `.env.docker.example` | Plantilla de las variables de los contenedores, sin secretos. |
| `.env.docker` | Copia real con la `APP_KEY`. No se versiona (`.gitignore`) y no entra a la imagen. |
| `app/Http/Controllers/Api/HealthController.php` | El endpoint `/api/health`. |

## Decisiones

- **Dependencias:** se instalan *dentro* de la imagen con `composer install --no-dev` y las versiones exactas de `composer.lock`. Primero se copian solo `composer.json` y `composer.lock`, para que Docker reutilice esa capa mientras las dependencias no cambien. La carpeta `vendor/` local no se copia.
- **Puerto:** la API escucha en el **8000** dentro del contenedor (`EXPOSE 8000`). En el anfitrión cada contenedor se publica en un puerto distinto con `-p 8001:8000` y `-p 8002:8000`.
- **Variables de entorno:** no hay ningún `.env` en la imagen. Las variables llegan al **ejecutar** el contenedor: `--env-file .env.docker` para las comunes y `-e INSTANCIA=...` para la que cambia en cada uno. El Dockerfile solo fija valores por defecto que no son sensibles (`APP_ENV`, `APP_DEBUG`, `LOG_CHANNEL`).
- **Servidor:** `php artisan serve` es solo un servidor de laboratorio. En producción se usaría php-fpm con nginx, o Laravel Octane, detrás de un proxy.
- **Seguridad:** el proceso corre como `www-data`, no como root. `HEALTHCHECK` consulta `/api/health` y Docker marca el contenedor como `healthy`.
- **Persistencia:** lo que se escribe dentro de un contenedor se pierde al eliminarlo y no lo ve el otro. Los datos reales irían en un volumen o en un contenedor de base de datos aparte.

## Comandos

En PowerShell hay que usar `curl.exe`, porque `curl` es un alias de `Invoke-WebRequest`.

```powershell
# 0. Fuera de Docker
php artisan serve --port=8088
curl.exe -i http://localhost:8088/api/health

# 1. Variables (una sola vez): copiar la plantilla y generar una clave propia para Docker
copy .env.docker.example .env.docker
php artisan key:generate --show        # pegar el valor en APP_KEY de .env.docker

# 2. Imagen
docker build -t is803-api:v1 .
docker images is803-api

# 3. Dos contenedores de la misma imagen, en puertos distintos del anfitrión
docker run -d --name api-a -p 8001:8000 --env-file .env.docker -e INSTANCIA=api-a is803-api:v1
docker run -d --name api-b -p 8002:8000 --env-file .env.docker -e INSTANCIA=api-b is803-api:v1
docker ps

# 4. Los dos responden
curl.exe -i http://localhost:8001/api/health
curl.exe -i http://localhost:8002/api/health

# 5. Detener uno y volver a consultar
docker stop api-a
curl.exe -i http://localhost:8001/api/health     # falla: no hay proceso escuchando
curl.exe -i http://localhost:8002/api/health     # sigue respondiendo 200
docker ps -a

# 6. Reiniciar y limpiar
docker start api-a
docker rm -f api-a api-b
```

## Comprobaciones adicionales

```powershell
# No hay .env, base de datos ni vendor local dentro de la imagen
docker run --rm is803-api:v1 sh -c "ls -a /app; ls /app/database"

# Sistemas de archivos separados: lo que se crea en api-a no existe en api-b
docker exec api-a sh -c "echo hola > /tmp/marca.txt; ls /tmp"
docker exec api-b ls /tmp/marca.txt
```
