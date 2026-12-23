# Mapa de cortes eléctricos

Aplicación Laravel para reportar y ver cortes eléctricos sobre un mapa. Un corte es un
círculo (centro + radio en metros) con una duración: por horas o «Hasta que lo cierre».

- **Backend:** PHP 8.4, Laravel 13, PostgreSQL 17 + PostGIS, Redis (sesiones, caché y colas).
- **Frontend:** Blade + Livewire 4 + Alpine.js, Tailwind CSS v4, Leaflet + OpenStreetMap.
- **Autenticación:** Laravel Fortify en modo headless con vistas Blade propias.
- **Infraestructura:** Docker Compose (app PHP-FPM, Nginx, worker, scheduler, PostgreSQL, Redis).

El proyecto se construye por módulos. Este README se actualiza con cada uno; hoy están
cerrados la arquitectura, el entorno, el sistema de diseño (M07) y la autenticación (M02).
El mapa público y los reportes llegan en los módulos siguientes.

## Requisitos previos

- Docker Desktop con Docker Compose (Windows, macOS o Linux).
- No hace falta PHP, Composer ni Node en el host: todo corre en contenedores.

## Puesta en marcha con Docker

```powershell
# 1. Copiar el archivo de variables
Copy-Item .env.example .env

# 2. Construir y levantar (desarrollo: código montado + herramientas de test)
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build

# 3. Crear las tablas y los datos de ejemplo
docker compose exec app php artisan migrate --seed
```

Abrí <http://localhost:8080>.

- La `APP_KEY` no se configura a mano: en el primer arranque el entrypoint genera una y la
  guarda en el volumen `app-key`, que comparten `app`, `worker` y `scheduler`.
- El puerto 8080 lo publica el servicio `web` (Nginx) en `docker-compose.yml`.
- PostGIS se habilita en `docker/postgres/init.sql` para las bases `mapa` y `testing`; sin esa extensión la migración de `outages` falla (D125).
- `up -d --build` es obligatorio después de tocar `resources/`, `composer.json` o el
  `Dockerfile`: los assets compilados y `vendor` viven dentro de la imagen.

## Credenciales de demostración

El seeder crea dos usuarios de ejemplo:

| Email | Contraseña |
|---|---|
| `test@example.com` | `password` |
| `demo@example.com` | `password` |

`demo@example.com` (y sus cortes de ejemplo) solo existe en local y testing; `test@example.com` se crea en todos los entornos. El usuario demo viene con tres cortes: uno activo, uno «Hasta que lo cierre» y uno ya cerrado.

Entrá en <http://localhost:8080/login>. También podés crear tu propia cuenta en
<http://localhost:8080/register>.

## Comandos útiles

Todos se ejecutan desde la raíz del repo, con el stack levantado:

```powershell
docker compose exec app php artisan test              # suite completa (PHPUnit)
docker compose exec app php artisan test --filter=LoginTest
docker compose exec app ./vendor/bin/pint --test      # estilo
docker compose exec app ./vendor/bin/phpstan analyse   # análisis estático
docker compose exec app composer check                # Pint + PHPStan + tests
```

Los tests corren contra PostgreSQL real, en la base `testing` (nunca contra `mapa`),
configurada en `phpunit.xml`.

### Scheduler y colas

El contenedor `scheduler` corre `schedule:work` (despierta cada minuto) y el `worker` corre
`queue:work` en bucle. Para probarlos a mano:

```powershell
docker compose exec scheduler php artisan schedule:list             # tareas programadas y próxima ejecución
docker compose exec scheduler php artisan schedule:run              # corre ahora las tareas pendientes (cortes vencidos: expires_at <= now())
docker compose exec worker php artisan queue:work redis --once      # procesa un solo job de la cola
```

`schedule:list` muestra `App\Jobs\ExpireOutages` con `* * * * *`: la expiración de cortes
vencidos (ADR 03). `schedule:run` encola el job y `queue:work --once` lo procesa; si el
`worker` de fondo ya lo tomó, la cola está vacía y el comando termina sin imprimir nada.

Si `schedule:run` responde `Skipping [...] because the command already ran on another
server` es el lock de `onOneServer()`: el `schedule:work` de fondo corrió la tarea en ese
mismo minuto. No es un error; se reintenta al minuto siguiente.

### Migraciones y seeders

```powershell
docker compose exec app php artisan migrate --seed
```

`migrate:fresh --seed` **borra todas las tablas y los datos** de la base de desarrollo y
las vuelve a crear:

```powershell
docker compose exec app php artisan migrate:fresh --seed
```

Hace falta, por ejemplo, tras un cambio de esquema (en M02 se quitó la tabla
`password_reset_tokens` de la migración de `users`) o para volver a los datos de ejemplo.

### Instalar un paquete nuevo

`composer.json` y `composer.lock` están montados, pero `vendor` vive en la imagen:

```powershell
docker compose exec app composer require <paquete>
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build
```

### Recursos del frontend

La imagen compila CSS y JS (`npm run build` en el Dockerfile, etapa `assets`), así que en
Docker alcanza con `up -d --build`. Si tenés Node 22 en el host, también podés correr
`npm install` y `npm run build` localmente.

## Mapa

El mapa público se construye en los módulos siguientes con **Leaflet + teselas de
OpenStreetMap**, sin clave. Si en producción se usa un proveedor de teselas con clave, la
clave se inyecta en runtime desde `config()` como atributo `data-*` (nunca como `VITE_*`,
que la hornearía en la imagen) y se restringe por dominio y cuota. Ver ADR 05 en
`ARCHITECTURE.md`.

## Funcionalidades opcionales

Ninguna todavía: los extras se hacen solo con todo lo obligatorio en verde.

## Autenticación (M02)

Cinco rutas, declaradas en `routes/web.php` y nombradas:

| Método | URI | Nombre | Middleware |
|---|---|---|---|
| GET | `/login` | `login` | `guest` |
| POST | `/login` | `login.store` | `guest` + `throttle:login` |
| GET | `/register` | `register` | `guest` |
| POST | `/register` | `register.store` | `guest` + `throttle:register` + `EnsureEmailIsString` |
| POST | `/logout` | `logout` | `auth` |

La home (`GET /`) es pública y se llama `home`. No hay rutas de passkeys, 2FA,
confirmación de contraseña, recuperación de contraseña ni verificación de email.

- **Vistas:** Blade con los componentes del sistema de diseño (`x-layouts.app`, `x-card`,
  `x-field`, `x-button`), errores en línea en español, `autocomplete` correcto y sin
  «recordarme».
- **Límites:** 5 `POST` por minuto y por IP en login y en registro (el 6.º responde 429).
  El límite es por IP a propósito: cambiar de email no lo esquiva.
- **Sesiones:** guard `web` con sesiones en Redis (driver `redis`; `array` en tests). La
  cookie es `HttpOnly` y `SameSite=Lax`; `Secure` sale de `SESSION_SECURE_COOKIE`.
- **Registro:** la validación vive en `app/Actions/Fortify/CreateNewUser.php` (reglas en un
  solo lugar, reutilizables fuera de HTTP) y los mensajes en `lang/es/validation.php`.
- **Proxies:** `TRUSTED_PROXIES` va vacío por defecto, así que `X-Forwarded-For` se ignora
  y no se puede falsear la IP para saltarse el límite.

### Probar el 419 (CSRF) a mano

En PowerShell `curl` es un alias de `Invoke-WebRequest`: usá `curl.exe`.

```powershell
curl.exe -i -X POST http://localhost:8080/login -d "email=x"
```

Debés ver `HTTP/1.1 419` y la página «La sesión expiró». Laravel 13 acepta sin token las
peticiones con `Sec-Fetch-Site: same-origin` (lo que manda el navegador en un formulario
propio), así que esta variante **no** da 419, da 302 con el error de validación:

```powershell
curl.exe -i -X POST http://localhost:8080/login -H "Sec-Fetch-Site: same-origin" -d "email=x"
```

## Variables de entorno relevantes

| Variable | Por defecto | Para qué |
|---|---|---|
| `APP_LOCALE` | `es` | Idioma de la interfaz. Si la cambiás, recreá los contenedores (`up -d`). |
| `SESSION_SECURE_COOKIE` | comentada | Poner `true` solo detrás de HTTPS (la cookie no viaja por HTTP local). |
| `TRUSTED_PROXIES` | vacío | IPs o rangos de los proxies en los que confías, separados por coma. Vacío = se ignora `X-Forwarded-For`. Configuralo solo detrás de un proxy propio. |

El resto de las variables está documentado en `.env.example`.

## Suposiciones

- **Sin verificación de email** ni **recuperación de contraseña**: la prueba pide registro,
  inicio y cierre de sesión (L107); no hay mail configurado para probarlo de punta a punta.
- **Sin «recordarme»:** no lo pide el enunciado.
- **La IP se toma de la conexión** salvo que se configure `TRUSTED_PROXIES`.
- Detrás de un balanceador sin configurar, el límite de 5/min es global (todo llega desde la
  misma IP). Se documenta como limitación de despliegue.
- Las teselas son de OpenStreetMap, no para producción con mucho tráfico: se cambia a un
  proveedor desde el adaptador del mapa (ver `ARCHITECTURE.md`, ADR 05).

## Limitaciones conocidas

- **Enumeración de usuarios en el registro:** el error de «email ya registrado» revela si
  una cuenta existe. Es consecuencia de pedir un registro claro con validación por campo;
  se mitiga con el límite de 5 intentos por minuto. El login, en cambio, no distingue email
  inexistente de contraseña incorrecta.
- **Doble envío:** al enviar, `app.js` desactiva el botón y muestra «Enviando…» (D90, D92);
  si la navegación no ocurre, se restaura a los 15 s. El servidor además mantiene el email
  `unique` y el límite de 5/min, así que tampoco se duplican cuentas ni se escapa del límite.
  Desde dos pestañas a la vez sigue siendo posible chocar con el índice (R7: error, nunca
  cuenta duplicada).
- `Secure` queda apagado en local (HTTP) a propósito.

## Qué mejoraría con más tiempo

- Confirmación de email y recuperación de contraseña, si el enunciado lo pidiera.
- Más pruebas de navegador (los tests son HTTP, no E2E).
