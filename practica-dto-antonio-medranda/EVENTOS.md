# Práctica 3.4 – Arquitecturas reactivas y de eventos

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 · **Guía del grupo 2, tema 3.4**

Al guardar una solicitud de soporte, la API emite el evento de dominio `SolicitudCreada`. Dos consumidores independientes reaccionan a él, cada uno en su propia cola. El primero registra la auditoría y el segundo simula la notificación al responsable. Cada evento se sigue de punta a punta con su identificador de correlación (`X-Correlation-ID`).

![Flujo](docs/diagrama_eventos.png)

## Flujo

1. `POST /api/solicitudes` (requiere token de Sanctum) valida el cuerpo con `CrearSolicitudRequest`: `asunto` es obligatorio y tiene de 5 a 120 caracteres; `descripcion` es opcional y admite hasta 500.
2. `SolicitudController@store` guarda la solicitud dentro de `DB::transaction(...)` y escribe en el log `Solicitud #N guardada en la base`.
3. **Solo después**, con la transacción ya confirmada, ejecuta `SolicitudCreada::dispatch($id, $fecha, $cid)` y escribe `Evento SolicitudCreada emitido`. Si la validación o la escritura fallan, el método termina antes y el evento nunca se emite.
4. Laravel descubre solo los listeners de `app/Listeners` (no hace falta registrarlos a mano). Como ambos implementan `ShouldQueue`, el despachador deja un trabajo en cada cola:

| Consumidor | Cola | Qué hace | Dónde queda |
|---|---|---|---|
| `RegistrarAuditoria` | `auditoria` | Lee la solicitud ya guardada y registra quién la creó y cuándo | tabla `auditoria_eventos` y log `[auditoria]` |
| `NotificarResponsable` | `notificaciones` | Arma el aviso para el administrador (no envía un correo real) | tabla `notificaciones_simuladas` y log `[notificacion]` |

5. `GET /api/solicitudes/{id}/eventos` muestra las dos reacciones de una solicitud, filtradas por su `solicitud_id` y su `correlation_id`. Solo pueden verlas el dueño de la solicitud y el administrador; cualquier otro usuario recibe 403.

## Evento

```php
class SolicitudCreada
{
    use Dispatchable;

    public function __construct(
        public int $solicitudId,     // id de la solicitud ya guardada
        public string $fecha,        // created_at en ISO 8601
        public string $correlationId // X-Correlation-ID recibido o UUID generado
    ) {}
}
```

## Cómo se comprueba que el evento se emite después de guardar

- **Orden en el código:** el `dispatch` está después de `DB::transaction(...)`. Si la escritura lanza una excepción, el `dispatch` no llega a ejecutarse.
- **Orden en el log:** en `storage/logs/eventos.log`, para cada cid aparece primero `guardada en la base`, después `Evento SolicitudCreada emitido` y por último las líneas `[auditoria]` y `[notificacion]`.
- **El consumidor necesita el registro:** `RegistrarAuditoria` usa `Solicitud::findOrFail($id)`. Si el evento saliera antes de guardar, el registro no existiría y el trabajo fallaría.
- **Pruebas automáticas** (`tests/Feature/EventosSolicitudTest.php`):
  - un listener de prueba consulta la base en el instante de la emisión y confirma que la solicitud ya existe;
  - si la validación falla (422) no hay fila ni evento;
  - si la tabla no existe (falla la base) no se emite el evento.

## Archivos

- `app/Events/SolicitudCreada.php`
- `app/Listeners/RegistrarAuditoria.php` y `app/Listeners/NotificarResponsable.php`
- `app/Http/Controllers/Api/SolicitudController.php` y `app/Http/Requests/CrearSolicitudRequest.php`
- `app/Models/Solicitud.php`, `AuditoriaEvento.php` y `NotificacionSimulada.php`
- `database/migrations/2026_12_07_000001_create_solicitudes_tables.php`
- canal de log `eventos` en `config/logging.php`
- `postman/Practica_Eventos_Solicitudes.postman_collection.json`

## Cómo ejecutarlo

```bash
php artisan migrate
php artisan event:list --event=SolicitudCreada   # muestra los dos listeners (ShouldQueue)

# tres terminales
php artisan serve --port=8088
php artisan queue:work --queue=auditoria
php artisan queue:work --queue=notificaciones
```

En Postman, importa la colección y escribe en la variable `demoPassword` el valor de `DEMO_USER_PASSWORD` del `.env`; ese valor no se guarda en el archivo. Después ejecuta las peticiones en orden. Las reacciones quedan en `storage/logs/eventos.log`.

Pruebas: `php artisan test --filter=EventosSolicitudTest`. Durante las pruebas la cola es `sync`, así que los dos consumidores se ejecutan dentro de la misma petición.

## Eventos síncronos frente a trabajos en cola

- **Evento síncrono:** el listener se ejecuta dentro de la misma petición HTTP. Si tarda o falla, la respuesta al cliente también se demora o falla.
- **Listener en cola (`ShouldQueue`):** el evento solo deja un trabajo en la tabla `jobs`. La API responde 201 enseguida y un worker procesa el trabajo después, con reintentos (`$tries = 3`). Si un consumidor falla, el otro no se ve afectado.
- **Publish/subscribe:** el controlador (productor) no conoce a los consumidores; solo publica el hecho "se creó una solicitud". Para agregar un tercer consumidor basta con crear otro listener, sin tocar el controlador.
