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

function appendDetail(list, label, value) {
    const term = document.createElement('dt');
    term.textContent = label;

    const detail = document.createElement('dd');
    detail.textContent = value;

    list.append(term, detail);
}

// Popup construido con nodos DOM y `textContent`: los datos del servidor
// jamás se interpretan como HTML (REQ-11).
function createOutagePopup(outage) {
    const container = document.createElement('div');
    const list = document.createElement('dl');

    appendDetail(list, 'Inicio', formatDate(outage.started_at));
    appendDetail(list, 'Restante', describeRemaining(outage));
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

/**
 * Eventos que el adaptador emite sobre el elemento del mapa (`bubbles: true`),
 * para que Livewire o Alpine los escuchen:
 *
 * - `map:point-selected` → `detail: { lat, lng }`. Al arrastrar el pin o al
 *   hacer clic en el mapa (solo en modo `picker`).
 * - `map:radius-changed` → `detail: { km }`. Al dibujar o actualizar la vista
 *   previa del radio. Es informativo: el radio real se confirma al enviar.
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
 * @param {'public'|'picker'} [options.mode] Modo del mapa.
 * @param {string} options.tileUrl Plantilla de teselas (admite `{key}`).
 * @param {string} [options.attribution] Atribución visible del proveedor.
 * @param {string|null} [options.tileKey] Clave del proveedor, inyectada en `{key}`.
 * @param {number} [options.interval] Intervalo de polling en segundos.
 * @param {[number, number]} options.center Centro inicial `[lat, lng]`.
 * @param {number} options.zoom Zoom inicial.
 * @param {string|null} [options.endpoint] Endpoint JSON del modo público.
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
    // fetch del adaptador. `polling` guarda el id del setInterval (Fase 3).
    const controller = new AbortController();
    let polling = null;

    const map = L.map(element).setView(options.center, options.zoom);

    L.tileLayer(buildTileUrl(options.tileUrl, options.tileKey), {
        attribution: options.attribution,
    }).addTo(map);

    const outagesLayer = L.layerGroup().addTo(map);

    const pinIcon = L.divIcon({
        className: 'map-pin',
        html: '<span></span>',
        iconSize: [16, 16],
    });

    let pin = null;
    let selectedPoint = null;
    let previewCircle = null;

    function emit(name, detail) {
        element.dispatchEvent(new CustomEvent(name, { detail, bubbles: true }));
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
            pin = L.marker(selectedPoint, { draggable: true, icon: pinIcon }).addTo(map);

            pin.on('dragend', () => {
                const position = pin.getLatLng();
                emit('map:point-selected', { lat: position.lat, lng: position.lng });
            });
        }

        if (previewCircle) {
            previewCircle.setLatLng(selectedPoint);
        }
    }

    if (options.mode === 'picker') {
        map.on('click', (event) => {
            setSelectedPoint(event.latlng.lat, event.latlng.lng);
            emit('map:point-selected', { lat: event.latlng.lat, lng: event.latlng.lng });
        });
    }

    function setOutages(outages) {
        outagesLayer.clearLayers();

        if (!Array.isArray(outages)) {
            return;
        }

        outages.forEach((outage) => {
            const lat = Number(outage.lat);
            const lng = Number(outage.lng);
            const radius = Number(outage.radius_m);

            if (!isValidCoordinate(lat, lng) || !Number.isFinite(radius) || radius <= 0) {
                return;
            }

            L.circle([lat, lng], { radius, className: 'map-outage-circle' })
                .bindPopup(createOutagePopup(outage))
                .addTo(outagesLayer);
        });
    }

    function setRadiusPreview(km) {
        const kilometers = Number(km);

        if (!Number.isFinite(kilometers) || kilometers < 0 || !selectedPoint) {
            return;
        }

        // El mismo estilo de los cortes (tokens) con trazo punteado para
        // distinguir la vista previa.
        if (previewCircle) {
            previewCircle.setRadius(kmToMeters(kilometers));
        } else {
            previewCircle = L.circle(selectedPoint, {
                radius: kmToMeters(kilometers),
                className: 'map-outage-circle',
                dashArray: '6 8',
            }).addTo(map);
        }

        emit('map:radius-changed', { km: kilometers });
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

    function destroy() {
        controller.abort();
        clearInterval(polling);
        map.remove();
        instances.delete(element);
    }

    const instance = {
        setOutages,
        setSelectedPoint,
        setRadiusPreview,
        fitToOutages,
        invalidateSize,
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
