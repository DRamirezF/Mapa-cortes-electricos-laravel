# Mapa de cortes eléctricos

Aplicación Laravel para reportar y ver cortes eléctricos sobre un mapa. Un corte es un
círculo (centro + radio en metros) con una duración: por horas o «Hasta que lo cierre».

- **Backend:** PHP 8.4, Laravel 13, PostgreSQL 17 + PostGIS, Redis (sesiones, caché y colas).
- **Frontend:** Blade + Livewire 4 + Alpine.js, Tailwind CSS v4, Leaflet + OpenStreetMap.
- **Autenticación:** Laravel Fortify en modo headless con vistas Blade propias.
- **Infraestructura:** Docker Compose (app PHP-FPM, Nginx, worker, scheduler, PostgreSQL, Redis).

El proyecto se construyó por módulos (12, de M00 a M11), cada uno con su rama y su pull
request. El mapa público, las pantallas de reportes y la API JSON están implementados, y
este README se cierra junto con la entrega.

## Requisitos previos

- Docker Desktop con Docker Compose (Windows, macOS o Linux).
- No hace falta PHP, Composer ni Node en el host: todo corre en contenedores.

## Puesta en marcha con Docker

```powershell
# PowerShell (Windows)
# 1. Copiar el archivo de variables
Copy-Item .env.example .env

# 2. Construir y levantar (desarrollo: código montado + herramientas de test)
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build

# 3. Crear las tablas y los datos de ejemplo
docker compose exec app php artisan migrate --seed
```

```bash
# bash (macOS, Linux o WSL)
cp .env.example .env
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build
docker compose exec app php artisan migrate --seed
```

Abre <http://localhost:8080>.

- `docker-compose.dev.yml` monta el código como volumen y agrega las herramientas de test
  (Pint, PHPStan); sin ese archivo se ejecuta la imagen de producción tal cual.
- La `APP_KEY` no se configura a mano: en el primer arranque el entrypoint genera una y la
  guarda en el volumen `app-key`, que comparten `app`, `worker` y `scheduler`.
- El puerto 8080 lo publica el servicio `web` (Nginx) en `docker-compose.yml`.
- PostGIS se habilita en `docker/postgres/init.sql` para las bases `mapa` y `testing`; sin esa
  extensión la migración de `outages` falla (D125).
- `up -d --build` es obligatorio después de tocar `resources/`, `composer.json` o el
  `Dockerfile`: los assets compilados y `vendor` viven dentro de la imagen.

## Credenciales de demostración

El seeder crea dos usuarios de ejemplo:

| Email | Contraseña |
|---|---|
| `test@example.com` | `password` |
| `demo@example.com` | `password` |

`demo@example.com` (y sus cortes de ejemplo) solo existe en local y testing;
`test@example.com` se crea en todos los entornos. El usuario demo viene con siete cortes:
cinco activos, uno «Hasta que lo cierre» y uno ya cerrado.

Entra en <http://localhost:8080/login>. También puedes crear tu propia cuenta en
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
Docker alcanza con `up -d --build`. Si tienes Node 22 en el host, también puedes correr
`npm install` y `npm run build` localmente.

## Mapa

El mapa usa **Leaflet + teselas de OpenStreetMap**, sin clave. Hay dos páginas públicas:

- **`/` (home):** hero, «cómo funciona» y un panel con el mapa.
- **`/mapa`:** el mapa público completo, con la lista y el detalle de cada corte.

Los cortes activos se dibujan como círculos sobre el área visible: el adaptador consulta
la API por el `bbox` de la ventana, hace polling con un intervalo configurable, lo pausa
cuando la pestaña está oculta y recarga al mover o hacer zoom. El detalle se abre al hacer
clic y la descripción se inserta como texto, nunca como HTML.

Si en producción se usa un proveedor de teselas con clave, la clave se inyecta en runtime
desde `config()` como atributo `data-*` (nunca como `VITE_*`, que la hornearía en la imagen)
y se restringe por dominio y cuota. Ver ADR 05 en `ARCHITECTURE.md`.

## API JSON

```
GET /api/v1/outages?bbox=minLng,minLat,maxLng,maxLat
```

Devuelve los cortes activos cuyo círculo intersecta el área visible (orden de coordenadas
de PostGIS: longitud primero). Es pública y de solo lectura: no requiere autenticación,
tiene límite de solicitudes por IP, caché breve y un tope de resultados. Nunca devuelve
datos personales del autor.

```powershell
curl.exe "http://localhost:8080/api/v1/outages?bbox=-58.45,-34.65,-58.30,-34.55"
```

El contrato completo (parámetros, límites del `bbox`, esquema de respuesta y códigos
`200`/`422`/`429`/`500`) está en [`docs/openapi.yaml`](docs/openapi.yaml), enlazado desde
`ARCHITECTURE.md` §5. Ver ADR 07.

## Funcionalidades opcionales

Ninguna: los extras (sección 10 del enunciado) se hacen solo con todo lo obligatorio en
verde, y el alcance obligatorio ya está entregado.

## Autenticación

Cinco rutas, declaradas en `routes/web.php` y nombradas:

| Método | URI | Nombre | Middleware |
|---|---|---|---|
| GET | `/login` | `login` | `guest` |
| POST | `/login` | `login.store` | `guest` + `throttle:login` |
| GET | `/register` | `register` | `guest` |
| POST | `/register` | `register.store` | `guest` + `throttle:register` + `EnsureEmailIsString` |
| POST | `/logout` | `logout` | `auth` |

La home (`GET /`) y el mapa (`GET /mapa`) son públicos. No hay rutas de passkeys, 2FA,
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

En PowerShell `curl` es un alias de `Invoke-WebRequest`: usa `curl.exe`.

```powershell
curl.exe -i -X POST http://localhost:8080/login -d "email=x"
```

Debes ver `HTTP/1.1 419` y la página «La sesión expiró». Laravel 13 acepta sin token las
peticiones con `Sec-Fetch-Site: same-origin` (lo que manda el navegador en un formulario
propio), así que esta variante **no** da 419, da 302 con el error de validación:

```powershell
curl.exe -i -X POST http://localhost:8080/login -H "Sec-Fetch-Site: same-origin" -d "email=x"
```

### Hook de git (Pint)

`.githooks/pre-commit` corre Pint antes de cada commit. La configuración de git no se
clona, así que hay que activarlo una vez en cada clon:

```powershell
git config core.hooksPath .githooks
```

## Variables de entorno relevantes

| Variable | Por defecto | Para qué |
|---|---|---|
| `APP_LOCALE` | `es` | Idioma de la interfaz. Si la cambias, recrea los contenedores (`up -d`). |
| `SESSION_SECURE_COOKIE` | comentada | Pon `true` solo detrás de HTTPS (la cookie no viaja por HTTP local). |
| `TRUSTED_PROXIES` | vacío | IPs o rangos de los proxies en los que confías, separados por coma. Vacío = se ignora `X-Forwarded-For`. Configúralo solo detrás de un proxy propio. |

El resto de las variables (base de datos, Redis, mapa, límites) está documentado en
`.env.example`.

## Suposiciones

- **Sin verificación de email** ni **recuperación de contraseña**: la prueba pide registro,
  inicio y cierre de sesión (L107); no hay mail configurado para probarlo de punta a punta.
- **Sin «recordarme»:** no lo pide el enunciado.
- **La IP se toma de la conexión** salvo que se configure `TRUSTED_PROXIES`.
- Detrás de un balanceador sin configurar, el límite de 5/min es global (todo llega desde la
  misma IP). Se documenta como limitación de despliegue.
- Las teselas son de OpenStreetMap, no para producción con mucho tráfico: se cambia a un
  proveedor desde el adaptador del mapa (ver `ARCHITECTURE.md`, ADR 05).
- **Editar la duración** aplica la diferencia sobre el `expires_at` guardado, con techo
  `created_at + 72 h` y piso «ahora» (D24, D106).
- Un corte **nunca dura más de 72 horas**, se cierre o no (L119, L127).
- Los reportes se crean **solo desde las pantallas Livewire**; el endpoint JSON es de solo
  lectura (D34).
- Las fechas se guardan en **UTC**; el navegador las muestra en la zona del usuario (ADR 08).
- El límite de creación cuenta reportes creados con éxito: cerrar uno no devuelve cupo y
  editar no consume.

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
- **El mapa público no tiene tope de zoom:** a zoom mundial el `bbox` cubre el planeta. El
  filtro sigue siendo por área visible y el agrupamiento de marcadores (B5) es la mejora
  documentada.
- **Los `bbox` que cruzan el antimeridiano se rechazan** (el orden estricto `min < max` lo
  exige); está documentado en `docs/openapi.yaml`.
- **Cortes superpuestos permitidos por diseño** (ADR 04): se avisa al usuario al elegir el
  punto, pero no se fusionan.

## Qué mejoraría con más tiempo

- Confirmación de email y recuperación de contraseña, si el enunciado lo pidiera.
- Más pruebas de navegador (los tests son HTTP y de componentes, no E2E).
- Agrupamiento de marcadores (B5) y actualizaciones en tiempo real con Reverb/Echo (B1) en
  lugar de polling.
- Pipeline de CI con GitHub Actions (B7) que corra pruebas, lint y el build de Docker.
