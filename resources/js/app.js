import { createOutageMap, destroyMap } from './map/outage-map';

// El servidor imprime las fechas en UTC (<time datetime="...Z">) y aquí se
// reemplazan por el texto formateado en la zona horaria del navegador (Intl).
const formatter = new Intl.DateTimeFormat('es', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZoneName: 'short',
});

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

document.querySelectorAll('time[datetime]').forEach((element) => {
    const date = new Date(element.getAttribute('datetime'));

    if (Number.isNaN(date.getTime())) {
        return;
    }

    element.textContent = formatter.format(date);
});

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

// M08: arranque del mapa. El adaptador (resources/js/map/outage-map.js) es el
// único que conoce Leaflet; acá solo se instancia por contenedor. La
// inicialización es idempotente (WeakMap), así que repetirla no duplica mapas.
function bootMaps() {
    document.querySelectorAll('[data-map]').forEach((element) => {
        createOutageMap(element, {
            mode: element.dataset.map,
            ...JSON.parse(element.dataset.mapConfig ?? '{}'),
        });
    });
}

// Con Livewire (M09) `livewire:navigated` también corre en la carga inicial;
// hoy, sin Livewire instalado, el arranque es la llamada directa. El WeakMap
// evita duplicados en todos los casos.
document.addEventListener('livewire:navigating', () => {
    document.querySelectorAll('[data-map]').forEach(destroyMap);
});

document.addEventListener('livewire:navigated', bootMaps);

bootMaps();
