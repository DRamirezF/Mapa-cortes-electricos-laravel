# ARCHITECTURE.md

> Documento vivo. Se arranca en M00 como borrador y se completa a medida que avanza cada módulo.
> Estado: **final** (23 dic 2026): diagramas, modelo de datos, superficie HTTP, ADR, seguridad y escalabilidad revisados contra el código entregado.

## 1. Visión general

Una única aplicación Laravel (monolito) que sirve el mapa público de cortes eléctricos, el reporte y la gestión de cortes por parte de usuarios registrados, y un endpoint JSON de solo lectura para el mapa público. Blade + Livewire + Alpine.js en el frontend, Vite para los recursos, todo contenedorizado con Docker Compose.

| Capa | Elección |
|---|---|
| PHP / Laravel | PHP 8.3+ · Laravel 13 |
| UI | Blade + Livewire 4 + Alpine.js, Tailwind CSS v4 |
| Base de datos | PostgreSQL 17 + PostGIS 3 |
| Caché / sesiones / colas | Redis |
| Mapa | Leaflet + teselas OpenStreetMap (sin clave) |
| Servidor web | Nginx + PHP-FPM |
| Tests | PHPUnit 12 contra PostgreSQL real |

## 2. Diagrama del sistema

Servicios de `docker-compose.yml` y cómo se comunican:

```mermaid
flowchart LR
    U["Usuario / Invitado<br/>(navegador)"]

    subgraph DC["Docker Compose"]
        N["nginx<br/>:80 · assets de public/"]
        A["app<br/>PHP-FPM"]
        W["worker<br/>queue:work redis"]
        S["scheduler<br/>schedule:work"]
        P[("PostgreSQL 17<br/>+ PostGIS")]
        R[("Redis<br/>sesiones · caché · colas")]
    end

    U -->|"HTTP"| N
    N -->|"FastCGI"| A
    N -->|"HTML, CSS, JS, íconos"| U
    A --> P
    A --> R
    W --> P
    W --> R
    S --> P
    S --> R
```

- `app`, `worker` y `scheduler` usan **la misma imagen** con distinto `command`.
- `nginx` es otra imagen: sirve `public/` copiado desde la etapa de compilación (sin volúmenes que conserven assets viejos).
- `app` no habla con la base hasta que su `healthcheck` está verde (`depends_on: condition: service_healthy`).
- Postgres y Redis persisten en volúmenes con nombre.
- El volumen `app-key` comparte la `APP_KEY` entre `app`, `worker` y `scheduler` cuando el entorno no la define.

## 3. Capas y flujo de una solicitud

```mermaid
flowchart TD
    REQ["Solicitud HTTP"] --> RT["routes/web.php · routes/api.php"]
    RT --> MW["Middleware<br/>auth · guest · throttle · CSRF"]
    MW --> LW["Componente Livewire<br/>(pantalla completa)"]
    MW --> CT["Controlador / endpoint JSON"]

    LW --> FO["Form Object<br/>+ reglas compartidas"]
    FO --> ACT["Action / Service<br/>CreateOutage · UpdateOutage · CloseOutage · ExpireOutage"]
    CT --> ACT

    ACT --> POL["Policy"]
    ACT --> MOD["Modelo Eloquent<br/>(scopes, casts, enums)"]
    ACT --> LIM["Límites de abuso<br/>(RateLimiter + máx. activos)"]
    MOD --> DB[("PostgreSQL + PostGIS")]

    SCH["Scheduler (cada minuto)"] --> JOB["Job de expiración"]
    JOB --> ACT

    CT --> RES["API Resource<br/>(lista blanca de campos)"]
    RES --> MAP["Adaptador del mapa<br/>(fetch + Leaflet)"]
    LW --> VIEW["Blade + Alpine"]
    VIEW --> MAP
```

Reglas de capas:

- **Nada de lógica de negocio ni consultas en Blade.** Las vistas reciben datos ya preparados.
- Los componentes Livewire y los controladores son finos: validan, autorizan y delegan en una Action.
- Las Actions son el único lugar donde se crea, edita, cierra o expira un corte. Las usan Livewire, los jobs y los comandos.
- Los límites de abuso viven dentro de la Action, no en el middleware de la ruta (las acciones de Livewire no pasan por la ruta).

## 4. Modelo de datos

```mermaid
erDiagram
    USERS ||--o{ OUTAGES : "reporta"

    USERS {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at
        string password
        string remember_token
        timestamp created_at
        timestamp updated_at
    }

    OUTAGES {
        ulid id PK
        bigint user_id FK
        geography location "Point, 4326"
        integer radius_m
        enum duration_type "fixed | until_closed"
        enum status "active | expired | closed"
        varchar description "nullable, max 500"
        timestamp expires_at "siempre definido, UTC"
        timestamp closed_at "nullable"
        timestamp created_at
        timestamp updated_at
    }
```

Notas de modelado:

- `outages.id` es **ULID** (no se puede enumerar `/1, /2, /3` y no revela volumen).
- `location` es `geography(Point, 4326)`: distancias en metros reales sobre la esfera.
- `radius_m` en metros (la UI trabaja en km y convierte en un único lugar).
- `status` y `duration_type` son enums de PHP respaldados por `CHECK`/varchar.
- `expires_at` **nunca** es nulo: duración fija = creación + N horas; «Hasta que lo cierre» = creación + 72 horas.
- `created_at` es la hora de inicio del corte (no se agrega una columna `starts_at`).
- Fechas en UTC en la base de datos y en la aplicación; el navegador las muestra en la zona del usuario.

Índices de `outages`:

| Índice | Tipo | Para qué |
|---|---|---|
| `id` | PK (ULID) | Rutas y JSON |
| `user_id` | FK (sin índice suelto: lo cubren los compuestos) | Integridad referencial |
| `location` | **GiST** (`outages_location_gist`) | Filtro por área visible y proximidad (`ST_DWithin`) |
| `(status, expires_at)` | B-tree compuesto | Scope `active()` del mapa público y la expiración |
| `(user_id, status)` | B-tree compuesto | Conteo de activos por usuario |
| `(user_id, created_at)` | B-tree compuesto | «Mis reportes» paginado |

Tablas de infraestructura: `failed_jobs`. Las sesiones, la caché y las colas viven en Redis (no hay tablas `sessions`, `cache` ni `jobs`).

## 5. Superficie HTTP

Páginas y endpoints:

| Método | Ruta | Nombre | Auth | Qué hace | Respuesta principal |
|---|---|---|---|---|---|
| GET | `/` | `home` | pública | Portada pública (M10): hero, «cómo funciona» y mapa | `200` HTML |
| GET | `/mapa` | `outages.map` | pública | Mapa público completo con detalle | `200` HTML |
| GET | `/login` | `login` | `guest` | Formulario de inicio de sesión | `200` HTML · `302` si ya está logueado |
| POST | `/login` | `login.store` | `guest` + throttle | Fortify | `302` → home · `302` → login con error · `429` límite |
| GET | `/register` | `register` | `guest` | Formulario de registro | `200` HTML · `302` si ya está logueado |
| POST | `/register` | `register.store` | `guest` + throttle | Fortify | `302` → home · `302` → register con errores · `429` límite |
| POST | `/logout` | `logout` | `auth` | Cierre de sesión | `302` → home |
| GET | `/reports` | `reports.index` | `auth` | «Mis reportes» (paginado) | `200` HTML · `302` → login |
| GET | `/reports/create` | `reports.create` | `auth` | Crear corte | `200` HTML · `302` → login |
| GET | `/reports/{outage}/edit` | `reports.edit` | `auth` + Policy | Editar corte propio | `200` HTML · `403` ajeno · `404` inexistente |
| GET | `/api/v1/outages?bbox=…` | `api.v1.outages.index` | pública + throttle por IP | Cortes activos del área visible | `200` JSON `{data: […]}` · `422` bbox inválido · `429` límite |

Formato de error JSON uniforme para cualquier endpoint: `{"message": "…", "errors": {"campo": ["…"]}}` (sin trazas ni datos internos).

Acciones Livewire que modifican datos (no son rutas, pero sí puntos de entrada):

| Componente | Acción | Autorización | Límites | Respuesta principal |
|---|---|---|---|---|
| Crear corte | `save()` | `auth` + Policy `create` | Rate limit por hora + máximo de activos, dentro de la Action | Re-render con errores en línea o redirección a «Mis reportes»; el exceso muestra el mensaje del límite |
| Mis reportes / editar | `update()` | Policy `update` **dentro de la acción** + `#[Locked]` en el ID | El corte debe seguir activo | Re-render con el nuevo vencimiento o errores de validación |
| Mis reportes | `close()` | Policy `close` dentro de la acción | El corte debe seguir activo | Re-render con estado `closed` («La electricidad ha vuelto») |

El endpoint JSON devuelve solo: `id` público, `lat`, `lng`, `radius_m`, `started_at`, `expires_at`, `duration_type`, `description`. Nunca `user_id`, nombre ni correo.

Contrato del endpoint JSON: [`docs/openapi.yaml`](docs/openapi.yaml) (OpenAPI 3.1: parámetros y límites del `bbox`, esquema de respuesta, códigos `200`/`422`/`429`/`500` y cabeceras).

## 6. Registros de Decisiones de Arquitectura (ADR)

### ADR 01 — Autenticación: Fortify headless + vistas propias

**Contexto.** El enunciado (L62) permite starter kit oficial o Fortify y pide justificarlo. La aplicación necesita registro, inicio y cierre de sesión con guard por sesión; el alcance de M02 es solo eso (L107).

**Decisión.** Laravel Fortify en modo headless, fijado en `~1.36.0`, con rutas propias declaradas en `routes/web.php` y pantallas Blade propias. Sin starter kit.

**Por qué Fortify y no el starter kit.** El starter kit de Livewire ya usa Fortify por debajo, pero suma Flux UI, 2FA, ajustes de perfil y teams: pantallas y dependencias que no se piden, que habría que explicar línea por línea y re-estilizar a los tokens del enunciado. Con Fortify solo, el backend de seguridad es el probado y la UI es la mínima que cumple las pautas visuales.

**Por qué `~1.36.0` (D59).** 1.36.2 es la última versión sin passkeys y declara soporte de Laravel 13. Con la versión abierta, `composer require` instala 22 paquetes; con el pin, 5. Passkeys traen dependencias y código que no se usan y que no se podrían defender en el tiempo de la prueba. El `~` acepta parches de 1.36 pero no salta a 1.37, que introduce `laravel/passkeys`. Si aparece un aviso de seguridad, se revisa el pin.

**Rutas y vistas.** Cinco rutas con nombre: `GET/POST /login` (`login`, `login.store`), `GET/POST /register` (`register`, `register.store`) y `POST /logout` (`logout`); la home es `home`. Las cuatro de invitado llevan `guest`; `logout`, `auth`. `Fortify::ignoreRoutes()` en `FortifyServiceProvider::register()` evita las rutas del paquete, y `loginView()`/`registerView()` apuntan a las vistas Blade. Son POST nativos con recarga completa: no hay estado de confianza en el cliente ni `hidden` salvo el token CSRF.

**Validación (D53).** Las reglas del registro viven en la Action `CreateNewUser`, no en otra capa: se usan también fuera de HTTP (L173 permite objetos o reglas de validación propias) y no se duplican (D11). El login usa el pipeline de Fortify, que solo exige email y contraseña y devuelve el mismo error para email inexistente y contraseña incorrecta (REQ-08, S12). El email se guarda y se compara en minúsculas (`lowercase_usernames`, D56), y se rechazan valores no textuales, bytes nulos y UTF-8 inválido antes de tocar la base (D70, D71).

**Sesiones y cookies (L180).** Guard `web` por sesión, con sesiones en Redis (`SESSION_DRIVER=redis`; `array` en tests). `config/session.php` no se modifica: `HttpOnly` y `SameSite=Lax` son sus valores por defecto, y `Secure` sale de `SESSION_SECURE_COOKIE` (activo solo detrás de HTTPS, porque en HTTP local la cookie no viajaría). Fortify regenera la sesión al autenticar (login y registro) y el logout la invalida y regenera el token CSRF.

**Proxies de confianza (D60).** `config/trustedproxy.php` lee `TRUSTED_PROXIES`, vacío por defecto. Nginx habla FastCGI y reenvía el `X-Forwarded-For` del cliente: si se confiara en cualquier cabecera, un cliente podría falsear su IP y saltarse el límite. Se configura solo detrás de un proxy propio; no se toca Nginx.

**Límites de solicitudes (L162, D61).** Los POST de login y registro tienen 5 por minuto por IP: `RateLimiter::for('login'|'register')` en el provider y `throttle:` en cada ruta. La clave es solo la IP, así que cambiar el email no esquiva el límite y los usuarios tras el mismo NAT comparten cupo. Fortify no limita el registro por defecto, por eso se añade por ruta.

**Sin «recordarme» (D42).** La pantalla no ofrece la casilla y no se añade cookie de recordado.

**Doble envío (D63, enmendada por D90 y D92).** Al enviar un formulario POST, `app.js` desactiva el botón y muestra «Enviando…»; si la navegación no ocurre, lo restaura a los 15 s, y `pageshow` lo recupera desde el bfcache. Es una mejora progresiva: sin JS el formulario funciona igual. Además, el registro tiene `unique` sobre el email y ambos POST tienen límite de 5/min, así que un doble envío no duplica cuentas ni escapa al límite: el segundo recibe error de validación o 429. Riesgo residual (R7): dos registros casi simultáneos desde pestañas distintas podrían pasar ambos la comprobación `unique` y el segundo chocar con el índice de la base; eso da un error, nunca una cuenta duplicada.

**Consecuencias.** Hay que escribir las pantallas y mantener el límite de las dos rutas; el pin de Fortify se revisa ante avisos de seguridad; sin proxies configurados, el límite es global detrás de un balanceador.

### ADR 02 — Base de datos y consultas geográficas

**Contexto.** Se necesitan círculos (centro + radio) que intersecten un área visible.
**Decisión.** PostgreSQL 17 + PostGIS, columna `geography(Point, 4326)` e índice GiST.
**Consulta del mapa público.**
```sql
SELECT id, description, radius_m, duration_type, expires_at, created_at,
       ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng
FROM outages
WHERE status = 'active'
  AND expires_at > now()
  AND ST_DWithin(location, ST_MakeEnvelope(:minLng, :minLat, :maxLng, :maxLat, 4326)::geography, :maxRadiusM)
  AND ST_DWithin(location, ST_MakeEnvelope(:minLng, :minLat, :maxLng, :maxLat, 4326)::geography, radius_m);
```
**Por qué el doble filtro.** La primera `ST_DWithin` usa el radio máximo (25 km, desde configuración) y el índice GiST descarta rápido todo lo que está lejos de la pantalla. La segunda es el filtro exacto por el radio real de cada corte. Así un corte de 20 km cuyo centro está fuera de la pantalla pero cuyo círculo sí se ve **no desaparece**.
**Alternativas descartadas.** Filtro por min/max de lat/lng precalculados (impreciso con radios grandes y más columnas que mantener); guardar el polígono con `ST_Buffer` y usar `ST_Intersects` (hay que recalcular el polígono al editar el radio). Si un día no hubiera PostGIS, la alternativa es la de columnas min/max con índice B-tree compuesto.
**Consecuencias.** SQL espacial crudo en pocas consultas, cubierto con tests. Orden lat/lng y unidades km/m se convierten en un solo lugar por lado (adaptador JS y backend), cubiertos con tests.

### ADR 03 — Expiración de reportes

**Contexto.** Los cortes de duración fija caducan solos; «Hasta que lo cierre» tiene un tope de seguridad de 72 h. El scheduler puede atrasarse.
**Decisión.** `expires_at` siempre definido + filtro en lectura + scheduler de respaldo:
1. `expires_at` se calcula al crear/editar: fija = creación + N h; «hasta que lo cierre» = creación + 72 h como máximo.
2. «Activo» se define **en la consulta**: `status = 'active' AND expires_at > now()` (scope `active()`).
3. Cada minuto, el scheduler encola un job que llama a la Action `ExpireOutage`, que persiste `status = 'expired'` solo para historial y estadísticas.

**Por qué.** Si el scheduler se cae dos horas, un corte vencido **nunca** se muestra como activo porque la lectura ya lo excluye. Cuando el scheduler vuelve, pone al día el estado guardado.
**Alternativas descartadas.** Solo scheduler que marca `expired` (si se atrasa, aparecen vencidos como activos); job retrasado por reporte con `delay` (al editar la duración hay que cancelar y re-encolar, frágil).

**Implementación (M05).**

- **La lectura manda, el job persiste.** `active()` filtra `expires_at > now()` y `due()` es su complemento exacto sobre las filas `status = 'active'`: `expires_at <= now()`. El borde es a propósito asimétrico: en el instante exacto `expires_at == now()` el corte ya no se lee activo y sí vencido (`>` en `active()`, `<=` en `due()`), así que ninguna fila queda fuera de los dos scopes.
- **El scheduler es respaldo, no la garantía.** `ExpireOutages` se registra cada minuto (`* * * * *`) con solapamiento acotado (`withoutOverlapping(10)`) y una sola instancia entre servidores (`onOneServer()`); el job es único con TTL acotado (`#[UniqueFor(300)]`). Los locks son higiene de infraestructura: aunque fallen, el `UPDATE` es idempotente y la lectura ya excluía el corte.
- **`updated_at` registra la transición.** El `UPDATE` masivo pone `status = 'expired'` y Eloquent agrega `updated_at = now()` solo a las filas que matchearon; `expires_at`, `created_at` y `closed_at` no se tocan. La segunda corrida no matchea nada: no cambia ningún `updated_at` ni ningún estado.
- **La etiqueta sale del estado efectivo.** `isActive()` / `effectiveStatus()` presentan como `Expired` un corte vencido aunque el job todavía no haya corrido; nunca se muestra «activo» leyendo `status` solo.


### ADR 04 — Reportes duplicados

**Decisión.** Se permite la superposición y se avisa al usuario: al elegir el punto, si hay cortes activos que lo cubren, se muestra «Ya hay N cortes reportados en esta zona». La superposición translúcida comunica intensidad (más reportes = rojo más intenso).
**Por qué.** Fusionar rompe la propiedad del reporte (¿de quién es? ¿qué duración gana? ¿quién lo cierra?) y bloquear frustra reportes legítimos (un corte puede ser más grande que el previo). Agrupar es presentación (clustering), no datos.
**Compromisos.** Siguen existiendo superposiciones; el aviso no muestra datos del autor. Queda abierta la puerta a la confirmación de la comunidad (extra B2).

### ADR 05 — Proveedor de mapas y clave

**Decisión.** Leaflet + teselas de OpenStreetMap, sin clave obligatoria, encapsulado en `<x-map>` y un adaptador JS propio.
**Por qué.** No requiere facturación (los evaluadores no deben pagar) y `L.circle` trabaja en metros de forma nativa. El adaptador permite cambiar a un proveedor de teselas con clave (MapTiler, Stadia) sin tocar las pantallas.
**Clave (si se usa un proveedor con clave).** Se inyecta en **runtime** desde `config()` como `data-*` en el componente Blade, no como `VITE_*`. Ventaja: una sola imagen Docker sirve para todos los entornos y rotar la clave no exige reconstruir. Desventaja: hay que pasarla por el layout en cada render.
**Restricción en producción.** La clave de navegador es pública igual: se restringe por HTTP referrer/dominio, se limita a las APIs usadas y se configuran cuotas y alertas.
**Política de teselas.** `tile.openstreetmap.org` no es para producción con mucho tráfico; en producción se cambia a un proveedor de teselas pago desde el adaptador. Se mantiene la atribución visible a OpenStreetMap.
**Encapsulamiento.** Ninguna vista ni componente Livewire usa el SDK de Leaflet directamente: solo el adaptador.

### ADR 06 — Frontend: componentes Livewire, estado y adaptador del mapa

**Decisión.** Componentes Livewire basados en clases + Form Objects; layouts y componentes Blade reutilizables; el estado efímero vive en el cliente (adaptador del mapa; Alpine en el formulario).
**Dónde vive el estado.**
- **Livewire:** el formulario y la persistencia (campos validados, envío a la Action).
- **Adaptador del mapa (sin `Alpine.data`, D82):** el estado efímero del mapa (posición del marcador, radio de vista previa) vive en la instancia JS del adaptador. La vista previa del radio se actualiza en el cliente, sin ida y vuelta al servidor.
- **Alpine:** el estado efímero del formulario (M09).
- **Al guardar:** el formulario sincroniza con el Form Object de Livewire (`$wire`), que valida y persiste.
**Estabilidad ante re-render.** El contenedor del mapa usa `wire:ignore`; el adaptador se inicializa de forma idempotente y expone `destroy()`. La comunicación adaptador↔Livewire es explícita: eventos del adaptador (`map:point-selected`, `map:radius-changed`) y propiedades enlazadas, documentadas en el propio componente.
**Por qué no `wire:model.live` en el radio.** Cada movimiento del slider haría una petición y rompería el requisito de vista previa inmediata sin servidor.

### ADR 07 — Cómo obtiene los datos el mapa público

**Decisión.** Endpoint JSON de solo lectura `GET /api/v1/outages?bbox=…`, consumido por el adaptador con `fetch`.
**Por qué no una acción de Livewire.** Cada poll de Livewire hidrata y deshidrata todo el estado del componente (caro), los datos pasan por el snapshot del componente (riesgo de PII) y es difícil de cachear. El endpoint es stateless, cacheable y documentable con OpenAPI.
**Polling.** Intervalo desde configuración; recarga con debounce al mover o hacer zoom; se pausa cuando la pestaña está oculta (Page Visibility API).
**Caché.** Redis con clave por bbox redondeado y TTL corto, más cabeceras HTTP de caché. El `throttle` es por IP.
**Salida.** `JsonResource` con lista blanca de campos; nunca datos personales.

### ADR 08 — Zona horaria

**Decisión.** Todo en UTC en la base de datos y en la aplicación. El servidor renderiza `<time datetime="2026-12-17T10:00:00Z">` y el navegador lo muestra en la zona del usuario con `Intl.DateTimeFormat().resolvedOptions().timeZone`. Fallback: UTC.
**Por qué.** Es exacta, gratis y funciona para invitados; la alternativa (preferencia en el perfil o geolocalización por IP) tiene fricción o es imprecisa. El primer render del servidor no conoce la zona del usuario, por eso el formateo es en el cliente.

### ADR 09 — Identificadores públicos

**Decisión.** ULID para los reportes.
**Por qué.** Evita enumerar `/reports/1, /2, /3` y no revela el volumen de datos. Ordenable por tiempo, a diferencia de un UUID v4.

### ADR 10 — Contraste del acento en el sistema de diseño

**Contexto.** El enunciado fija `--color-accent: #E5484D` (§6.1) y a la vez pide el número de paso "monoespaciado pequeño en `--color-accent`" (§6.3) y "contraste suficiente" (línea 240). Medido: acento sobre blanco = 3.91:1, sobre accent-soft = 3.43:1; WCAG AA pide 4.5:1 para texto normal (3:1 solo para texto grande o elementos no textuales).
**Decisión.** Se mantiene el valor exacto del enunciado. Donde el texto no tiene que ser acento se recombina la paleta: botón `#111` sobre acento (4.82), tag y error `#111` sobre accent-soft (16.53), enlaces `#111` (18.88), hover del botón en accent-soft con ring de acento (16.53). El número de paso queda en acento (3.91:1), documentado como limitación conocida.
**Alternativas descartadas.** Agrandar el número (rompe "pequeño"); oscurecer el acento a `#D93A40` (4.54) o `#C73338` (5.30) (rompe el valor pedido); cambiar el color del número (rompe "en acento").
**Consecuencias.** Es la única limitación de contraste del sistema. Está repetida en `app.css`, `DECISIONES.md` (D35) y `defensa/modulos/M07.md`.

## 7. Consideraciones de seguridad

- **CSRF:** el middleware `PreventRequestForgery` revisa el origen de la petición (`Sec-Fetch-Site`) y, si eso no alcanza, exige el token (`@csrf`) en todos los formularios. Un token inválido responde 419, con su página de error.
- **Sesión:** guard `web` por sesión, sesiones en Redis; regeneración al autenticar (Fortify), cookies `HttpOnly`, `SameSite=Lax` y `Secure` según `SESSION_SECURE_COOKIE` (solo HTTPS).
- **Límites de solicitudes de auth:** 5 POST/min por IP en login y registro, con la clave solo en la IP; `X-Forwarded-For` se ignora salvo que `TRUSTED_PROXIES` declare un proxy propio (D60, D61).
- **Redirección solo interna:** tras login y registro, el destino es `/` o la URL propia guardada por `intended()`; ningún `?redirect=` externo influye (S13, D43).
- **Enumeración de usuarios:** el login da el mismo mensaje para email inexistente y clave incorrecta; el registro sí revela si un email existe (limitación documentada, S12), limitada a 5 intentos por minuto.
- **Doble envío:** estado «Enviando…» en el cliente (D90, D92), `unique` en el email y límite por IP. Riesgo residual R7: dos registros casi simultáneos desde pestañas distintas pueden chocar con el índice (error, no cuenta duplicada).
- **Livewire, estado modificable por el cliente:** los IDs viajan con `#[Locked]` y cada acción llama `$this->authorize()` con la Policy **antes** de tocar el modelo. Hay tests que manipulan el estado del componente y esperan 403.
- **Autorización en el servidor para todas las acciones** (Livewire, POST y JSON), no solo en `mount()` ni en el middleware de la ruta.
- **Límites de abuso en la Action** (M04, D12, L158-161): los dos límites de creación viven dentro de `CreateOutage`, en la misma transacción que cuenta e inserta, así que cualquier punto de entrada (acción de Livewire, POST o JSON) los hereda sin repetir código.
  - **Rate limit por hora:** clave por usuario `outages:create:{user_id}`, ventana de 3600 s, máximo `config('outages.max_per_hour')` (5 por defecto). Se chequea con `RateLimiter::tooManyAttempts` dentro del lock y se consume con `hit($key, 3600)` **solo tras crear con éxito** (D26): un rechazo no gasta cupo.
  - **Máximo de activos:** se cuenta con el scope `Outage::active()` (`status = active AND expires_at > now()`), nunca con `status` solo, contra `config('outages.max_active')` (3 por defecto).
  - **Serialización por usuario (REQ-11, D129):** dentro de la transacción se bloquea la fila del usuario (`User::whereKey(...)->lockForUpdate()`); el segundo envío simultáneo espera, y al entrar ve el `hit()` y las filas del primero. El lock por usuario garantiza por diseño que dos peticiones concurrentes no superen el máximo; la verificación manual de la carrera queda pendiente (defensa M04 §5). Usuarios distintos no se bloquean entre sí.
  - **Configuración por entorno:** ambos valores salen de `config/outages.php` (`env()` solo en `config/`, PHP-10) y un valor menor que 1 **falla cerrado** (rechaza toda creación, D133).
  - **Errores:** se lanza `OutageLimitExceeded` (base) con `userMessage()` y `status()`; `TooManyOutages` responde `429` + `Retry-After`, `TooManyActiveOutages` responde `422`. La UI (M09) mostrará el mensaje en línea (captura la base); un POST HTML vuelve al formulario con el error en `limit`; en JSON lo pinta el render global de `bootstrap/app.php`, que no responde JSON a las peticiones de Livewire (el header que use Livewire, hoy `X-Livewire`, a confirmar en M09: Livewire todavía no está instalado).
- **Sin PII expuesta:** el mapa público no pasa datos por Livewire; el JSON usa `JsonResource` con lista blanca. Test que busca nombre, correo y `user_id` en el HTML y en el JSON.
- **XSS:** la descripción se inserta como texto en el detalle del mapa, nunca como HTML.
- **Secretos:** `.env` ignorado desde el primer commit; `.env.example` sin valores reales; revisión de `git status` antes de cada commit.
- **Asignación masiva:** `$fillable` explícito o atributos no asignables; el `user_id` y el estado se fijan en la Action, nunca desde el request.

## 8. Consideraciones de escalabilidad

Escenario: 100.000 usuarios activos durante un apagón en toda la ciudad.

- **Polling del mapa:** es la carga dominante. Se mitiga con caché Redis por bbox redondeado y TTL corto, cabeceras HTTP de caché, pausa con la pestaña oculta y un intervalo configurable. El endpoint además acota con un tope de resultados (`MAP_MAX_RESULTS`) y un throttle por IP (`MAP_THROTTLE_PER_MINUTE`), así que un bbox válido no puede inflar la carga. Con WebSockets (Reverb, extra B1) se dejaría de hacer polling.
- **Endpoint JSON:** stateless, se escala horizontalmente detrás de Nginx; se puede servir desde réplicas de lectura de Postgres. Devuelve solo el área visible, con proyección explícita y sin datos personales.
- **PHP-FPM:** escalar réplicas horizontalmente; las sesiones en Redis permiten balancear sin afinidad de sesión.
- **Base de datos:** réplicas de lectura para las consultas del mapa; el índice GiST y el bbox acotan las filas; partición futura por fecha si la tabla histórica crece.
- **Workers y scheduler:** colas en Redis; varios workers para la expiración. Horizon como mejora documentada, no necesaria para la prueba.
- **Livewire:** menos round-trips cuanto menos estado por componente; las pantallas de escritura son pocas por usuario.
- **Teselas OSM:** con alto tráfico se cambia a un proveedor de teselas desde el adaptador (ver ADR 05).

## 9. Estado del documento

- [x] Diagrama del sistema
- [x] Diagrama de capas
- [x] Modelo de datos (ERD e índices)
- [x] Superficie HTTP
- [x] ADR 01–10
- [x] Seguridad y escalabilidad
- [x] Contraste con la sección 7.2 del enunciado (M00)
- [x] Tabla de rutas final y colección OpenAPI (M06/M11) — la API pública está documentada en `docs/openapi.yaml` y enlazada desde §5; M11 la validó al cierre
- [x] Suposiciones y limitaciones (README, M11)
