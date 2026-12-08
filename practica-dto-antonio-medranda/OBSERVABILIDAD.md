# Práctica 4.4 – Estabilidad operativa y observabilidad

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 · **Guías de los grupos 6 y 7, tema 4.4**

![Diagrama](docs/diagrama_observabilidad.png)

## Qué se implementó

| Pieza | Archivo | Para qué |
|---|---|---|
| `GET /api/health` | `app/Http/Controllers/Api/HealthController.php` | **Vida**: 200 mientras el proceso responda. No consulta la base de datos |
| `GET /api/ready` | `app/Http/Controllers/Api/ReadyController.php` | **Disponibilidad**: `select 1` en PostgreSQL. Devuelve 200 si funciona y 503 si no, sin datos internos |
| `X-Correlation-ID` + registro | `app/Http/Middleware/CorrelacionSolicitud.php`, canal `observabilidad` | Una línea por solicitud: `correlation_id`, instante, instancia, método, ruta, código, resultado y duración. Sin cabeceras, cuerpo ni tokens |
| Balanceo | `observabilidad/nginx/balanceo.conf` | `upstream` con `api-a:8001` y `api-b:8002`, `zone` compartida, `max_fails=1`, `fail_timeout=10s` y reintento limitado |
| Entorno | `observabilidad/docker-compose.yml` | proxy, cliente, `api-a`, `api-b` y PostgreSQL. Solo se publica `127.0.0.1:8080` |
| Comprobaciones | `observabilidad/comprobar.ps1` | `-Parte BaseDatos` (grupo 6) y `-Parte Instancias` (grupo 7) |

## Cómo reproducirlo

```powershell
cd practica-dto-antonio-medranda/observabilidad
copy .env.example .env     # completar APP_KEY (php artisan key:generate --show) y POSTGRES_PASSWORD
docker compose up -d --build
powershell -ExecutionPolicy Bypass -File .\comprobar.ps1 -Parte BaseDatos
powershell -ExecutionPolicy Bypass -File .\comprobar.ps1 -Parte Instancias
docker compose down        # -v para borrar también los datos
```

## Resultados

**Grupo 6.** Tres llamadas a cada endpoint en cada momento:

| Momento | `/api/health` | `/api/ready` | Acción que correspondería |
|---|---|---|---|
| Antes (PostgreSQL activo) | 200 | 200, `base_datos: ok` | Ninguna |
| Durante (PostgreSQL detenido) | **200** | **503**, `sin conexión` | Alertar por la base de datos y sacar las instancias del balanceo. **No** reiniciar la API, porque su proceso está sano |
| Después (PostgreSQL restaurado) | 200 | 200 | Cerrar la alerta y comprobar que no quedaron operaciones a medias |

La misma solicitud (`obs-durante-ready-1`) aparece en el log del proxy (`upstream=…:8002 upstream_status=503`) y en dos líneas de `api-b`: el aviso de `ready` y la línea `solicitud`, con el código y la duración.

**Grupo 7.**

| Escenario | HTTP | Respondió | Tiempo | Pérdida o degradación | Medida |
|---|---|---|---|---|---|
| Dos instancias, 10 GET | 200 | `api-a` 5, `api-b` 5 | ~0,02 s | – | – |
| `api-a` detenida, primera solicitud | 200 | `api-a` → `api-b` (`upstream_status=504, 200`) | ~1,06 s | +1 s por `proxy_connect_timeout`; ninguna pérdida | Reintento en la otra instancia |
| `api-a` apartada (`fail_timeout`) | 200 | `api-b` | ~0,02 s | Capacidad a la mitad | Restaurar `api-a` |
| NGINX vuelve a probar `api-a` | 200 | `api-a` → `api-b` | ~1,01 s | +1 s en una solicitud cada 10 s | Detectar la caída con health activo o quitar la instancia del upstream |
| `api-a` restaurada, 10 GET | 200 | `api-a` 4, `api-b` 6 | ~0,02 s | – | NGINX le devuelve el peso de forma gradual |

## Hallazgos

- **Sin `zone` en el `upstream`, casi todo iba a `api-a`.** Cada proceso worker de NGINX llevaba su propio turno y sus propios fallos. Con `zone api_cluster 64k` el reparto quedó en 5 y 5.
- **Un POST también se reintentó.** La conexión con `api-a` falló antes de enviarlo, así que pasarlo a `api-b` no duplica nada. NGINX no repite un POST que ya llegó a la instancia (salvo con `non_idempotent`). Si la instancia lo recibe y se cae a mitad, el cliente recibe un 502 o 504 y no sabe si la operación se hizo. Por eso un reintento manual necesita una clave de idempotencia.
- **El registro de solicitudes no debe tumbar la API.** El middleware ignora un fallo al escribir el log. Una prueba que reemplaza el log (`Log::spy`) lo hizo evidente.
- **`/api/health` dejó de consultar la base (en la 4.3 sí lo hacía).** El healthcheck de Docker usa health, así que una caída de PostgreSQL no hace que Docker reinicie las instancias. La caída de la base la informa `/api/ready`.

Pruebas: `php artisan test` da 55 pruebas superadas, incluidas `HealthTest` y `ObservabilidadTest`.
