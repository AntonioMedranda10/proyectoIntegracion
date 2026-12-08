# Prácticas individuales IS-803 – API de pedidos (Laravel)

> **Práctica 4.4 – Estabilidad operativa y observabilidad** (rama `practica-observabilidad-antonio-medranda`): `/api/health` (vida) y `/api/ready` (PostgreSQL, 200/503), `X-Correlation-ID` registrado en el proxy y en cada instancia, y NGINX repartiendo entre `api-a:8001` y `api-b:8002` con caída y recuperación de una instancia (`observabilidad/`). Detalles en [OBSERVABILIDAD.md](OBSERVABILIDAD.md).

> **Práctica 4.3 – Configuraciones y aprovisionamiento de entornos** (rama `practica-entornos-antonio-medranda`): arquitectura de cinco nodos con Docker Compose (`entorno/`): cliente, proxy inverso NGINX, backend Laravel, PostgreSQL y servidor de archivos. Solo el proxy publica un puerto (`127.0.0.1:8080`); la base de datos no es accesible desde el cliente. `entorno/comprobar.ps1` ejecuta las comprobaciones. Detalles en [ENTORNO.md](ENTORNO.md).

> **Práctica 4.2 – Despliegue y automatización de flujos** (rama `practica-ci-antonio-medranda`): GitHub Actions (`.github/workflows/ci.yml`) instala las dependencias, valida la sintaxis y ejecuta las 47 pruebas, incluida la de `/api/health`, en cada `push` y `pull_request`. El documento incluye el fallo controlado (rojo) y su corrección (verde). Detalles en [CI.md](CI.md).

> **Práctica 4.1 – Arquitecturas de ejecución y aislamiento** (rama `practica-docker-antonio-medranda`): la API se empaqueta en una imagen Docker (`Dockerfile` en dos etapas sobre `php:8.3-cli`, `.dockerignore` sin `.env` ni credenciales). Con esa imagen se arrancan dos contenedores en los puertos 8001 y 8002 y se consulta `GET /api/health` en cada uno. Comandos, decisiones y prueba de aislamiento en [DOCKER.md](DOCKER.md).

> **Práctica 3.4 – Arquitecturas reactivas y de eventos** (rama `practica-eventos-antonio-medranda`): al guardar una solicitud se emite el evento `SolicitudCreada`, y dos listeners en cola (`RegistrarAuditoria` y `NotificarResponsable`) reaccionan a él. Cada evento se sigue con su identificador de correlación. Flujo, prueba del orden "guardar y luego emitir" y ejecución en [EVENTOS.md](EVENTOS.md). Pruebas: `tests/Feature/EventosSolicitudTest.php` y `postman/Practica_Eventos_Solicitudes.postman_collection.json`.

> **Práctica 3.2 – Patrones de enrutamiento y distribución lógica** (rama `practica-enrutamiento-antonio-medranda`): canal de eventos de pedido con **Message Filter** y **Content-Based Router** que entregan cada mensaje a una cola de Laravel distinta (inventario, facturación, notificaciones) o a `no_enrutables`. Contrato, tabla de reglas y ejecución en [ENRUTAMIENTO.md](ENRUTAMIENTO.md). Pruebas: `tests/Feature/EnrutamientoTest.php` y `postman/Practica_Enrutamiento_Mensajes.postman_collection.json`.

> **Práctica 2.4 – Seguridad de la información en tránsito** (rama `practica-seguridad-antonio-medranda`): autenticación con Laravel Sanctum, autorización con `PedidoPolicy`, límite de intentos de login y gestión de credenciales por variables de entorno. Matriz de acceso, variables y HTTPS/TLS en [SEGURIDAD.md](SEGURIDAD.md). Pruebas: `tests/Feature/SeguridadTest.php` y `postman/Practica_Seguridad_Pedidos.postman_collection.json`.
>
> Desde esta práctica **todas las rutas de pedidos exigen token**. Antes de `migrate:fresh --seed`, define `DEMO_USER_PASSWORD` en tu `.env`. Usuarios ficticios: `cliente.web@demo.test`, `cliente.movil@demo.test` (rol cliente) y `admin@demo.test` (rol admin).

# Práctica 2.2 – DTO y contratos de intercambio JSON

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 Integración e Implementación de Software · **Tema 2.2**

Módulo individual del proyecto de aula (e-commerce). Implementa en Laravel el proceso **"Registrar un pedido"**, con su contrato JSON, validación, deserialización a DTO y serialización con API Resources. El contrato completo está en [CONTRATO.md](CONTRATO.md).

## Flujo

```
Cliente web / móvil ──JSON──► POST /api/pedidos
   ContratoJson (middleware)     → rechaza JSON mal formado (400)
   RegistrarPedidoRequest        → valida campos y tipos (422 si falla)
   PedidoDTO                     → deserializa a objeto tipado
   RegistrarPedidoService        → regla de negocio + transacción (SQLite)
   PedidoResource                → serializa al JSON del contrato
Cliente ◄──JSON (201)──
```

| Archivo | Rol |
|---|---|
| `routes/api.php` | Rutas `POST /api/pedidos` y `GET /api/pedidos/{id}` |
| `app/Http/Requests/RegistrarPedidoRequest.php` | Contrato de solicitud: reglas de validación |
| `app/DTO/PedidoDTO.php`, `ItemPedidoDTO.php` | Deserialización a objetos con tipos |
| `app/Services/RegistrarPedidoService.php` | Precios desde la base, stock y transacción |
| `app/Http/Resources/PedidoResource.php` | Contrato de respuesta: serialización |
| `app/Http/Middleware/ContratoJson.php` | JSON mal formado → 400 y salida UTF-8 legible |
| `tests/Feature/RegistrarPedidoTest.php` | 8 pruebas automáticas del contrato |
| `postman/Practica_DTO_Pedidos.postman_collection.json` | Pruebas P1–P3 y adicionales |

## Cómo ejecutarlo

Requisitos: PHP 8.3+ con la extensión `pdo_sqlite`, y Composer.

```bash
cd practica-dto-antonio-medranda
composer install
cp .env.example .env          # en Windows: copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed   # crea la base SQLite con datos ficticios
php artisan serve --port=8088
```

La API queda en `http://127.0.0.1:8088/api`.

**Pruebas automáticas:** `php artisan test`

**Pruebas en Postman:** importar `postman/Practica_DTO_Pedidos.postman_collection.json` y ejecutar en orden. Para repetirlas desde cero: `php artisan migrate:fresh --seed`.

## Datos de prueba (ficticios)

| id | Usuario | | id | Producto | Precio | Stock |
|---|---|---|---|---|---|---|
| 1 | Cliente Web Demo | | 1 | Audífonos Bluetooth | 59.90 | 15 |
| 2 | Cliente Móvil Demo | | 2 | Mouse inalámbrico | 18.50 | 30 |
| | | | 3 | Teclado mecánico | 45.99 | 10 |
| | | | 4 | Cargador USB-C 65W | 24.00 | 3 |
