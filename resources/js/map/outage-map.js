// M08 · Adaptador del mapa de cortes eléctricos.
//
// Único módulo de `resources/` que conoce Leaflet (JS-10): el resto del
// frontend usa `createOutageMap`/`destroyMap` y nunca `L`.

const instances = new WeakMap();

// Metros en la base y kilómetros en la UI (D28). Una sola conversión por
// sentido, reutilizada en todo el archivo.
function kmToMeters(km) {
    return km * 1000;
}

function metersToKm(meters) {
    return meters / 1000;
}

const radiusFormatter = new Intl.NumberFormat('es', { maximumFractionDigits: 1 });

const dateFormatter = new Intl.DateTimeFormat('es', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function isValidCoordinate(lat, lng) {
    return (
        Number.isFinite(lat) &&
        Math.abs(lat) <= 90 &&
        Number.isFinite(lng) &&
        Math.abs(lng) <= 180
    );
}

function formatDate(value) {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return 'Sin fecha';
    }

    return dateFormatter.format(date);
}

function formatDuration(milliseconds) {
    const totalMinutes = Math.max(1, Math.round(milliseconds / 60000));
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    if (hours === 0) {
        return `${minutes} min`;
    }

    if (minutes === 0) {
        return `${hours} h`;
    }

    return `${hours} h ${minutes} min`;
}

function describeRemaining(outage) {
    if (outage.duration_type === 'until_closed') {
        return 'hasta que se cierre';
    }

    const expiresAt = new Date(outage.expires_at);

    if (Number.isNaN(expiresAt.getTime())) {
        return 'Sin estimación';
    }

    const remaining = expiresAt.getTime() - Date.now();

    if (remaining <= 0) {
        return 'La electricidad ha vuelto';
    }

    return formatDuration(remaining);
}

function formatRadius(radiusM) {
    const radius = Number(radiusM);

    if (!Number.isFinite(radius)) {
        return 'Sin datos';
    }

    return `${radiusFormatter.format(metersToKm(radius))} km`;
}

function appendDetail(list, label, value, field = null) {
    const term = document.createElement('dt');
    term.className = 'text-text-muted';
    term.textContent = label;

    const detail = document.createElement('dd');
    detail.className = 'font-semibold';
    detail.textContent = value;

    if (field) {
        detail.dataset.field = field;
    }

    list.append(term, detail);
}

// Popup construido con nodos DOM y `textContent`: los datos del servidor
// jamás se interpretan como HTML (REQ-11).
function createOutagePopup(outage) {
    const container = document.createElement('div');
    const list = document.createElement('dl');

    appendDetail(list, 'Inicio', formatDate(outage.started_at));
    appendDetail(list, 'Restante', describeRemaining(outage), 'remaining');
    appendDetail(list, 'Radio', formatRadius(outage.radius_m));

    container.append(list);

    if (outage.description) {
        const description = document.createElement('p');
        description.textContent = outage.description;
        container.append(description);
    }

    return container;
}

// La URL de teselas sale de `config('map.tile_url')`. Además de los
// placeholders de Leaflet (`{z}`, `{x}`, `{y}`) admite `{key}`: se reemplaza
// por la clave del proveedor, o por vacío cuando no hay clave.
function buildTileUrl(tileUrl, tileKey) {
    const key = tileKey ? encodeURIComponent(tileKey) : '';

    return tileUrl.replace('{key}', key);
}

// El bbox usa el orden de PostGIS: minLng,minLat,maxLng,maxLat. NO es el
// orden de Leaflet (`lat,lng`): el endpoint compara cada par contra las
// columnas `lng`/`lat`. Se redondea a 6 decimales (~0.1 m) y no toca el
// mapa: es una función pura sobre `getSouthWest()`/`getNorthEast()`.
function boundsToBbox(bounds) {
    const southWest = bounds.getSouthWest();
    const northEast = bounds.getNorthEast();
    const round = (value) => Number(value.toFixed(6));

    return [
        round(southWest.lng),
        round(southWest.lat),
        round(northEast.lng),
        round(northEast.lat),
    ].join(',');
}

// El endpoint responde la colección de `OutageResource` (M06). Se aceptan
// AMBOS formatos: el array plano o el sobre `{ data: [...] }` de un
// `JsonResource`, para no atar el adaptador al estilo de serialización.
function readOutages(payload) {
    if (Array.isArray(payload)) {
        return payload;
    }

    return Array.isArray(payload?.data) ? payload.data : [];
}

// Lista blanca pública (M06 ya no manda PII; esto es la segunda barrera): un
// endpoint que filtrara un campo de más no lo propaga al DOM ni a los eventos.
const PUBLIC_FIELDS = [
    'id',
    'lat',
    'lng',
    'radius_m',
    'started_at',
    'expires_at',
    'duration_type',
    'description',
];

function normalizeOutage(outage) {
    const normalized = {};

    for (const field of PUBLIC_FIELDS) {
        normalized[field] = outage?.[field] ?? null;
    }

    return normalized;
}

// `Retry-After` puede venir en segundos o como fecha HTTP (RFC 9110).
function parseRetryAfter(value) {
    if (!value) {
        return null;
    }

    const seconds = Number(value);

    if (Number.isFinite(seconds)) {
        return Math.max(0, seconds) * 1000;
    }

    const date = Date.parse(value);

    return Number.isNaN(date) ? null : Math.max(0, date - Date.now());
}

// Un solo fetch por intento, con el `signal` del adaptador (se aborta al
// destruir el mapa). El status viaja en el error para que el polling pueda
// aplicar el backoff del 429 sin martillar el endpoint.
async function fetchOutages(url, signal) {
    const response = await fetch(url, {
        signal,
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        const error = new Error(`La carga de cortes falló (${response.status})`);
        error.status = response.status;
        error.retryAfter = response.headers.get('Retry-After');
        throw error;
    }

    return response.json();
}

/**
 * Eventos que el adaptador emite sobre el elemento del mapa (`bubbles: true`),
 * para que Livewire o Alpine los escuchen:
 *
 * - `map:point-selected` → `detail: { lat, lng }`. Al arrastrar el pin o al
 *   hacer clic en el mapa (solo en modo `picker`).
 * - `map:radius-changed` → `detail: { km }`. Al dibujar o actualizar la vista
 *   previa del radio. Es informativo: el radio real se confirma al enviar.
 * - `map:outages-loading` → `detail: { first }`. Al empezar un fetch que pasa
 *   los guardas; `first` es `true` mientras no haya habido un payload exitoso.
 * - `map:outages-updated` → `detail: { count, outages, changed }`. Tras cada
 *   respuesta 200; `count` son los círculos dibujados y `changed` si la firma
 *   cambió (los círculos se redibujaron). El vacío es `count === 0`.
 * - `map:outages-error` → `detail: { status, retryAfterMs }`. Fetch fallido
 *   (nunca un aborto de `destroy()`).
 * - `map:tiles-error` → `detail: {}`. Primer error de teselas de la capa.
 *
 * Comandos que el adaptador ESCUCHA en el mismo elemento (los emite Alpine):
 *
 * - `map:set-point` → `detail: { lat, lng }`. Mueve el pin y el círculo.
 * - `map:set-radius` → `detail: { km }`. Redibuja la vista previa.
 *
 * Los comandos son silenciosos (no re-emiten `map:point-selected` ni
 * `map:radius-changed`): si re-emitieran, el ciclo Alpine → adaptador →
 * evento → Alpine se realimentaría (D147). Sus listeners se limpian con el
 * `AbortController` del adaptador.
 *
 * Contrato de un corte (lo produce el endpoint JSON de M06; el adaptador no
 * inventa campos):
 * `{ id, lat, lng, radius_m, started_at, expires_at, duration_type, description }`
 * con `radius_m` en metros y las fechas en ISO 8601 UTC
 * (`duration_type` es `'fixed'` o `'until_closed'`).
 */

/**
 * Crea el mapa de cortes sobre un contenedor, o reutiliza el que ya existe
 * para ese contenedor (idempotente: sobrevive a re-render de Livewire).
 *
 * @param {HTMLElement} element Contenedor con `data-map`.
 * @param {object} [options] Configuración que llega desde `data-map-config`.
 * @param {'public'|'picker'|'preview'} [options.mode] Modo del mapa.
 * @param {string} options.tileUrl Plantilla de teselas (admite `{key}`).
 * @param {string} [options.attribution] Atribución visible del proveedor.
 * @param {string|null} [options.tileKey] Clave del proveedor, inyectada en `{key}`.
 * @param {number} [options.interval] Intervalo de polling en segundos.
 * @param {[number, number]} options.center Centro inicial `[lat, lng]`.
 * @param {number} options.zoom Zoom inicial.
 * @param {string|null} [options.endpoint] Endpoint JSON del modo público.
 * @param {{lat: number, lng: number, radiusKm: number}} [options.initial] Punto y
 *   radio iniciales del modo `preview` (D149).
 * @returns {Promise<object|null>} La instancia del mapa, o `null` si el
 *   contenedor se desconectó del DOM mientras se cargaba Leaflet.
 */
export async function createOutageMap(element, options = {}) {
    const existing = instances.get(element);

    if (existing) {
        return existing;
    }

    // Import dinámico: Leaflet viaja en su propio chunk y solo lo descargan
    // las páginas que muestran un mapa.
    const [{ default: L }] = await Promise.all([
        import('leaflet'),
        import('leaflet/dist/leaflet.css'),
    ]);

    // El contenedor pudo desconectarse mientras bajaba el chunk.
    if (!element.isConnected) {
        return null;
    }

    // Otra llamada pudo terminar durante el await: no crear un mapa duplicado.
    if (instances.has(element)) {
        return instances.get(element);
    }

    // Un solo AbortController para los listeners de window/document y los
    // fetch del adaptador. `polling` guarda el id del setInterval y
    // `debounceTimer` el del setTimeout de move/zoom (Fase 3).
    const controller = new AbortController();
    const baseIntervalMs = Math.max(1, Number(options.interval) || 30) * 1000;
    let polling = null;
    let debounceTimer = null;
    let isFetching = false;
    let effectiveIntervalMs = baseIntervalMs;
    let backoffUntil = 0;

    const map = L.map(element).setView(options.center, options.zoom);

    const tileLayer = L.tileLayer(buildTileUrl(options.tileUrl, options.tileKey), {
        attribution: options.attribution,
    }).addTo(map);

    // FeatureGroup (no LayerGroup): agrega `getBounds()`, que usa fitToOutages.
    const outagesLayer = L.featureGroup().addTo(map);

    const pinIcon = L.divIcon({
        className: 'map-pin',
        html: '<span></span>',
        iconSize: [16, 16],
    });

    // Estado visible de la carga: oculto mientras todo responde bien y con
    // un mensaje corto (textContent, nunca HTML) cuando falla.
    const statusElement = document.createElement('p');
    statusElement.className = 'map-status';
    statusElement.setAttribute('role', 'status');
    statusElement.hidden = true;
    element.append(statusElement);

    let pin = null;
    let selectedPoint = null;
    let previewCircle = null;
    let lastRadiusKm = null;
    let lastOutagesSignature = null;
    let openPopupId = null;
    let drawnOutages = [];
    let popupTicker = null;
    let tilesErrorEmitted = false;
    const circlesById = new Map();

    function emit(name, detail) {
        element.dispatchEvent(new CustomEvent(name, { detail, bubbles: true }));
    }

    // Un solo aviso de teselas por instancia y solo en el mapa público: es su
    // contrato (M10). Si OSM falla en todas las teselas, no queremos un evento
    // por cada una.
    tileLayer.on('tileerror', () => {
        if (options.mode !== 'public' || !options.endpoint || tilesErrorEmitted) {
            return;
        }

        tilesErrorEmitted = true;
        emit('map:tiles-error', {});
    });

    function stopPopupTicker() {
        clearInterval(popupTicker);
        popupTicker = null;
    }

    function setSelectedPoint(lat, lng) {
        const latitude = Number(lat);
        const longitude = Number(lng);

        if (!isValidCoordinate(latitude, longitude)) {
            return;
        }

        selectedPoint = [latitude, longitude];

        if (pin) {
            pin.setLatLng(selectedPoint);
        } else {
            // Solo el picker elige un punto: en preview el pin es decorativo,
            // no se arrastra ni emite `map:point-selected`.
            const draggable = options.mode === 'picker';

            pin = L.marker(selectedPoint, { draggable, icon: pinIcon }).addTo(map);

            if (draggable) {
                pin.on('dragend', () => {
                    const position = pin.getLatLng();

                    // Mueve también el estado y la vista previa: sin esto el
                    // círculo quedaba en el centro anterior.
                    setSelectedPoint(position.lat, position.lng);
                    emit('map:point-selected', { lat: position.lat, lng: position.lng });
                });
            }
        }

        // Si ya había un radio elegido (slider antes del primer clic), el
        // círculo se reubica en el punto nuevo: `drawRadiusPreview` no emite,
        // así que no realimenta el ciclo de eventos (D147).
        if (lastRadiusKm !== null) {
            drawRadiusPreview(lastRadiusKm);
        }
    }

    if (options.mode === 'picker') {
        map.on('click', (event) => {
            setSelectedPoint(event.latlng.lat, event.latlng.lng);
            emit('map:point-selected', { lat: event.latlng.lat, lng: event.latlng.lng });
        });
    }

    function setOutages(outages) {
        if (!Array.isArray(outages)) {
            outagesLayer.clearLayers();
            circlesById.clear();
            drawnOutages = [];
            lastOutagesSignature = null;

            return true;
        }

        // Se firma el payload NORMALIZADO: un campo extra no fuerza un
        // redibujo si lo público no cambió.
        const normalized = outages.map(normalizeOutage);
        const signature = JSON.stringify(normalized);

        // Si el payload no cambió no se redibuja: evita cerrar el popup
        // abierto en cada poll (los círculos se recreaban idénticos).
        if (signature === lastOutagesSignature) {
            return false;
        }

        // Si el corte cuyo popup estaba abierto sigue en el payload, se
        // reabre después del redibujo (el popup muere con su círculo).
        const reopenId = openPopupId;

        lastOutagesSignature = signature;
        outagesLayer.clearLayers();
        circlesById.clear();
        drawnOutages = [];

        normalized.forEach((outage) => {
            const lat = Number(outage.lat);
            const lng = Number(outage.lng);
            const radius = Number(outage.radius_m);

            if (!isValidCoordinate(lat, lng) || !Number.isFinite(radius) || radius <= 0) {
                return;
            }

            // Un id nulo o repetido rompería la igualdad entre `count` y
            // `outages`: `circlesById` pisa la entrada y el círculo anterior
            // queda huérfano. Se descarta antes de dibujar.
            if (outage.id === null || circlesById.has(String(outage.id))) {
                return;
            }

            const id = String(outage.id);
            const circle = L.circle([lat, lng], { radius, className: 'map-outage-circle' })
                .bindPopup(createOutagePopup(outage))
                .addTo(outagesLayer);

            circle.on('popupopen', () => {
                openPopupId = id;
                stopPopupTicker();

                // El restante cambia con el reloj, no con los datos: se
                // recalcula acá mientras el popup esté abierto.
                if (outage.duration_type === 'until_closed') {
                    return;
                }

                const remaining = circle.getPopup()?.getElement()?.querySelector('[data-field="remaining"]');

                if (!remaining) {
                    return;
                }

                popupTicker = setInterval(() => {
                    remaining.textContent = describeRemaining(outage);
                }, 30000);
            });

            circle.on('popupclose', () => {
                if (openPopupId === id) {
                    openPopupId = null;
                    stopPopupTicker();
                }
            });

            circlesById.set(id, circle);
            drawnOutages.push(outage);
        });

        if (reopenId !== null && circlesById.has(reopenId)) {
            circlesById.get(reopenId).openPopup();
        }

        return true;
    }

    // Vista previa del radio: se dibuja sobre el punto elegido o, mientras no
    // haya punto, sobre el centro del mapa (REQ-03.4). No emite: el eco lo
    // controla `setRadiusPreview` (D147).
    function drawRadiusPreview(km) {
        const kilometers = Number(km);

        if (!Number.isFinite(kilometers) || kilometers <= 0) {
            return;
        }

        lastRadiusKm = kilometers;

        const center = selectedPoint ?? map.getCenter();

        // El mismo estilo de los cortes (tokens) con trazo punteado para
        // distinguir la vista previa.
        if (previewCircle) {
            previewCircle.setLatLng(center).setRadius(kmToMeters(kilometers));
        } else {
            previewCircle = L.circle(center, {
                radius: kmToMeters(kilometers),
                className: 'map-outage-circle',
                dashArray: '6 8',
            }).addTo(map);
        }
    }

    // Notificación adaptador → UI (con burbuja): Alpine la escucha, el
    // adaptador no (evita el eco).
    function setRadiusPreview(km) {
        drawRadiusPreview(km);

        if (lastRadiusKm !== null) {
            emit('map:radius-changed', { km: lastRadiusKm });
        }
    }

    // Comandos UI → adaptador (silenciosos): si re-emitieran, el ciclo
    // Alpine → adaptador → evento → Alpine se realimentaría (D147). El
    // cleanup va con el mismo AbortController del adaptador.
    element.addEventListener('map:set-point', (event) => {
        setSelectedPoint(event.detail.lat, event.detail.lng);
    }, { signal: controller.signal });

    element.addEventListener('map:set-radius', (event) => {
        drawRadiusPreview(event.detail.km);
    }, { signal: controller.signal });

    // Modo preview (M09, D149): centra el mapa en el punto del corte y dibuja
    // el pin y el círculo del radio SIN interacción de elección: no hay handler
    // de clic, el pin no se arrastra y no se emite `map:point-selected`. El
    // slider mueve el círculo con el comando silencioso `map:set-radius`.
    if (options.mode === 'preview' && options.initial) {
        const initialLat = Number(options.initial.lat);
        const initialLng = Number(options.initial.lng);
        const initialKm = Number(options.initial.radiusKm);

        if (isValidCoordinate(initialLat, initialLng)) {
            map.setView([initialLat, initialLng], options.zoom);
            setSelectedPoint(initialLat, initialLng);

            if (Number.isFinite(initialKm) && initialKm > 0) {
                drawRadiusPreview(initialKm);
            }
        }
    }

    function fitToOutages() {
        const bounds = outagesLayer.getBounds();

        if (!bounds.isValid()) {
            return;
        }

        map.fitBounds(bounds, { padding: [24, 24] });
    }

    function invalidateSize() {
        map.invalidateSize();
    }

    function showStatus(message) {
        statusElement.textContent = message;
        statusElement.hidden = false;
    }

    function hideStatus() {
        statusElement.hidden = true;
        statusElement.textContent = '';
    }

    // Un solo fetch por vez (`isFetching`) y ninguno con la pestaña oculta ni
    // durante el backoff de un 429. El bbox se arma SIEMPRE con los bounds
    // del momento del fetch.
    async function reloadOutages(force = false) {
        if (controller.signal.aborted || document.hidden || isFetching || (!force && Date.now() < backoffUntil)) {
            return;
        }

        isFetching = true;
        emit('map:outages-loading', { first: lastOutagesSignature === null });

        const url = new URL(options.endpoint, window.location.origin);
        url.searchParams.set('bbox', boundsToBbox(map.getBounds()));

        try {
            const payload = await fetchOutages(url, controller.signal);

            const changed = setOutages(readOutages(payload));
            emit('map:outages-updated', {
                count: circlesById.size,
                outages: drawnOutages,
                changed,
            });

            effectiveIntervalMs = baseIntervalMs;
            backoffUntil = 0;
            hideStatus();
        } catch (error) {
            if (error.name === 'AbortError' || controller.signal.aborted) {
                return;
            }

            let retryAfterMs = null;

            if (error.status === 429) {
                const retryAfter = parseRetryAfter(error.retryAfter);

                if (retryAfter === null) {
                    effectiveIntervalMs *= 2;
                }

                retryAfterMs = retryAfter ?? effectiveIntervalMs;
                backoffUntil = Date.now() + retryAfterMs;
            }

            emit('map:outages-error', { status: error.status ?? null, retryAfterMs });
            showStatus('No se pudieron cargar los cortes. Reintentando…');
        } finally {
            isFetching = false;
        }
    }

    function scheduleReload() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(reloadOutages, 300);
    }

    // Polling solo en modo público y con endpoint (REQ-10): sin endpoint no
    // hay a quién preguntar. Un fetch inmediato pinta el primer estado.
    if (options.mode === 'public' && options.endpoint) {
        map.on('moveend zoomend', scheduleReload);

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                reloadOutages();
            }
        }, { signal: controller.signal });

        polling = setInterval(() => reloadOutages(), baseIntervalMs);
        reloadOutages();
    }

    function destroy() {
        controller.abort();
        clearInterval(polling);
        clearTimeout(debounceTimer);
        stopPopupTicker();
        tileLayer.off('tileerror');
        statusElement.remove();
        map.remove();
        instances.delete(element);
    }

    const instance = {
        setOutages,
        setSelectedPoint,
        setRadiusPreview,
        fitToOutages,
        invalidateSize,
        // Pedido por el usuario: ignora el backoff del 429 (F12); el polling
        // automático lo sigue respetando.
        reload: () => reloadOutages(true),
        destroy,
    };

    instances.set(element, instance);

    return instance;
}

/**
 * Destruye el mapa asociado a un contenedor, si existe.
 *
 * @param {HTMLElement} element Contenedor del mapa.
 */
export function destroyMap(element) {
    const instance = instances.get(element);

    if (!instance) {
        return;
    }

    instance.destroy();
}

// Formateadores puros (sin Leaflet): la lista accesible de la página usa los
// mismos textos que el popup en vez de duplicarlos.
export { describeRemaining, formatDate, formatRadius };
