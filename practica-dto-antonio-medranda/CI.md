# Práctica 4.2 – Despliegue y automatización de flujos (CI)

**Estudiante:** Antonio Medranda · **Asignatura:** IS-803 · **Guía del grupo 4, tema 4.2**

Cada `push` o `pull_request` que modifique esta API ejecuta en GitHub Actions el flujo [`.github/workflows/ci.yml`](../.github/workflows/ci.yml). El flujo instala las dependencias, valida la sintaxis y corre todas las pruebas, entre ellas la de `GET /api/health`.

- **Repositorio:** https://github.com/AntonioMedranda10/proyectoIntegracion (rama `practica-ci-antonio-medranda`)
- **Ejecuciones:** https://github.com/AntonioMedranda10/proyectoIntegracion/actions/workflows/ci.yml
- **PR de demostración (no se fusiona):** https://github.com/AntonioMedranda10/proyectoIntegracion/pull/1

## Pasos del job (`ubuntu-latest`)

| # | Paso | Qué hace |
|---|---|---|
| 1 | Descargar el código | `actions/checkout@v4` |
| 2 | Preparar PHP 8.3 | `shivammathur/setup-php@v2`, con las extensiones `mbstring`, `pdo_sqlite` y `sqlite3` |
| 3 | Validar Composer | `composer validate --strict` |
| 4 | Caché | Guarda los paquetes de Composer según el `composer.lock` |
| 5 | Dependencias | `composer install --no-interaction --prefer-dist` |
| 6 | Entorno | `cp .env.example .env` y `php artisan key:generate`; no se usan secretos reales |
| 7 | Sintaxis | `php -l` sobre `app`, `bootstrap`, `config`, `database`, `routes` y `tests` (75 archivos) |
| 8 | Pruebas | `php artisan test` (47 pruebas, incluida `tests/Feature/HealthTest.php`) |

## Decisiones

- **Filtro por rutas:** el repositorio es compartido con otros integrantes. El flujo solo se dispara si cambian `practica-dto-antonio-medranda/**` o el propio `ci.yml`.
- **`permissions: contents: read`:** el job no puede escribir en el repositorio.
- **`concurrency`:** si llega un push nuevo a la misma rama, se cancela la ejecución anterior.
- **Sin secretos:** `.env.example` no tiene valores reales. La `APP_KEY` se genera en cada ejecución y la contraseña de los usuarios de prueba la define `phpunit.xml`, con un valor ficticio.

## Fallo controlado

| Commit | Cambio | Resultado del pipeline |
|---|---|---|
| `Health: devolver status "up"` | `HealthController` responde `"status":"up"` | ❌ `HealthTest > health responde ok sin token`: se esperaba `'ok'` y llegó `'up'` (1 failed, 46 passed) |
| `Corregir health: volver a status "ok"` | Se restaura `"status":"ok"` | ✅ 47 passed (283 assertions) |

## Reproducir localmente

```bash
cd practica-dto-antonio-medranda
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```
