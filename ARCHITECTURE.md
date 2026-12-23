# ARCHITECTURE.md

> Living document. It starts in M00 as a draft and is completed as each module progresses.
> Status: **final** (Dec 23, 2026): diagrams, data model, HTTP surface, ADRs, security and scalability reviewed against the delivered code.

## 1. Overview

A single Laravel application (monolith) that serves the public power outage map, the report and outage management by registered users, and a read-only JSON endpoint for the public map. Blade + Livewire + Alpine.js on the frontend, Vite for assets, everything containerized with Docker Compose.

| Layer | Choice |
|---|---|
| PHP / Laravel | PHP 8.3+ · Laravel 13 |
| UI | Blade + Livewire 4 + Alpine.js, Tailwind CSS v4 |
| Database | PostgreSQL 17 + PostGIS 3 |
| Cache / sessions / queues | Redis |
| Map | Leaflet + OpenStreetMap tiles (no key) |
| Web server | Nginx + PHP-FPM |
| Tests | PHPUnit 12 against real PostgreSQL |

## 2. System diagram

`docker-compose.yml` services and how they communicate:

```mermaid
flowchart LR
    U["User / Guest<br/>(browser)"]

    subgraph DC["Docker Compose"]
        N["nginx<br/>:80 · assets from public/"]
        A["app<br/>PHP-FPM"]
        W["worker<br/>queue:work redis"]
        S["scheduler<br/>schedule:work"]
        P[("PostgreSQL 17<br/>+ PostGIS")]
        R[("Redis<br/>sessions · cache · queues")]
    end

    U -->|"HTTP"| N
    N -->|"FastCGI"| A
    N -->|"HTML, CSS, JS, icons"| U
    A --> P
    A --> R
    W --> P
    W --> R
    S --> P
    S --> R
```

- `app`, `worker` and `scheduler` use **the same image** with a different `command`.
- `nginx` is a separate image: it serves `public/` copied from the build stage (no volumes that keep stale assets).
- `app` does not talk to the database until its `healthcheck` is green (`depends_on: condition: service_healthy`).
- Postgres and Redis persist in named volumes.
- The `app-key` volume shares the `APP_KEY` between `app`, `worker` and `scheduler` when the environment does not define it.

## 3. Layers and request flow

```mermaid
flowchart TD
    REQ["HTTP request"] --> RT["routes/web.php · routes/api.php"]
    RT --> MW["Middleware<br/>auth · guest · throttle · CSRF"]
    MW --> LW["Livewire component<br/>(full page)"]
    MW --> CT["Controller / JSON endpoint"]

    LW --> FO["Form Object<br/>+ shared rules"]
    FO --> ACT["Action / Service<br/>CreateOutage · UpdateOutage · CloseOutage · ExpireOutage"]
    CT --> ACT

    ACT --> POL["Policy"]
    ACT --> MOD["Eloquent model<br/>(scopes, casts, enums)"]
    ACT --> LIM["Abuse limits<br/>(RateLimiter + max. active)"]
    MOD --> DB[("PostgreSQL + PostGIS")]

    SCH["Scheduler (every minute)"] --> JOB["Expiration job"]
    JOB --> ACT

    CT --> RES["API Resource<br/>(field allowlist)"]
    RES --> MAP["Map adapter<br/>(fetch + Leaflet)"]
    LW --> VIEW["Blade + Alpine"]
    VIEW --> MAP
```

Layer rules:

- **No business logic or queries in Blade.** Views receive data already prepared.
- Livewire components and controllers are thin: they validate, authorize and delegate to an Action.
- Actions are the only place where an outage is created, edited, closed or expired. Livewire, jobs and commands use them.
- Abuse limits live inside the Action, not in route middleware (Livewire actions do not go through the route).

## 4. Data model

```mermaid
erDiagram
    USERS ||--o{ OUTAGES : "reports"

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
        timestamp expires_at "always set, UTC"
        timestamp closed_at "nullable"
        timestamp created_at
        timestamp updated_at
    }
```

Modeling notes:

- `outages.id` is a **ULID** (it cannot be enumerated as `/1, /2, /3` and does not reveal volume).
- `location` is `geography(Point, 4326)`: distances in real meters on the sphere.
- `radius_m` in meters (the UI works in km and converts in a single place).
- `status` and `duration_type` are PHP enums backed by `CHECK`/varchar.
- `expires_at` is **never** null: fixed duration = creation + N hours; "Until I close it" = creation + 72 hours.
- `created_at` is the outage start time (no `starts_at` column is added).
- Dates in UTC in the database and in the application; the browser displays them in the user's time zone.

Indexes of `outages`:

| Index | Type | Purpose |
|---|---|---|
| `id` | PK (ULID) | Routes and JSON |
| `user_id` | FK (no standalone index: covered by composites) | Referential integrity |
| `location` | **GiST** (`outages_location_gist`) | Filter by visible area and proximity (`ST_DWithin`) |
| `(status, expires_at)` | Composite B-tree | `active()` scope of the public map and expiration |
| `(user_id, status)` | Composite B-tree | Active count per user |
| `(user_id, created_at)` | Composite B-tree | Paginated "My reports" |

Infrastructure tables: `failed_jobs`. Sessions, cache and queues live in Redis (there are no `sessions`, `cache` or `jobs` tables).

## 5. HTTP surface

Pages and endpoints:

| Method | Route | Name | Auth | Purpose | Main response |
|---|---|---|---|---|---|
| GET | `/` | `home` | public | Landing page: hero, "how it works" and public map (M10) | `200` HTML |
| GET | `/mapa` | `outages.map` | public | Full public map with details | `200` HTML |
| GET | `/login` | `login` | `guest` | Log in form | `200` HTML · `302` if already logged in |
| POST | `/login` | `login.store` | `guest` + throttle | Fortify | `302` → home · `302` → login with error · `429` limit |
| GET | `/register` | `register` | `guest` | Registration form | `200` HTML · `302` if already logged in |
| POST | `/register` | `register.store` | `guest` + throttle | Fortify | `302` → home · `302` → register with errors · `429` limit |
| POST | `/logout` | `logout` | `auth` | Log out | `302` → home |
| GET | `/reports` | `reports.index` | `auth` | "My reports" (paginated) | `200` HTML · `302` → login |
| GET | `/reports/create` | `reports.create` | `auth` | Create outage | `200` HTML · `302` → login |
| GET | `/reports/{outage}/edit` | `reports.edit` | `auth` + Policy | Edit own outage | `200` HTML · `403` not owner · `404` not found |
| GET | `/api/v1/outages?bbox=…` | `api.v1.outages.index` | public + throttle per IP | Active outages in the visible area | `200` JSON `{data: […]}` · `422` invalid bbox · `429` limit |

Uniform JSON error format for any endpoint: `{"message": "…", "errors": {"field": ["…"]}}` (no stack traces or internal data).

Livewire actions that modify data (not routes, but still entry points):

| Component | Action | Authorization | Limits | Main response |
|---|---|---|---|---|
| Create outage | `save()` | `auth` + Policy `create` | Hourly rate limit + max active, inside the Action | Re-render with inline errors or redirect to "My reports"; excess shows the limit message |
| My reports / edit | `update()` | Policy `update` **inside the action** + `#[Locked]` on the ID | The outage must still be active | Re-render with the new expiry or validation errors |
| My reports | `close()` | Policy `close` inside the action | The outage must still be active | Re-render with `closed` status ("Power is back") |

The JSON endpoint returns only: public `id`, `lat`, `lng`, `radius_m`, `started_at`, `expires_at`, `duration_type`, `description`. Never `user_id`, name or email.

JSON endpoint contract: [`docs/openapi.yaml`](docs/openapi.yaml) (OpenAPI 3.1: `bbox` parameters and limits, response schema, `200`/`422`/`429`/`500` codes and headers).

## 6. Architecture Decision Records (ADR)

### ADR 01 — Authentication: headless Fortify + own views

**Context.** The brief (L62) allows the official starter kit or Fortify and asks for a justification. The application needs registration, login and logout with a session guard; the scope of M02 is only that (L107).

**Decision.** Laravel Fortify in headless mode, pinned to `~1.36.0`, with our own routes declared in `routes/web.php` and our own Blade screens. No starter kit.

**Why Fortify and not the starter kit.** The Livewire starter kit already uses Fortify underneath, but adds Flux UI, 2FA, profile settings and teams: screens and dependencies nobody asked for, which we would have to explain line by line and restyle to the brief's tokens. With Fortify alone, the security backend is the proven one and the UI is the minimum that meets the visual guidelines.

**Why `~1.36.0` (D59).** 1.36.2 is the last version without passkeys and declares Laravel 13 support. With an open version, `composer require` installs 22 packages; with the pin, 5. Passkeys bring dependencies and code we don't use and could not defend within the test's time frame. The `~` accepts 1.36 patches but does not jump to 1.37, which introduces `laravel/passkeys`. If a security advisory appears, the pin is reviewed.

**Routes and views.** Five named routes: `GET/POST /login` (`login`, `login.store`), `GET/POST /register` (`register`, `register.store`) and `POST /logout` (`logout`); the home is `home`. The four guest ones carry `guest`; `logout`, `auth`. `Fortify::ignoreRoutes()` in `FortifyServiceProvider::register()` skips the package routes, and `loginView()`/`registerView()` point to the Blade views. They are native POSTs with full page reload: no client-side trusted state and no `hidden` fields except the CSRF token.

**Validation (D53).** The registration rules live in the `CreateNewUser` Action, not in another layer: they are also used outside HTTP (L173 allows objects or custom validation rules) and are not duplicated (D11). Login uses the Fortify pipeline, which only requires email and password and returns the same error for a non-existent email and an incorrect password (REQ-08, S12). The email is stored and compared in lowercase (`lowercase_usernames`, D56), and non-text values, null bytes and invalid UTF-8 are rejected before touching the database (D70, D71).

**Sessions and cookies (L180).** `web` guard with sessions, sessions stored in Redis (`SESSION_DRIVER=redis`; `array` in tests). `config/session.php` is not modified: `HttpOnly` and `SameSite=Lax` are its default values, and `Secure` comes from `SESSION_SECURE_COOKIE` (active only behind HTTPS, because over local HTTP the cookie would not be sent). Fortify regenerates the session on authentication (login and registration), and logout invalidates it and regenerates the CSRF token.

**Trusted proxies (D60).** `config/trustedproxy.php` reads `TRUSTED_PROXIES`, empty by default. Nginx speaks FastCGI and forwards the client's `X-Forwarded-For`: if any header were trusted, a client could fake its IP and bypass the limit. It is configured only behind a proxy of our own; Nginx is not touched.

**Request limits (L162, D61).** The login and registration POSTs have 5 per minute per IP: `RateLimiter::for('login'|'register')` in the provider and `throttle:` on each route. The key is only the IP, so changing the email does not bypass the limit, and users behind the same NAT share the quota. Fortify does not limit registration by default, which is why it is added per route.

**No "remember me" (D42).** The screen does not offer the checkbox and no remember cookie is added.

**Double submit (D63, amended by D90 and D92).** When a POST form is submitted, `app.js` disables the button and shows "Sending…"; if navigation does not happen, it is restored after 15 s, and `pageshow` recovers it from the bfcache. It is progressive enhancement: without JS the form works the same. In addition, registration has `unique` on the email and both POSTs have a 5/min limit, so a double submit does not duplicate accounts or escape the limit: the second one gets a validation error or 429. Residual risk (R7): two nearly simultaneous registrations from different tabs could both pass the `unique` check and the second would collide with the database index; that gives an error, never a duplicate account.

**Consequences.** The screens must be written and the limit on both routes maintained; the Fortify pin is reviewed on security advisories; without configured proxies, the limit is global behind a load balancer.

### ADR 02 — Database and geographic queries

**Context.** We need circles (center + radius) that intersect a visible area.
**Decision.** PostgreSQL 17 + PostGIS, `geography(Point, 4326)` column and GiST index.
**Public map query.**
```sql
SELECT id, description, radius_m, duration_type, expires_at, created_at,
       ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng
FROM outages
WHERE status = 'active'
  AND expires_at > now()
  AND ST_DWithin(location, ST_MakeEnvelope(:minLng, :minLat, :maxLng, :maxLat, 4326)::geography, :maxRadiusM)
  AND ST_DWithin(location, ST_MakeEnvelope(:minLng, :minLat, :maxLng, :maxLat, 4326)::geography, radius_m);
```
**Why the double filter.** The first `ST_DWithin` uses the maximum radius (25 km, from configuration) and the GiST index quickly discards everything far from the screen. The second is the exact filter by each outage's real radius. This way an outage of 20 km whose center is outside the screen but whose circle is visible **does not disappear**.
**Discarded alternatives.** Filtering by precomputed min/max lat/lng (imprecise with large radii and more columns to maintain); storing the polygon with `ST_Buffer` and using `ST_Intersects` (the polygon must be recalculated when the radius is edited). If PostGIS were ever unavailable, the alternative is min/max columns with a composite B-tree index.
**Consequences.** Raw spatial SQL in a few queries, covered by tests. lat/lng order and km/m units are converted in a single place per side (JS adapter and backend), covered by tests.

### ADR 03 — Report expiration

**Context.** Fixed-duration outages expire on their own; "Until I close it" has a 72 h safety cap. The scheduler can fall behind.
**Decision.** `expires_at` always set + filter on read + backup scheduler:
1. `expires_at` is computed on create/edit: fixed = creation + N h; "until closed" = creation + 72 h at most.
2. "Active" is defined **in the query**: `status = 'active' AND expires_at > now()` (`active()` scope).
3. Every minute, the scheduler queues a job that calls the `ExpireOutage` Action, which persists `status = 'expired'` only for history and statistics.

**Why.** If the scheduler goes down for two hours, an expired outage is **never** shown as active because the read already excludes it. When the scheduler comes back, it brings the stored status up to date.
**Discarded alternatives.** Scheduler-only that marks `expired` (if it falls behind, expired outages appear as active); a per-report delayed job with `delay` (editing the duration requires cancelling and re-queuing, which is fragile).

**Implementation (M05).**

- **The read rules, the job persists.** `active()` filters `expires_at > now()` and `due()` is its exact complement over the `status = 'active'` rows: `expires_at <= now()`. The boundary is deliberately asymmetric: at the exact instant `expires_at == now()` the outage is no longer read as active and is read as expired (`>` in `active()`, `<=` in `due()`), so no row falls outside both scopes.
- **The scheduler is a backup, not the guarantee.** `ExpireOutages` is registered every minute (`* * * * *`) with bounded overlap (`withoutOverlapping(10)`) and a single instance across servers (`onOneServer()`); the job is unique with a bounded TTL (`#[UniqueFor(300)]`). Locks are infrastructure hygiene: even if they fail, the `UPDATE` is idempotent and the read already excluded the outage.
- **`updated_at` records the transition.** The bulk `UPDATE` sets `status = 'expired'` and Eloquent adds `updated_at = now()` only to the rows that matched; `expires_at`, `created_at` and `closed_at` are not touched. A second run matches nothing: it changes no `updated_at` and no status.
- **The label comes from the effective status.** `isActive()` / `effectiveStatus()` present an expired outage as `Expired` even if the job has not run yet; "active" is never shown by reading `status` alone.


### ADR 04 — Duplicate reports

**Decision.** Overlap is allowed and the user is warned: when picking the point, if there are active outages covering it, "There are already N outages reported in this area" is shown. Translucent overlap conveys intensity (more reports = more intense red).
**Why.** Merging breaks report ownership (whose is it? which duration wins? who closes it?) and blocking frustrates legitimate reports (an outage may be larger than the previous one). Grouping is presentation (clustering), not data.
**Trade-offs.** Overlaps still exist; the warning does not show the author's data. The door stays open for community confirmation (extra B2).

### ADR 05 — Map provider and key

**Decision.** Leaflet + OpenStreetMap tiles, no mandatory key, encapsulated in `<x-map>` and our own JS adapter.
**Why.** It requires no billing (evaluators should not pay) and `L.circle` works in meters natively. The adapter allows switching to a keyed tile provider (MapTiler, Stadia) without touching the screens.
**Key (if a keyed provider is used).** It is injected at **runtime** from `config()` as `data-*` on the Blade component, not as `VITE_*`. Advantage: a single Docker image serves all environments and rotating the key does not require a rebuild. Disadvantage: it must be passed through the layout on every render.
**Production restriction.** The browser key is public anyway: it is restricted by HTTP referrer/domain, limited to the APIs used, and quotas and alerts are configured.
**Tile policy.** `tile.openstreetmap.org` is not for production with high traffic; in production, switch to a paid tile provider from the adapter. The visible attribution to OpenStreetMap is kept.
**Encapsulation.** No view or Livewire component uses the Leaflet SDK directly: only the adapter.

### ADR 06 — Frontend: Livewire components, state and map adapter

**Decision.** Class-based Livewire components + Form Objects; reusable Blade layouts and components; ephemeral state lives on the client (map adapter; Alpine in the form).
**Where state lives.**
- **Livewire:** the form and persistence (validated fields, submission to the Action).
- **Map adapter (without `Alpine.data`, D82):** the map's ephemeral state (marker position, preview radius) lives in the adapter's JS instance. The radius preview is updated on the client, without a round trip to the server.
- **Alpine:** the form's ephemeral state (M09).
- **On save:** the form syncs with the Livewire Form Object (`$wire`), which validates and persists.
**Stability across re-renders.** The map container uses `wire:ignore`; the adapter initializes idempotently and exposes `destroy()`. Adapter↔Livewire communication is explicit: adapter events (`map:point-selected`, `map:radius-changed`) and bound properties, documented in the component itself.
**Why not `wire:model.live` on the radius.** Every slider movement would make a request and would break the requirement of an immediate server-free preview.

### ADR 07 — How the public map gets its data

**Decision.** Read-only JSON endpoint `GET /api/v1/outages?bbox=…`, consumed by the adapter with `fetch`.
**Why not a Livewire action.** Every Livewire poll hydrates and dehydrates the entire component state (expensive), the data goes through the component snapshot (PII risk) and it is hard to cache. The endpoint is stateless, cacheable and documentable with OpenAPI.
**Polling.** Interval from configuration; reload with debounce when panning or zooming; paused when the tab is hidden (Page Visibility API).
**Cache.** Redis with a key per rounded bbox and a short TTL, plus HTTP cache headers. The `throttle` is per IP.
**Output.** `JsonResource` with an allowlist of fields; never personal data.

### ADR 08 — Time zone

**Decision.** Everything in UTC in the database and in the application. The server renders `<time datetime="2026-12-17T10:00:00Z">` and the browser displays it in the user's time zone with `Intl.DateTimeFormat().resolvedOptions().timeZone`. Fallback: UTC.
**Why.** It is exact, free and works for guests; the alternative (profile preference or IP geolocation) has friction or is imprecise. The server's first render does not know the user's time zone, which is why formatting happens on the client.

### ADR 09 — Public identifiers

**Decision.** ULIDs for reports.
**Why.** It avoids enumerating `/reports/1, /2, /3` and does not reveal data volume. Sortable by time, unlike a UUID v4.

### ADR 10 — Accent contrast in the design system

**Context.** The brief sets `--color-accent: #E5484D` (§6.1) and also asks for the step number as "small monospace in `--color-accent`" (§6.3) and "sufficient contrast" (line 240). Measured: accent on white = 3.91:1, on accent-soft = 3.43:1; WCAG AA requires 4.5:1 for normal text (3:1 only for large text or non-text elements).
**Decision.** The exact value from the brief is kept. Where the text does not have to be the accent, the palette is recombined: button `#111` on accent (4.82), tag and error `#111` on accent-soft (16.53), links `#111` (18.88), button hover on accent-soft with accent ring (16.53). The step number stays in accent (3.91:1), documented as a known limitation.
**Discarded alternatives.** Enlarging the number (breaks "small"); darkening the accent to `#D93A40` (4.54) or `#C73338` (5.30) (breaks the requested value); changing the number's color (breaks "in accent").
**Consequences.** It is the only contrast limitation of the system. It is repeated in `app.css`, `DECISIONES.md` (D35) and `defensa/modulos/M07.md`.

## 7. Security considerations

- **CSRF:** the `PreventRequestForgery` middleware checks the request origin (`Sec-Fetch-Site`) and, if that is not enough, requires the token (`@csrf`) in all forms. An invalid token responds 419, with its error page.
- **Session:** `web` guard with sessions, stored in Redis; regeneration on authentication (Fortify), `HttpOnly`, `SameSite=Lax` and `Secure` cookies according to `SESSION_SECURE_COOKIE` (HTTPS only).
- **Auth request limits:** 5 POST/min per IP on login and registration, keyed on IP only; `X-Forwarded-For` is ignored unless `TRUSTED_PROXIES` declares a proxy of our own (D60, D61).
- **Internal-only redirect:** after login and registration, the destination is `/` or the own URL stored by `intended()`; no external `?redirect=` has any effect (S13, D43).
- **User enumeration:** login gives the same message for a non-existent email and an incorrect password; registration does reveal whether an email exists (documented limitation, S12), limited to 5 attempts per minute.
- **Double submit:** "Sending…" state on the client (D90, D92), `unique` on the email and per-IP limit. Residual risk R7: two nearly simultaneous registrations from different tabs may collide on the index (error, not a duplicate account).
- **Livewire, client-modifiable state:** IDs travel with `#[Locked]` and every action calls `$this->authorize()` with the Policy **before** touching the model. There are tests that tamper with the component state and expect 403.
- **Server-side authorization for all actions** (Livewire, POST and JSON), not only in `mount()` or the route middleware.
- **Abuse limits in the Action** (M04, D12, L158-161): both creation limits live inside `CreateOutage`, in the same transaction that counts and inserts, so any entry point (Livewire action, POST or JSON) inherits them without repeating code.
  - **Hourly rate limit:** per-user key `outages:create:{user_id}`, 3600 s window, maximum `config('outages.max_per_hour')` (5 by default). Checked with `RateLimiter::tooManyAttempts` inside the lock and consumed with `hit($key, 3600)` **only after a successful creation** (D26): a rejection does not spend quota.
  - **Max active:** counted with the `Outage::active()` scope (`status = active AND expires_at > now()`), never with `status` alone, against `config('outages.max_active')` (3 by default).
  - **Per-user serialization (REQ-11, D129):** inside the transaction the user's row is locked (`User::whereKey(...)->lockForUpdate()`); a second simultaneous submission waits, and on entry it sees the `hit()` and the first one's rows. The per-user lock guarantees by design that two concurrent requests cannot exceed the maximum; different users do not block each other.
  - **Per-environment configuration:** both values come from `config/outages.php` (`env()` only in `config/`, PHP-10) and a value below 1 **fails closed** (rejects every creation, D133).
  - **Errors:** `OutageLimitExceeded` (base) is thrown with `userMessage()` and `status()`; `TooManyOutages` responds `429` + `Retry-After`, `TooManyActiveOutages` responds `422`. The UI (M09) will show the message inline (it catches the base); an HTML POST returns to the form with the error in `limit`; in JSON it is rendered by the global render in `bootstrap/app.php`, which does not respond with JSON to Livewire requests (the `X-Livewire` header).
- **No exposed PII:** the public map does not pass data through Livewire; the JSON uses `JsonResource` with an allowlist. Test that searches for name, email and `user_id` in the HTML and in the JSON.
- **XSS:** the description is inserted as text in the map detail, never as HTML.
- **Secrets:** `.env` ignored from the first commit; `.env.example` without real values; `git status` review before each commit.
- **Mass assignment:** explicit `$fillable` or non-assignable attributes; `user_id` and status are set in the Action, never from the request.

## 8. Scalability considerations

Scenario: 100.000 active users during a citywide blackout.

- **Map polling:** it is the dominant load. It is mitigated with a Redis cache per rounded bbox and short TTL, HTTP cache headers, pausing when the tab is hidden and a configurable interval. The endpoint also caps results (`MAP_MAX_RESULTS`) and throttles per IP (`MAP_THROTTLE_PER_MINUTE`), so a valid bbox cannot inflate the load. With WebSockets (Reverb, extra B1) polling would be dropped.
- **JSON endpoint:** stateless, scales horizontally behind Nginx; can be served from Postgres read replicas. Returns only the visible area, with explicit projection and no personal data.
- **PHP-FPM:** scale replicas horizontally; sessions in Redis allow balancing without session affinity.
- **Database:** read replicas for map queries; the GiST index and the bbox limit the rows; future partitioning by date if the history table grows.
- **Workers and scheduler:** queues in Redis; several workers for expiration. Horizon as a documented improvement, not needed for the test.
- **Livewire:** fewer round-trips the less state per component; write screens are few per user.
- **OSM tiles:** under high traffic, switch to a tile provider from the adapter (see ADR 05).

## 9. Document status

- [x] System diagram
- [x] Layer diagram
- [x] Data model (ERD and indexes)
- [x] HTTP surface
- [x] ADR 01–10
- [x] Security and scalability
- [x] Contrast check against section 7.2 of the brief (M00)
- [x] Final route table and OpenAPI collection (M06/M11) — the public API is documented in `docs/openapi.yaml` and linked from §5; M11 validated it at close
- [x] Assumptions and limitations (README, M11)
