// M08 · Power outage map adapter.
//
// The only `resources/` module that knows Leaflet (JS-10): the rest of the
// frontend uses `createOutageMap`/`destroyMap` and never `L`.

const instances = new WeakMap();

// Meters at the base and kilometers in the UI (D28). A single conversion per
// direction, reused throughout the file.
function kmToMeters(km) {
    return km * 1000;
}

function metersToKm(meters) {
    return meters / 1000;
}

const radiusFormatter = new Intl.NumberFormat('en', { maximumFractionDigits: 1 });

const dateFormatter = new Intl.DateTimeFormat('en', {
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
        return 'No date';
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
        return 'until closed';
    }

    const expiresAt = new Date(outage.expires_at);

    if (Number.isNaN(expiresAt.getTime())) {
        return 'No estimate';
    }

    const remaining = expiresAt.getTime() - Date.now();

    if (remaining <= 0) {
        return 'Expired';
    }

    return formatDuration(remaining);
}

function formatRadius(radiusM) {
    const radius = Number(radiusM);

    if (!Number.isFinite(radius)) {
        return 'No data';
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

// Popup built with DOM nodes and `textContent`: server data
// is never interpreted as HTML (REQ-11).
function createOutagePopup(outage) {
    const container = document.createElement('div');
    const list = document.createElement('dl');

    appendDetail(list, 'Start', formatDate(outage.started_at));
    appendDetail(list, 'Remaining', describeRemaining(outage), 'remaining');
    appendDetail(list, 'Radius', formatRadius(outage.radius_m));

    container.append(list);

    if (outage.description) {
        const description = document.createElement('p');
        description.textContent = outage.description;
        container.append(description);
    }

    return container;
}

// The tile URL comes from `config('map.tile_url')`. In addition to the
// Leaflet placeholders (`{z}`, `{x}`, `{y}`) it accepts `{key}`: it is replaced
// by the provider key, or by empty when there is no key.
function buildTileUrl(tileUrl, tileKey) {
    const key = tileKey ? encodeURIComponent(tileKey) : '';

    return tileUrl.replace('{key}', key);
}

// The bbox uses PostGIS order: minLng,minLat,maxLng,maxLat. It is NOT the
// Leaflet order (`lat,lng`): the endpoint compares each pair against the
// `lng`/`lat` columns. It is rounded to 6 decimals (~0.1 m) and does not touch the
// map: it is a pure function over `getSouthWest()`/`getNorthEast()`.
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

// The endpoint returns the `OutageResource` collection (M06). BOTH formats
// are accepted: the flat array or the `{ data: [...] }` envelope of a
// `JsonResource`, so the adapter is not tied to the serialization style.
function readOutages(payload) {
    if (Array.isArray(payload)) {
        return payload;
    }

    return Array.isArray(payload?.data) ? payload.data : [];
}

// Public allowlist (M06 no longer sends PII; this is the second barrier): an
// endpoint that leaked an extra field would not propagate it to the DOM or events.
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

// `Retry-After` can come in seconds or as an HTTP date (RFC 9110).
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

// A single fetch per attempt, with the adapter's `signal` (aborted when
// the map is destroyed). The status travels in the error so polling can
// apply the 429 backoff without hammering the endpoint.
async function fetchOutages(url, signal) {
    const response = await fetch(url, {
        signal,
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        const error = new Error(`Outage loading failed (${response.status})`);
        error.status = response.status;
        error.retryAfter = response.headers.get('Retry-After');
        throw error;
    }

    return response.json();
}

/**
 * Events the adapter emits on the map element (`bubbles: true`),
 * so Livewire or Alpine can listen to them:
 *
 * - `map:point-selected` → `detail: { lat, lng }`. When dragging the pin or
 *   clicking the map (only in `picker` mode).
 * - `map:radius-changed` → `detail: { km }`. When drawing or updating the
 *   preview. It is informational: the actual radius is confirmed on submit.
 * - `map:outages-loading` → `detail: { first }`. When starting a fetch that passes
 *   the guards; `first` is `true` until a successful payload has arrived.
 * - `map:outages-updated` → `detail: { count, outages, changed }`. After each
 *   200 response; `count` is the circles drawn and `changed` whether the signature
 *   changed (the circles were redrawn). Empty is `count === 0`.
 * - `map:outages-error` → `detail: { status, retryAfterMs }`. Failed fetch
 *   (never an abort from `destroy()`).
 * - `map:tiles-error` → `detail: {}`. First tile error of the layer.
 *
 * Commands the adapter LISTENS to on the same element (emitted by Alpine):
 *
 * - `map:set-point` → `detail: { lat, lng }`. Moves the pin and the circle.
 * - `map:set-radius` → `detail: { km }`. Redraws the preview.
 *
 * Commands are silent (they do not re-emit `map:point-selected` or
 * `map:radius-changed`): if they did, the Alpine → adapter →
 * event → Alpine cycle would feed back on itself (D147). Their listeners are cleaned up with the
 * adapter's `AbortController`.
 *
 * Contract of an outage (produced by the M06 JSON endpoint; the adapter does not
 * invent fields):
 * `{ id, lat, lng, radius_m, started_at, expires_at, duration_type, description }`
 * with `radius_m` in meters and dates in ISO 8601 UTC
 * (`duration_type` is `'fixed'` or `'until_closed'`).
 */

/**
 * Creates the outage map on a container, or reuses the existing one
 * for that container (idempotent: survives Livewire re-renders).
 *
 * @param {HTMLElement} element Container with `data-map`.
 * @param {object} [options] Configuration coming from `data-map-config`.
 * @param {'public'|'picker'|'preview'} [options.mode] Map mode.
 * @param {string} options.tileUrl Tile template (accepts `{key}`).
 * @param {string} [options.attribution] Provider's visible attribution.
 * @param {string|null} [options.tileKey] Provider key, injected into `{key}`.
 * @param {number} [options.interval] Polling interval in seconds.
 * @param {[number, number]} options.center Initial center `[lat, lng]`.
 * @param {number} options.zoom Initial zoom.
 * @param {string|null} [options.endpoint] JSON endpoint for public mode.
 * @param {{lat: number, lng: number, radiusKm: number}} [options.initial] Initial point and
 *   radius for `preview` mode (D149).
 * @returns {Promise<object|null>} The map instance, or `null` if the
 *   container was disconnected from the DOM while Leaflet was loading.
 */
export async function createOutageMap(element, options = {}) {
    const existing = instances.get(element);

    if (existing) {
        return existing;
    }

    // Dynamic import: Leaflet ships in its own chunk and only the pages that show
    // a map download it.
    const [{ default: L }] = await Promise.all([
        import('leaflet'),
        import('leaflet/dist/leaflet.css'),
    ]);

    // The container may have been disconnected while the chunk was downloading.
    if (!element.isConnected) {
        return null;
    }

    // Another call may have finished during the await: do not create a duplicate map.
    if (instances.has(element)) {
        return instances.get(element);
    }

    // A single AbortController for the window/document listeners and the
    // adapter's fetches. `polling` stores the setInterval id and
    // `debounceTimer` the setTimeout id for move/zoom (Phase 3).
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

    // FeatureGroup (not LayerGroup): adds `getBounds()`, which fitToOutages uses.
    const outagesLayer = L.featureGroup().addTo(map);

    const pinIcon = L.divIcon({
        className: 'map-pin',
        html: '<span></span>',
        iconSize: [16, 16],
    });

    // Visible loading state: hidden while everything responds well and shows a short
    // message (textContent, never HTML) when it fails.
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

    // A single tile notice per instance and only on the public map: that is its
    // contract (M10). If OSM fails on all tiles, we do not want one event
    // per tile.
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
            // Only the picker chooses a point: in preview the pin is decorative,
            // it is not dragged nor does it emit `map:point-selected`.
            const draggable = options.mode === 'picker';

            pin = L.marker(selectedPoint, { draggable, icon: pinIcon }).addTo(map);

            if (draggable) {
                pin.on('dragend', () => {
                    const position = pin.getLatLng();

                    // Also moves the state and the preview: without this the
                    // circle stayed at the previous center.
                    setSelectedPoint(position.lat, position.lng);
                    emit('map:point-selected', { lat: position.lat, lng: position.lng });
                });
            }
        }

        // If a radius was already chosen (slider before the first click), the
        // circle is relocated to the new point: `drawRadiusPreview` does not emit,
        // so it does not feed back into the event cycle (D147).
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

        // The NORMALIZED payload is signed: an extra field does not force a
        // redraw if the public data did not change.
        const normalized = outages.map(normalizeOutage);
        const signature = JSON.stringify(normalized);

        // If the payload did not change, it is not redrawn: this avoids closing the
        // open popup on every poll (the circles would be recreated identically).
        if (signature === lastOutagesSignature) {
            return false;
        }

        // If the outage whose popup was open is still in the payload, the popup
        // reopens after the redraw (the popup dies with its circle).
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

            // A null or duplicate id would break the equality between `count` and
            // `outages`: `circlesById` overwrites the entry and the previous circle
            // is orphaned. It is discarded before drawing.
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

                // The remaining time changes with the clock, not with the data: it is
                // recalculated here while the popup is open.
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

    // Radius preview: drawn over the chosen point or, while there is no
    // point, over the map center (REQ-03.4). It does not emit: the echo is
    // controlled by `setRadiusPreview` (D147).
    function drawRadiusPreview(km) {
        const kilometers = Number(km);

        if (!Number.isFinite(kilometers) || kilometers <= 0) {
            return;
        }

        lastRadiusKm = kilometers;

        const center = selectedPoint ?? map.getCenter();

        // The same outage style (tokens) with a dotted stroke to
        // distinguish the preview.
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

    // Adapter → UI notification (with bubble): Alpine listens to it, the
    // adapter does not (avoids the echo).
    function setRadiusPreview(km) {
        drawRadiusPreview(km);

        if (lastRadiusKm !== null) {
            emit('map:radius-changed', { km: lastRadiusKm });
        }
    }

    // UI → adapter commands (silent): if they re-emitted, the
    // Alpine → adapter → event → Alpine cycle would feed back (D147). The
    // cleanup uses the adapter's same AbortController.
    element.addEventListener('map:set-point', (event) => {
        setSelectedPoint(event.detail.lat, event.detail.lng);
    }, { signal: controller.signal });

    element.addEventListener('map:set-radius', (event) => {
        drawRadiusPreview(event.detail.km);
    }, { signal: controller.signal });

    // Preview mode (M09, D149): centers the map on the outage point and draws
    // the pin and the radius circle WITHOUT choice interaction: there is no click handler,
    // the pin is not dragged and `map:point-selected` is not emitted. The
    // slider moves the circle with the silent `map:set-radius` command.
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

    // One fetch at a time (`isFetching`) and none while the tab is hidden or
    // during a 429 backoff. The bbox is ALWAYS built from the bounds
    // at the time of the fetch.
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
            showStatus('Could not load outages. Retrying…');
        } finally {
            isFetching = false;
        }
    }

    function scheduleReload() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(reloadOutages, 300);
    }

    // Polling only in public mode and with an endpoint (REQ-10): without an endpoint
    // there is nobody to ask. An immediate fetch paints the first state.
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
        // Requested by the user: ignores the 429 backoff (F12); automatic polling
        // still respects it.
        reload: () => reloadOutages(true),
        destroy,
    };

    instances.set(element, instance);

    return instance;
}

/**
 * Destroys the map associated with a container, if it exists.
 *
 * @param {HTMLElement} element Map container.
 */
export function destroyMap(element) {
    const instance = instances.get(element);

    if (!instance) {
        return;
    }

    instance.destroy();
}

// Pure formatters (no Leaflet): the page's accessible list uses the
// same texts as the popup instead of duplicating them.
export { describeRemaining, formatDate, formatRadius };
