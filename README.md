# Power outage map

Laravel application to report and view power outages on a map. An outage is a
circle (center + radius in meters) with a duration: by hours or "Until I close it".

- **Backend:** PHP 8.4, Laravel 13, PostgreSQL 17 + PostGIS, Redis (sessions, cache and queues).
- **Frontend:** Blade + Livewire 4 + Alpine.js, Tailwind CSS v4, Leaflet + OpenStreetMap.
- **Authentication:** Laravel Fortify in headless mode with custom Blade views.
- **Infrastructure:** Docker Compose (PHP-FPM app, Nginx, worker, scheduler, PostgreSQL, Redis).

The project was built in modules (12, from M00 to M11), each with its own branch and pull
request. The public map, the report screens and the JSON API are implemented, and
this README is finalized together with the delivery.

## Prerequisites

- Docker Desktop with Docker Compose (Windows, macOS or Linux).
- PHP, Composer and Node are not needed on the host: everything runs in containers.

## Getting started with Docker

```powershell
# PowerShell (Windows)
# 1. Copy the environment variables file
Copy-Item .env.example .env

# 2. Build and start (development: mounted code + test tools)
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build

# 3. Create the tables and sample data
docker compose exec app php artisan migrate --seed
```

```bash
# bash (macOS, Linux or WSL)
cp .env.example .env
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build
docker compose exec app php artisan migrate --seed
```

Open <http://localhost:8080>.

- `docker-compose.dev.yml` mounts the code as a volume and adds the test tools
  (Pint, PHPStan); without that file the production image runs as is.
- The `APP_KEY` is not set by hand: on first start the entrypoint generates one and
  stores it in the `app-key` volume, shared by `app`, `worker` and `scheduler`.
- Port 8080 is published by the `web` service (Nginx) in `docker-compose.yml`.
- PostGIS is enabled in `docker/postgres/init.sql` for the `mapa` and `testing` databases; without that
  extension the `outages` migration fails (D125).
- `up -d --build` is required after touching `resources/`, `composer.json` or the
  `Dockerfile`: the compiled assets and `vendor` live inside the image.

## Demo credentials

The seeder creates two sample users:

| Email | Password |
|---|---|
| `test@example.com` | `password` |
| `demo@example.com` | `password` |

`demo@example.com` (and its sample outages) only exists in local and testing;
`test@example.com` is created in every environment. The demo user comes with seven outages:
five active, one "Until I close it" and one already closed.

Log in at <http://localhost:8080/login>. You can also create your own account at
<http://localhost:8080/register>.

## Useful commands

All of them run from the repo root, with the stack running:

```powershell
docker compose exec app php artisan test              # full suite (PHPUnit)
docker compose exec app php artisan test --filter=LoginTest
docker compose exec app ./vendor/bin/pint --test      # style
docker compose exec app ./vendor/bin/phpstan analyse   # static analysis
docker compose exec app composer check                # Pint + PHPStan + tests
```

The tests run against a real PostgreSQL, in the `testing` database (never against `mapa`),
configured in `phpunit.xml`.

### Scheduler and queues

The `scheduler` container runs `schedule:work` (wakes up every minute) and the `worker` runs
`queue:work` in a loop. To try them by hand:

```powershell
docker compose exec scheduler php artisan schedule:list             # scheduled tasks and next run
docker compose exec scheduler php artisan schedule:run              # run pending tasks now (expired outages: expires_at <= now())
docker compose exec worker php artisan queue:work redis --once      # process a single job from the queue
```

`schedule:list` shows `App\Jobs\ExpireOutages` with `* * * * *`: the expiration of
expired outages (ADR 03). `schedule:run` queues the job and `queue:work --once` processes it; if the
background `worker` has already taken it, the queue is empty and the command ends without printing anything.

If `schedule:run` responds `Skipping [...] because the command already ran on another
server` it is the `onOneServer()` lock: the background `schedule:work` ran the task in that
same minute. It is not an error; it is retried the next minute.

### Migrations and seeders

```powershell
docker compose exec app php artisan migrate --seed
```

`migrate:fresh --seed` **drops all tables and data** of the development database and
recreates them:

```powershell
docker compose exec app php artisan migrate:fresh --seed
```

It is needed, for example, after a schema change (in M02 the
`password_reset_tokens` table of the `users` migration) or to go back to the sample data.

### Installing a new package

`composer.json` and `composer.lock` are mounted, but `vendor` lives in the image:

```powershell
docker compose exec app composer require <package>
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build
```

### Frontend resources

The image compiles CSS and JS (`npm run build` in the Dockerfile, `assets` stage), so in
Docker `up -d --build` is enough. If you have Node 22 on the host, you can also run
`npm install` and `npm run build` locally.

## Map

The map uses **Leaflet + OpenStreetMap tiles**, no key required. There are two public pages:

- **`/` (home):** hero, "how it works" and a panel with the map.
- **`/mapa`:** the full public map, with the list and the detail of each outage.

Active outages are drawn as circles over the visible area: the adapter queries
the API using the viewport `bbox`, polls at a configurable interval, pauses it
when the tab is hidden, and reloads when panning or zooming. The detail opens on
click and the description is inserted as text, never as HTML.

If a keyed tile provider is used in production, the key is injected at runtime
from `config()` as a `data-*` attribute (never as `VITE_*`, which would bake it into the image)
and restricted by domain and quota. See ADR 05 in `ARCHITECTURE.md`.

## JSON API

```
GET /api/v1/outages?bbox=minLng,minLat,maxLng,maxLat
```

Returns the active outages whose circle intersects the visible area (PostGIS coordinate order
longitude first). It is public and read-only: it requires no authentication,
it has a per-IP request limit, a short cache and a results cap. It never returns
the author's personal data.

```powershell
curl.exe "http://localhost:8080/api/v1/outages?bbox=-58.45,-34.65,-58.30,-34.55"
```

The full contract (parameters, `bbox` limits, response schema and codes
`200`/`422`/`429`/`500`) is in [`docs/openapi.yaml`](docs/openapi.yaml), linked from
`ARCHITECTURE.md` §5. See ADR 07.

## Optional features

None: the extras (section 10 of the brief) are only done with everything mandatory
passing, and the mandatory scope is already delivered.

## Authentication

Five routes, declared in `routes/web.php` and named:

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/login` | `login` | `guest` |
| POST | `/login` | `login.store` | `guest` + `throttle:login` |
| GET | `/register` | `register` | `guest` |
| POST | `/register` | `register.store` | `guest` + `throttle:register` + `EnsureEmailIsString` |
| POST | `/logout` | `logout` | `auth` |

The home (`GET /`) and the map (`GET /mapa`) are public. There are no passkey, 2FA,
password confirmation, password recovery or email verification routes.

- **Views:** Blade with the design system components (`x-layouts.app`, `x-card`,
  `x-field`, `x-button`), inline errors in English, correct `autocomplete` and no
  "remember me".
- **Limits:** 5 `POST` per minute per IP on login and registration (the 6th returns 429).
  The limit is per IP on purpose: changing email does not get around it.
- **Sessions:** `web` guard with sessions in Redis (`redis` driver; `array` in tests). The
  cookie is `HttpOnly` and `SameSite=Lax`; `Secure` comes from `SESSION_SECURE_COOKIE`.
- **Registration:** validation lives in `app/Actions/Fortify/CreateNewUser.php` (rules in one
  place, reusable outside HTTP) and the messages in `lang/en/validation.php`.
- **Proxies:** `TRUSTED_PROXIES` is empty by default, so `X-Forwarded-For` is ignored
  and the IP cannot be spoofed to bypass the limit.

### Testing the 419 (CSRF) by hand

In PowerShell `curl` is an alias for `Invoke-WebRequest`: use `curl.exe`.

```powershell
curl.exe -i -X POST http://localhost:8080/login -d "email=x"
```

You should see `HTTP/1.1 419` and the "Session expired" page. Laravel 13 accepts without a token the
requests with `Sec-Fetch-Site: same-origin` (what the browser sends on a form
of its own), so this variant **does not** return 419; it returns 302 with the validation error:

```powershell
curl.exe -i -X POST http://localhost:8080/login -H "Sec-Fetch-Site: same-origin" -d "email=x"
```

### Git hook (Pint)

`.githooks/pre-commit` runs Pint before each commit. The git configuration is not
cloned, so it must be enabled once in each clone:

```powershell
git config core.hooksPath .githooks
```

## Relevant environment variables

| Variable | Default | Purpose |
|---|---|---|
| `APP_LOCALE` | `en` | UI language. If you change it, recreate the containers (`up -d`). |
| `SESSION_SECURE_COOKIE` | commented out | Set `true` only behind HTTPS (the cookie is not sent over local HTTP). |
| `TRUSTED_PROXIES` | empty | IPs or ranges of the proxies you trust, comma-separated. Empty = `X-Forwarded-For` is ignored. Set it only behind your own proxy. |

The rest of the variables (database, Redis, map, limits) are documented in
`.env.example`.

## Assumptions

- **No email verification** or **password recovery**: the brief asks for registration,
  login and logout (L107); no mail is configured to test it end to end.
- **No "remember me":** the brief does not ask for it.
- **The IP is taken from the connection** unless `TRUSTED_PROXIES` is configured.
- Behind an unconfigured load balancer, the 5/min limit is global (everything comes from the
  same IP). It is documented as a deployment limitation.
- The tiles are from OpenStreetMap, not for high-traffic production: switch to a
  provider from the map adapter (see `ARCHITECTURE.md`, ADR 05).
- **Editing the duration** applies the difference to the stored `expires_at`, capped at
  `created_at + 72 h` and floored at "now" (D24, D106).
- An outage **never lasts more than 72 hours**, whether closed or not (L119, L127).
- Reports are created **only from the Livewire screens**; the JSON endpoint is read-only
  (D34).
- Dates are stored in **UTC**; the browser shows them in the user's time zone (ADR 08).
- The creation limit counts successfully created reports: closing one does not free a slot, and
  editing does not consume one.

## Known limitations

- **User enumeration at registration:** the "email already registered" error reveals whether
  an account exists. It follows from asking for clear registration with per-field validation;
  it is mitigated by the limit of 5 attempts per minute. Login, by contrast, does not distinguish
  a non-existent email from an incorrect password.
- **Double submit:** on submit, `app.js` disables the button and shows "Sending…" (D90, D92);
  if navigation does not happen, it is restored after 15 s. The server also keeps the email
  `unique` and the 5/min limit, so accounts are not duplicated and the limit cannot be bypassed either.
  From two tabs at the same time it is still possible to hit the index (R7: error, never
  a duplicate account).
- `Secure` is intentionally off locally (HTTP).
- **The public map has no zoom cap:** at world zoom the `bbox` covers the planet. The
  filter is still by visible area, and marker clustering (B5) is the documented
  improvement.
- **`bbox` values that cross the antimeridian are rejected** (strict `min < max` ordering requires it;
  it is documented in `docs/openapi.yaml`.
- **Overlapping outages allowed by design** (ADR 04): the user is warned when choosing the
  point, but they are not merged.

## What I would improve with more time

- Email confirmation and password recovery, if the brief required them.
- More browser tests (the tests are HTTP and component tests, not E2E).
- Marker clustering (B5) and real-time updates with Reverb/Echo (B1) instead of
  polling.
- CI pipeline with GitHub Actions (B7) that runs tests, lint and the Docker build.
