# Práctica 3.2 – Patrones de enrutamiento y distribución lógica

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 · **Tema 3.2** · Rama `practica-enrutamiento-antonio-medranda`

Se reutiliza la API de pedidos de las prácticas 2.2 (DTO y contrato) y 2.4 (Sanctum y roles). Se agrega un **canal de eventos de pedido** con un **Message Filter** y un **Content-Based Router** que entregan cada mensaje a la cola de un consumidor distinto.

> **Tipo de entrega:** colas reales de Laravel (`QUEUE_CONNECTION=database`, tabla `jobs`), cada una atendida por su propio worker (`php artisan queue:work --queue=<cola>`). **No se usa un broker externo** como RabbitMQ: no hay exchange ni routing keys; el papel de la routing key lo cumple el nombre de la cola que elige el enrutador.

## Flujo

```
Productor (servicio interno / administrador, token Sanctum)
   │  POST /api/mensajes
   ▼
1. Validación del contrato (MensajePedidoRequest) ── falta un campo ──► 422 (no sigue)
   ▼
2. Message Filter (FiltroDeMensajes) ────────────── no cumple F1/F2 ──► "filtrado" (200, bitácora)
   ▼
3. Content-Based Router (EnrutadorPorContenido) por el campo "tipo"
   ├─ pedido.creado    ──► cola inventario      ──► ConsumidorInventario
   ├─ pedido.pagado    ──► cola facturacion     ──► ConsumidorFacturacion
   ├─ pedido.cancelado ──► cola notificaciones  ──► ConsumidorNotificaciones
   └─ otro tipo        ──► no_enrutables (tabla de revisión, 202)
```

Si la escritura en la cola falla, la respuesta es **503 `fallo_transporte`**: un problema técnico, distinto de un rechazo por regla de negocio.

## Contrato del mensaje

```json
{
  "id": "evt-1001",
  "tipo": "pedido.creado",
  "prioridad": "alta",
  "estado": "activo",
  "correlation_id": "clase-32",
  "datos": { "pedido_id": 1, "total": 138.30 }
}
```

| Campo | Tipo | Obligatorio | Regla |
|---|---|---|---|
| `id` | texto | sí | máx. 50; identifica el mensaje |
| `tipo` | texto | sí | máx. 60; **no** se limita a una lista (un tipo desconocido es válido y va a `no_enrutables`) |
| `prioridad` | texto | sí | `alta`, `media` o `baja` |
| `estado` | texto | sí | `activo` o `anulado` |
| `correlation_id` | texto | no | letras, números, `.`, `_`, `-` (máx. 100). Si falta, se genera un UUID; se devuelve en `X-Correlation-ID` |
| `datos.pedido_id` | entero | sí | debe existir en `pedidos` |
| `datos.total` | número | sí | el filtro exige que sea mayor que 0 |

## Tabla de reglas

| # | Condición | Destino | Justificación |
|---|---|---|---|
| R1 | `tipo = pedido.creado` | cola `inventario` | Al crearse un pedido, inventario confirma la reserva de stock |
| R2 | `tipo = pedido.pagado` | cola `facturacion` | Un pago confirmado genera el comprobante y marca el pedido como pagado |
| R3 | `tipo = pedido.cancelado` | cola `notificaciones` | El cliente debe ser avisado de la cancelación |
| R4 | cualquier otro `tipo` | `no_enrutables` | No se descarta en silencio: se guarda completo para revisión |
| F1 | `estado ≠ activo` | ninguno (filtrado) | El productor anuló el mensaje; procesarlo sería un tratamiento incorrecto |
| F2 | `datos.total ≤ 0` | ninguno (filtrado) | Un pedido sin monto no se factura ni se reserva |
| V | falta un campo obligatorio | ninguno (422) | El mensaje no cumple el contrato; no se intenta filtrar ni enrutar |

## Archivos

| Archivo | Rol |
|---|---|
| `routes/api.php` | `POST /api/mensajes` y `GET /api/mensajes/registro` (token + rol admin) |
| `app/Http/Requests/MensajePedidoRequest.php` | Validación del contrato del mensaje |
| `app/Mensajeria/FiltroDeMensajes.php` | Message Filter (reglas F1 y F2) |
| `app/Mensajeria/EnrutadorPorContenido.php` | Content-Based Router (reglas R1–R4) |
| `app/Mensajeria/CanalDeMensajes.php` | Recorrido validado → filtro → enrutador → cola; bitácora y log |
| `app/Jobs/Consumidores/*.php` | Consumidores de inventario, facturación y notificaciones |
| `app/Http/Controllers/Api/MensajeController.php` | Respuesta al productor y registro de evidencias |
| `database/migrations/2026_11_25_000001_create_mensajeria_tables.php` | Tablas `bitacora_mensajes`, `mensajes_consumidos`, `mensajes_no_enrutables` |
| `tests/Feature/EnrutamientoTest.php` | Casos 1–6 de la guía y casos adicionales |
| `postman/Practica_Enrutamiento_Mensajes.postman_collection.json` | Casos 1–6 y evidencias en Postman |

## Cómo ejecutarlo

Cinco terminales dentro de `practica-dto-antonio-medranda`:

```bash
php artisan migrate:fresh --seed               # 1. base limpia (una sola vez)
php artisan serve --port=8088                   # 1. API
php artisan queue:work --queue=inventario       # 2. consumidor de inventario
php artisan queue:work --queue=facturacion      # 3. consumidor de facturación
php artisan queue:work --queue=notificaciones   # 4. consumidor de notificaciones
```

Luego importar la colección de Postman, escribir `DEMO_USER_PASSWORD` en la variable `demoPassword` y ejecutarla en orden.

- Decisiones del canal y trabajo de los consumidores: `storage/logs/mensajeria.log`
- Pruebas automáticas: `php artisan test --filter=EnrutamientoTest` (escriben en `storage/logs/mensajeria-pruebas.log`)
