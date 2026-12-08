# Seguridad de la API – Práctica 2.4

Protección del proceso **Registrar un pedido** con autenticación (Laravel Sanctum), autorización (Policy) y gestión de credenciales por variables de entorno.

## 1. Roles

| Rol | Quién es | Cómo se identifica |
|---|---|---|
| Público | Cualquier cliente sin token | Sin cabecera `Authorization` |
| `cliente` | Comprador de la tienda (web o móvil) | Token de Sanctum de un usuario con rol `cliente` |
| `admin` | Administrador de la tienda | Token de Sanctum de un usuario con rol `admin` |

## 2. Matriz de acceso

| Endpoint | Método | Público | Cliente | Administrador |
|---|---|---|---|---|
| `/api/auth/login` | POST | Sí (máx. 5 intentos/min) | Sí | Sí |
| `/api/auth/me` | GET | No – 401 | Sí, su perfil | Sí, su perfil |
| `/api/auth/logout` | POST | No – 401 | Sí, revoca su token | Sí, revoca su token |
| `/api/pedidos` | GET | No – 401 | Sí, **solo los suyos** | Sí, todos |
| `/api/pedidos` | POST | No – 401 | Sí, **a su nombre** | Sí, a su nombre |
| `/api/pedidos/{id}` | GET | No – 401 | Solo si es **suyo**; si no, 403 | Sí |
| `/api/pedidos/{id}` | DELETE | No – 401 | **No – 403** | Sí (devuelve el stock) |

## 3. Controles implementados

| Control | Dónde | Qué hace |
|---|---|---|
| Autenticación | `routes/api.php` – `auth:sanctum` | Sin token válido responde **401** antes de llegar al controlador |
| Emisión de tokens | `AuthController::login` | Entrega el token una sola vez; en la base solo se guarda su hash SHA-256 |
| Vencimiento | `SANCTUM_EXPIRATION` | El token vence a los 120 minutos |
| Revocación | `AuthController::logout` | Borra el token: deja de servir de inmediato |
| Autorización | `app/Policies/PedidoPolicy.php` | Dueño o administrador puede ver; solo administrador elimina. Si no, **403** |
| Dueño desde el token | `PedidoDTO::desdeRequest` | `usuario_id` se toma del token; si el cliente lo envía, se ignora |
| Fuerza bruta | `AppServiceProvider` – `throttle:login` | 5 intentos por minuto por correo e IP; luego **429** |
| Mensaje neutro | `AuthController::login` | Mismo mensaje si el correo no existe o la contraseña es incorrecta |
| Logs sin secretos | `AuthController` | Registra usuario e id del token; el correo enmascarado; nunca contraseñas ni tokens |
| Cabeceras | `CabecerasSeguridad` | `nosniff`, `X-Frame-Options: DENY`, `Cache-Control: no-store`; HSTS solo bajo HTTPS |

## 4. Variables de entorno (solo nombres)

| Variable | Uso | ¿Secreta? |
|---|---|---|
| `APP_KEY` | Clave de cifrado de Laravel | Sí |
| `APP_ENV`, `APP_DEBUG` | Entorno; `APP_DEBUG=false` en producción para no mostrar detalles internos | No |
| `DB_CONNECTION` | Motor de base de datos (SQLite) | No |
| `DEMO_USER_PASSWORD` | Contraseña ficticia de los usuarios de prueba (seeder) | Sí |
| `SANCTUM_EXPIRATION` | Minutos de vida de los tokens | No |

Los valores reales están solo en `.env`, que **no se sube a Git** (`.gitignore`). En el repositorio está `.env.example` con los nombres y sin valores secretos. El código no contiene contraseñas, tokens ni claves.

Comprobación:

```bash
git check-ignore -v .env      # muestra la regla de .gitignore que lo excluye
git ls-files | grep "\.env"   # solo aparece .env.example
```

## 5. HTTPS / TLS

**En esta práctica el servidor corre en `http://127.0.0.1:8088` (localhost) sin TLS: el tráfico NO está cifrado.** Es aceptable solo porque nunca sale del propio equipo.

En el despliegue del proyecto (arquitectura de 5 nodos), el cifrado lo haría **NGINX (L1)**:

1. NGINX escucha en el puerto 443 con un certificado TLS (por ejemplo, de Let's Encrypt) y redirige el puerto 80 a HTTPS.
2. NGINX reenvía la petición al backend por la red interna y añade `X-Forwarded-Proto: https`.
3. Laravel confía en ese proxy (`trustProxies`) para saber que la conexión original fue segura; entonces envía la cabecera `Strict-Transport-Security` (HSTS).
4. Así, el token `Bearer` y los datos del pedido viajan cifrados entre el cliente y el servidor, y no se pueden leer ni reutilizar si alguien intercepta la red.
