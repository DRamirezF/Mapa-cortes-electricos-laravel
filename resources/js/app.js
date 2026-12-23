import { createOutageMap, destroyMap, describeRemaining, formatDate, formatRadius } from './map/outage-map';

// El servidor imprime las fechas en UTC (<time datetime="...Z">) y aquí se
// reemplazan por el texto formateado en la zona horaria del navegador (Intl).
const timeFormatter = new Intl.DateTimeFormat('es', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZoneName: 'short',
});

// Un solo <time> se formatea; los inválidos quedan con el texto del servidor.
const formatTime = (element) => {
    const date = new Date(element.getAttribute('datetime'));

    if (Number.isNaN(date.getTime())) {
        return;
    }

    element.textContent = timeFormatter.format(date);
};

// Se re-aplica a un subárbol: al cargar la página y, vía el hook de morph de
// Livewire, a los nodos que el morph crea o actualiza (JS-07). Los nodos de la
// cuenta atrás quedan fuera: su texto lo administra el componente `countdown`
// (el formateo absoluto lo pisaría).
const formatTimes = (root = document) => {
    root.querySelectorAll('time[datetime]:not([data-countdown])').forEach(formatTime);
};

// Formularios con envío deshabilitado hasta que todos sus campos sean válidos,
// con el error de cada campo visible en cuanto se toca. Es una mejora
// progresiva: sin JS el botón sigue activo y el servidor valida.
document.querySelectorAll('[data-required-form]').forEach((form) => {
    const button = form.querySelector('button[type="submit"]');
    const fields = Array.from(form.querySelectorAll('input:not([type="hidden"])'));

    if (! button || fields.length === 0) {
        return;
    }

    const password = form.querySelector('[name="password"]');
    const confirmation = form.querySelector('[name="password_confirmation"]');
    const touched = new Set();

    const requiredMessages = {
        name: 'El nombre es obligatorio.',
        email: 'El correo electrónico es obligatorio.',
        password: 'La contraseña es obligatoria.',
        password_confirmation: 'La confirmación de la contraseña es obligatoria.',
    };

    // El navegador ya conoce las reglas (required, type, minlength): se lee su
    // veredicto en vez de repetirlas.
    const messageFor = (field) => {
        if (field.validity.valueMissing) {
            return requiredMessages[field.name] ?? '';
        }

        if (field.validity.typeMismatch) {
            return 'El correo electrónico no es válido.';
        }

        if (field.validity.tooShort) {
            return 'La contraseña debe tener al menos 8 caracteres.';
        }

        if (field.validity.customError) {
            return 'Las contraseñas no coinciden.';
        }

        return '';
    };

    // La confirmación no tiene una regla nativa que la compare con la
    // contraseña: se le pasa el veredicto con setCustomValidity, también cada
    // vez que cambia la contraseña.
    const syncConfirmation = () => {
        if (password && confirmation) {
            confirmation.setCustomValidity(confirmation.value !== password.value ? 'Las contraseñas no coinciden.' : '');
        }
    };

    const showError = (field) => {
        const container = form.querySelector(`[data-client-error="${field.name}"]`);

        if (! container) {
            return;
        }

        const message = messageFor(field);
        const serverError = form.querySelector(`#${field.name}-error`);

        container.textContent = message;
        container.hidden = message === '';

        if (message !== '') {
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', container.id);
        } else if (serverError) {
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', serverError.id);
        } else {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
        }
    };

    const refresh = () => {
        syncConfirmation();

        touched.forEach((field) => showError(field));

        button.disabled = ! form.checkValidity();
    };

    fields.forEach((field) => {
        field.addEventListener('blur', () => {
            touched.add(field);
            refresh();
        });
        field.addEventListener('input', refresh);
        field.addEventListener('change', refresh);
    });

    // El autofill del navegador puede rellenar los campos sin disparar eventos:
    // se recalcula al cargar la página y al entrar en cualquier campo.
    window.addEventListener('load', refresh);
    form.addEventListener('focusin', refresh);

    refresh();
});

// Estado de envío: al enviar un formulario POST su botón se desactiva y pasa a
// "Enviando…", y un segundo envío se ignora. Es una mejora progresiva: sin JS
// el botón queda activo con su texto original y el servidor responde igual.
// Devuelve el formulario a su estado normal (también si la navegación no llega).
const stopSending = (form) => {
    const button = form.querySelector('button[type="submit"]');

    if (button?.dataset.label) {
        button.disabled = false;
        button.textContent = button.dataset.label;
        delete button.dataset.label;
    }

    delete form.dataset.sending;
};

// Si la navegación no ocurre (red caída, botón "Parar"), el botón no puede
// quedar trabado en "Enviando…" hasta recargar: a los 15 s se restaura si la
// página sigue visible. Al navegar de verdad, el temporizador muere con ella.
const SENDING_RESET_MS = 15000;
let sendingResetTimer = null;

document.querySelectorAll('form').forEach((form) => {
    if (form.method !== 'post') {
        return;
    }

    form.addEventListener('submit', (event) => {
        if (form.dataset.sending === 'true') {
            event.preventDefault();
            return;
        }

        const button = form.querySelector('button[type="submit"]');

        if (! button) {
            return;
        }

        form.dataset.sending = 'true';
        button.dataset.label = button.textContent;
        button.disabled = true;
        button.textContent = 'Enviando…';

        window.clearTimeout(sendingResetTimer);
        sendingResetTimer = window.setTimeout(() => {
            if (document.visibilityState === 'visible') {
                stopSending(form);
            }
        }, SENDING_RESET_MS);
    });
});

// El botón "atrás" puede devolver la página tal como quedó (bfcache): pageshow
// con persisted avisa de esa restauración y devuelve el botón a su estado normal.
window.addEventListener('pageshow', (event) => {
    if (! event.persisted) {
        return;
    }

    window.clearTimeout(sendingResetTimer);
    document.querySelectorAll('form[data-sending]').forEach(stopSending);
});

// Botones "Mostrar/Ocultar" de los campos de contraseña: alternan el tipo del
// input y su texto accesible, sin estado en el servidor.
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);

    if (! input) {
        return;
    }

    button.addEventListener('click', () => {
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Ocultar' : 'Mostrar';
        button.setAttribute('aria-pressed', String(show));
    });
});

formatTimes();

// Menú móvil: el botón hamburguesa muestra u oculta los enlaces del nav.
// aria-expanded guarda el estado; Escape cierra devolviendo el foco, un clic
// fuera del header lo cierra sin moverlo y al pasar a escritorio se cierra.
const navToggle = document.getElementById('nav-toggle');
const mainNav = document.getElementById('main-nav');

if (navToggle && mainNav) {
    const setNavOpen = (open) => {
        mainNav.classList.toggle('hidden', ! open);
        navToggle.setAttribute('aria-expanded', String(open));
        navToggle.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
        navToggle.textContent = open ? '✕' : '☰';
        navToggle.classList.toggle('bg-accent-soft', open);
        navToggle.classList.toggle('text-accent', open);
        navToggle.classList.toggle('text-text', ! open);
    };

    navToggle.addEventListener('click', () => {
        setNavOpen(navToggle.getAttribute('aria-expanded') !== 'true');
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && navToggle.getAttribute('aria-expanded') === 'true') {
            setNavOpen(false);
            navToggle.focus();
        }
    });

    // El clic en el propio botón no cierra y reabre: el toggle ya lo maneja.
    document.addEventListener('click', (event) => {
        if (navToggle.getAttribute('aria-expanded') === 'true' && ! event.target.closest('header')) {
            setNavOpen(false);
        }
    });

    // En escritorio el panel se ve siempre; cerrarlo al entrar deja el móvil
    // cerrado cuando se vuelve a achicar la ventana.
    const desktop = window.matchMedia('(min-width: 768px)');

    desktop.addEventListener('change', (event) => {
        if (event.matches) {
            setNavOpen(false);
        }
    });
}

// Cuenta atrás de la página 429: el final se calcula una sola vez y cada
// segundo se pinta el tiempo real restante, así no se atrasa si la pestaña
// pierde el foco. Al llegar a cero vuelve a la página anterior.
document.querySelectorAll('[data-countdown]').forEach((element) => {
    const seconds = element.querySelector('[data-countdown-seconds]');
    const target = element.dataset.countdownTarget;

    if (! seconds) {
        return;
    }

    const deadline = Date.now() + Number(element.dataset.countdown) * 1000;

    const interval = window.setInterval(() => {
        const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));

        if (remaining > 0) {
            seconds.textContent = String(remaining);
            return;
        }

        window.clearInterval(interval);
        element.textContent = 'Ya puedes volver a intentarlo. Volviendo…';
        window.setTimeout(() => window.location.assign(target), 1000);
    }, 1000);
});

// M09: puente Alpine ↔ Livewire ↔ mapa (D147, D150, D168).
// `alpine:init` puede haber pasado antes de evaluar este módulo (el script de
// Livewire es clásico y este módulo es `defer`): el flag hace idempotente el
// registro y se escuchan los dos eventos.
const formatRemaining = (milliseconds) => {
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
};

const registerAlpine = () => {
    if (! window.Alpine || window.Alpine.__sddRegistered) {
        return;
    }

    window.Alpine.__sddRegistered = true;

    // Cuenta atrás del tiempo restante: una sola fuente (el `datetime` en UTC
    // que imprime el servidor) y un intervalo que se limpia al destruirse.
    window.Alpine.data('countdown', () => ({
        interval: null,

        init() {
            this.sync();
            this.interval = window.setInterval(() => this.paint(), 30000);
        },

        destroy() {
            window.clearInterval(this.interval);
        },

        // Se re-lee el atributo: el morph puede haber cambiado la fecha.
        sync() {
            this.paint();
        },

        paint() {
            const date = new Date(this.$el.getAttribute('datetime'));

            if (Number.isNaN(date.getTime())) {
                return;
            }

            const remaining = date.getTime() - Date.now();

            if (remaining <= 0) {
                this.$el.textContent = 'Vencido';
                window.clearInterval(this.interval);

                return;
            }

            this.$el.textContent = formatRemaining(remaining);
        },
    }));

    // Puente del formulario de creación: el mapa avisa una vez por gesto y acá
    // se sincroniza el formulario (un request) y se reenvía el radio. El
    // slider NO toca `$wire`: solo dibuja y actualiza el texto (T20).
    //
    // Contrato de la vista: `x-ref="map"` en <x-map>, `x-ref="radius"` (o
    // `[data-radius-slider]`) en el input range, `[data-radius-value]` en el
    // texto del radio y `x-on:input="previewRadius($event.target.value)"`.
    window.Alpine.data('outagePicker', () => ({
        pointListener: null,

        init() {
            this.pointListener = (event) => this.selectPoint(event.detail ?? {});
            this.$el.addEventListener('map:point-selected', this.pointListener);
        },

        destroy() {
            this.$el.removeEventListener('map:point-selected', this.pointListener);
        },

        map() {
            return this.$refs.map ?? this.$el.querySelector('[data-map]');
        },

        slider() {
            return this.$refs.radius ?? this.$el.querySelector('[data-radius-slider]');
        },

        radiusKm() {
            const slider = this.slider();
            const km = slider ? Number(slider.value) : NaN;

            return Number.isFinite(km) ? km : null;
        },

        dispatchRadius(km) {
            const map = this.map();

            if (! map || ! Number.isFinite(km)) {
                return;
            }

            map.dispatchEvent(new CustomEvent('map:set-radius', { detail: { km } }));
        },

        selectPoint({ lat, lng }) {
            if (! Number.isFinite(lat) || ! Number.isFinite(lng)) {
                return;
            }

            this.$wire.setPoint(lat, lng);

            const km = this.radiusKm();

            if (km !== null) {
                this.dispatchRadius(km);
            }
        },

        previewRadius(value) {
            const km = Number(value);

            if (! Number.isFinite(km)) {
                return;
            }

            const output = this.$el.querySelector('[data-radius-value]');

            if (output) {
                output.textContent = `${km.toLocaleString('es', { maximumFractionDigits: 1 })} km`;
            }

            this.dispatchRadius(km);
        },
    }));
};

document.addEventListener('alpine:init', registerAlpine);
document.addEventListener('livewire:init', registerAlpine);
registerAlpine();

// Hook de morph (JS-07): los <time> que el morph crea o actualiza se vuelven a
// formatear; los de cuenta atrás se re-sincronizan con su fecha nueva.
const registerLivewireHooks = () => {
    if (! window.Livewire || window.Livewire.__sddMorphHook) {
        return;
    }

    window.Livewire.__sddMorphHook = true;

    window.Livewire.hook('morph.updated', ({ el }) => {
        if (! (el instanceof HTMLElement)) {
            return;
        }

        const times = el.matches('time[datetime]')
            ? [el]
            : Array.from(el.querySelectorAll('time[datetime]'));

        const ancestor = el.closest('time[datetime]');

        if (times.length === 0 && ancestor) {
            times.push(ancestor);
        }

        times.forEach((time) => {
            if (time.hasAttribute('data-countdown')) {
                time.dispatchEvent(new CustomEvent('countdown:sync'));
            } else {
                formatTime(time);
            }
        });
    });
};

document.addEventListener('livewire:init', registerLivewireHooks);
registerLivewireHooks();

// M08/M10: arranque del mapa. El adaptador (resources/js/map/outage-map.js) es
// el único que conoce Leaflet; acá solo se instancia por contenedor y se
// conecta su contrato de eventos con la UI del panel. La inicialización es
// idempotente (WeakMap del adaptador), así que repetirla no duplica mapas.
const boots = new WeakMap();
const wiredPanels = new WeakSet();
let remainingTicker = null;

// La instancia vive detrás de la promesa del import dinámico de Leaflet.
async function withMap(element, callback) {
    // La promesa del import puede rechazar (red, chunk): no dejamos una
    // promesa sin manejar ni un clic muerto.
    const instance = await boots.get(element)?.catch(() => null);

    if (instance) {
        callback(instance);
    }
}

function appendListDetail(list, label, value, remaining = null) {
    const term = document.createElement('dt');
    term.className = 'text-text-muted';
    term.textContent = label;

    const detail = document.createElement('dd');
    detail.className = 'font-semibold';
    detail.textContent = value;

    if (remaining !== null) {
        detail.dataset.remaining = '';
        detail.dataset.expiresAt = remaining.expiresAt;
        detail.dataset.durationType = remaining.durationType;
    }

    list.append(term, detail);
}

// La lista es el complemento accesible del popup: mismo detalle, HTML
// semántico y solo nodos con textContent (nunca innerHTML).
function renderList(list, outages) {
    list.replaceChildren();

    outages.forEach((outage) => {
        const item = document.createElement('li');
        item.className = 'rounded-[var(--radius)] border border-border bg-bg p-4';

        const details = document.createElement('dl');
        details.className = 'grid gap-1 text-sm';

        appendListDetail(details, 'Inicio', formatDate(outage.started_at));
        appendListDetail(details, 'Restante', describeRemaining(outage), {
            expiresAt: outage.expires_at,
            durationType: outage.duration_type,
        });
        appendListDetail(details, 'Radio', formatRadius(outage.radius_m));

        item.append(details);

        if (outage.description) {
            const description = document.createElement('p');
            description.className = 'mt-2 text-sm text-text-muted';
            description.textContent = outage.description;
            item.append(description);
        }

        list.append(item);
    });
}

function wirePanel(panel) {
    const mapElement = panel.querySelector('[data-map]');

    if (! mapElement) {
        return;
    }

    const counter = panel.querySelector('[data-map-counter]');
    const section = panel.querySelector('[data-map-list-section]');
    const list = panel.querySelector('[data-map-list]');
    const fit = panel.querySelector('[data-map-fit]');
    const retry = panel.querySelector('[data-map-retry]');
    const tilesNote = panel.querySelector('[data-map-tiles-note]');

    const setCounter = (text) => {
        // aria-live: solo se escribe si el texto cambia, para no repetir el
        // anuncio en cada poll con el mismo conteo.
        if (counter && counter.textContent !== text) {
            counter.textContent = text;
        }
    };

    mapElement.addEventListener('map:outages-loading', (event) => {
        // El intento arrancó: el botón se oculta acá y no en el clic, así no
        // desaparece cuando el reload no llega a dispararse (F18).
        if (retry) {
            retry.hidden = true;
        }

        if (event.detail?.first) {
            setCounter('Cargando cortes…');
        }
    });

    mapElement.addEventListener('map:outages-updated', (event) => {
        const { count, outages, changed } = event.detail;

        if (count === 0) {
            setCounter('No hay cortes activos en el área visible.');
        } else if (count === 1) {
            setCounter('1 corte activo en el área visible.');
        } else {
            setCounter(`${count} cortes activos en el área visible.`);
        }

        if (fit) {
            fit.hidden = count === 0;
        }

        if (section) {
            section.hidden = count === 0;
        }

        if (list && changed) {
            renderList(list, outages);
        }
    });

    mapElement.addEventListener('map:outages-error', () => {
        // Si la primera carga falló, «Cargando cortes…» ya no es cierto: el
        // aviso de error es el que manda (F17).
        if (counter?.textContent === 'Cargando cortes…') {
            setCounter('');
        }

        if (retry) {
            retry.hidden = false;
        }
    });

    mapElement.addEventListener('map:tiles-error', () => {
        if (tilesNote) {
            tilesNote.hidden = false;
        }
    });

    if (retry) {
        retry.addEventListener('click', () => {
            withMap(mapElement, (instance) => instance.reload());
        });
    }

    if (fit) {
        fit.addEventListener('click', () => {
            withMap(mapElement, (instance) => instance.fitToOutages());
        });
    }
}

// El restante de la lista cambia con el reloj, no con el payload: un solo
// intervalo para todos los paneles, limpiado al navegar.
function startRemainingTicker() {
    if (remainingTicker !== null) {
        return;
    }

    remainingTicker = window.setInterval(() => {
        document.querySelectorAll('[data-remaining]').forEach((element) => {
            element.textContent = describeRemaining({
                duration_type: element.dataset.durationType,
                expires_at: element.dataset.expiresAt,
            });
        });
    }, 30000);
}

function bootMaps() {
    document.querySelectorAll('[data-map]').forEach((element) => {
        boots.set(element, createOutageMap(element, {
            mode: element.dataset.map,
            ...JSON.parse(element.dataset.mapConfig ?? '{}'),
        }));
    });

    document.querySelectorAll('[data-map-panel]').forEach((panel) => {
        if (! wiredPanels.has(panel)) {
            wiredPanels.add(panel);
            wirePanel(panel);
        }
    });

    if (document.querySelector('[data-map-panel]')) {
        startRemainingTicker();
    }
}

// `livewire:navigated` también corre en la carga inicial; el WeakMap y el
// WeakSet evitan duplicados en todos los casos.
document.addEventListener('livewire:navigating', () => {
    document.querySelectorAll('[data-map]').forEach((element) => {
        destroyMap(element);
        // La instancia murió: no dejar la promesa vieja en el WeakMap.
        boots.delete(element);
    });
    window.clearInterval(remainingTicker);
    remainingTicker = null;
});

document.addEventListener('livewire:navigated', bootMaps);

bootMaps();
