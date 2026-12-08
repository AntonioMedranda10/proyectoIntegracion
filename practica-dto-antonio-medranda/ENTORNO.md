# Práctica 4.3 – Configuraciones y aprovisionamiento de entornos

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 · **Guía del grupo 5, tema 4.3**

Simulación con Docker Compose de la arquitectura de cinco nodos del proyecto. Un proxy inverso NGINX es el único punto de entrada. El backend Laravel, PostgreSQL y el servidor de archivos solo existen en una red interna. Todo está en la carpeta [`entorno/`](entorno/).

![Diagrama del entorno](docs/diagrama_entorno.png)

## Nodos, IP y puertos

| Nodo | Servicio | Imagen | IP | Puerto | Publicado en el equipo |
|---|---|---|---|---|---|
| L1 | `proxy`, proxy inverso | `nginx:1.27-alpine` | 172.28.10.11 y 172.28.20.11 | 8080 | **Sí, solo `127.0.0.1:8080`** |
| L2 | `cliente`, frontend o navegador | `alpine:3.20` + curl + nc | 172.28.10.12 | – | No |
| L3 | `backend`, API Laravel | `is803-api:entorno` (Dockerfile de la 4.1 + `pdo_pgsql`) | 172.28.20.13 | 8000 | No |
| L4 | `postgres`, base de datos | `postgres:16-alpine` | 172.28.20.14 | 5432 | No |
| L5 | `archivos`, servidor de archivos | `nginx:1.27-alpine` (solo lectura) | 172.28.20.15 | 80 | No |

- `red_publica` (172.28.10.0/24) une al cliente con el proxy.
- `red_interna` (172.28.20.0/24) tiene `internal: true`, así que no tiene salida a internet ni puertos publicados. El proxy es el único nodo que está en las dos redes.

**Ruta de una solicitud:**
1. cliente → `proxy:8080/api/health` (el proxy añade `X-Request-ID`)
2. → `backend:8000` (Laravel)
3. → `postgres:5432` (`select 1`)
4. → `200 {"status":"ok","base_datos":"ok","motor_bd":"pgsql"}`

**Dependencia crítica:** PostgreSQL. Si no responde, `/api/health` devuelve `503` con `"status":"degradado"`, y Docker marca el backend como no sano.

## Variables

| Variable | Dónde se usa | Origen |
|---|---|---|
| `APP_KEY` | L3 | `entorno/.env` (no se versiona) |
| `POSTGRES_DB`, `POSTGRES_USER` | L4, y L3 como `DB_DATABASE` y `DB_USERNAME` | `entorno/.env` |
| `POSTGRES_PASSWORD` | L4, y L3 como `DB_PASSWORD` | `entorno/.env`: aleatoria, nunca se muestra |
| `DB_CONNECTION=pgsql`, `DB_HOST=postgres`, `DB_PORT=5432`, `INSTANCIA=backend-l3` | L3 | `docker-compose.yml`, sin valores sensibles |

La plantilla es [`entorno/.env.example`](entorno/.env.example). El `.env` real lo excluyen `.gitignore` (regla `.env`) y `.dockerignore` (carpeta `entorno/`).

## Cómo levantarlo y comprobarlo

```powershell
cd practica-dto-antonio-medranda/entorno
copy .env.example .env      # completar APP_KEY (php artisan key:generate --show) y POSTGRES_PASSWORD
docker compose config --quiet          # valida el archivo sin imprimir las variables
docker compose up -d --build           # construye L2 y L3, y arranca los 5 nodos
powershell -ExecutionPolicy Bypass -File .\comprobar.ps1          # resultado normal
powershell -ExecutionPolicy Bypass -File .\comprobar.ps1 -Fallos  # casos de fallo
docker compose down                    # detener; agregar -v para borrar también los datos de PostgreSQL
```

`comprobar.ps1` muestra cada comando, su salida y si el resultado es el esperado:

| # | Comprobación | Esperado |
|---|---|---|
| 1 | `docker compose ps` | 5 servicios; el único puerto publicado es `127.0.0.1:8080` |
| 2 | Desde el proxy: `wget -qO- http://backend:8000/api/health` | `base_datos: ok`, `motor_bd: pgsql` |
| 3 | `nginx -t` y `nginx -s reload` | `test is successful` |
| 4 | Desde el equipo: `curl.exe -i http://localhost:8080/api/health` | 200, con `X-Request-ID` y sin `X-Powered-By` |
| 5 | Desde el cliente, por el proxy: `/api/health`, `/archivos/...` y `/api/pedidos` sin token | 200, 200 y 401 |
| 6 | Desde el cliente: `nc postgres 5432`, `nc 172.28.20.14 5432` y `curl 172.28.20.13:8000` | Fallan: el cliente no tiene ruta a la red interna |
| 6 | `DELETE /archivos/...` y `docker compose port postgres 5432` | 403, y `:0` (puerto no publicado) |
| F1 | `nginx -t` con un `;` borrado en `proxy.conf` | `test failed` con archivo y línea; el proxy sigue con la configuración anterior |
| F2 | `docker compose stop backend` | El proxy responde 504; al volver el backend, 200 |
| F3 | `docker compose stop postgres` | 503 `degradado`; al volver la base, 200 |

En el equipo, los puertos 5432 y 8000 los ocupan otros servicios que no son de este entorno. Por eso la restricción de la base de datos se comprueba desde el cliente y con `docker compose port`.

## Cambios en la API para esta práctica

- `HealthController` comprueba la base de datos y responde 503 si no hay conexión. Nunca incluye en la respuesta el mensaje de error ni datos de conexión.
- `bootstrap/app.php`: `redirectGuestsTo(null)`. Antes, una petición sin token y sin `Accept: application/json` (curl, navegador) daba 500 en lugar de 401.
- `Dockerfile`: `pdo_pgsql` en lugar de `pdo_mysql`.
- Pruebas: `HealthTest` (5) y `SeguridadTest` (nueva prueba sin cabecera `Accept`). `php artisan test` da 50 pruebas superadas.
