import { createOutageMap, destroyMap, describeRemaining, formatDate, formatRadius } from './map/outage-map';

// The server prints dates in UTC (<time datetime="...Z">) and here they are
// replaced with the text formatted in the browser's time zone (Intl).
const timeFormatter = new Intl.DateTimeFormat('en', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZoneName: 'short',
});

// A single <time> is formatted; invalid ones keep the server text.
const formatTime = (element) => {
    const date = new Date(element.getAttribute('datetime'));

    if (Number.isNaN(date.getTime())) {
        return;
    }

    element.textContent = timeFormatter.format(date);
};

// Re-applied to a subtree: on page load and, via Livewire's morph hook, to
// the nodes the morph creates or updates (JS-07). Countdown nodes are
// excluded: their text is managed by the `countdown` component
// (absolute formatting would override it).
const formatTimes = (root = document) => {
    root.querySelectorAll('time[datetime]:not([data-countdown])').forEach(formatTime);
};

// Forms with submission disabled until all their fields are valid,
// with each field's error visible as soon as it is touched. It is progressive
// enhancement: without JS the button stays active and the server validates.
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
        name: 'The name is required.',
        email: 'The email is required.',
        password: 'The password is required.',
        password_confirmation: 'The password confirmation is required.',
    };

    // The browser already knows the rules (required, type, minlength): its
    // verdict is read instead of repeating them.
    const messageFor = (field) => {
        if (field.validity.valueMissing) {
            return requiredMessages[field.name] ?? '';
        }

        if (field.validity.typeMismatch) {
            return 'The email is not valid.';
        }

        if (field.validity.tooShort) {
            return 'The password must be at least 8 characters.';
        }

        if (field.validity.customError) {
            return 'The password confirmation does not match.';
        }

        return '';
    };

    // The confirmation has no native rule comparing it with the
    // password: the verdict is passed with setCustomValidity, also each
    // time the password changes.
    const syncConfirmation = () => {
        if (password && confirmation) {
            confirmation.setCustomValidity(confirmation.value !== password.value ? 'The password confirmation does not match.' : '');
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

    // Browser autofill can fill fields without firing events:
    // it is recalculated on page load and when entering any field.
    window.addEventListener('load', refresh);
    form.addEventListener('focusin', refresh);

    refresh();
});

// Submission state: when a POST form is submitted its button is disabled and changes to
// "Sending…", and a second submit is ignored. It is progressive enhancement: without JS
// the button stays active with its original text and the server responds the same.
// Returns the form to its normal state (also if navigation never happens).
const stopSending = (form) => {
    const button = form.querySelector('button[type="submit"]');

    if (button?.dataset.label) {
        button.disabled = false;
        button.textContent = button.dataset.label;
        delete button.dataset.label;
    }

    delete form.dataset.sending;
};

// If navigation does not happen (network down, "Stop" button), the button cannot
// get stuck on "Sending…" until reload: it is restored after 15 s if the
// page is still visible. When navigating for real, the timer dies with it.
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
        button.textContent = 'Sending…';

        window.clearTimeout(sendingResetTimer);
        sendingResetTimer = window.setTimeout(() => {
            if (document.visibilityState === 'visible') {
                stopSending(form);
            }
        }, SENDING_RESET_MS);
    });
});

// The "back" button may restore the page as it was left (bfcache): pageshow
// with persisted reports that restoration and returns the button to its normal state.
window.addEventListener('pageshow', (event) => {
    if (! event.persisted) {
        return;
    }

    window.clearTimeout(sendingResetTimer);
    document.querySelectorAll('form[data-sending]').forEach(stopSending);
});

// "Show/Hide" buttons for password fields: they toggle the input type
// and its accessible text, with no server state.
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);

    if (! input) {
        return;
    }

    button.addEventListener('click', () => {
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(show));
    });
});

formatTimes();

// Mobile menu: the hamburger button shows or hides the nav links.
// aria-expanded stores the state; Escape closes it returning focus, a click
// outside the header closes it without moving focus, and switching to desktop closes it.
const navToggle = document.getElementById('nav-toggle');
const mainNav = document.getElementById('main-nav');

if (navToggle && mainNav) {
    const setNavOpen = (open) => {
        mainNav.classList.toggle('hidden', ! open);
        navToggle.setAttribute('aria-expanded', String(open));
        navToggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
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

    // Clicking the button itself does not close and reopen: the toggle already handles it.
    document.addEventListener('click', (event) => {
        if (navToggle.getAttribute('aria-expanded') === 'true' && ! event.target.closest('header')) {
            setNavOpen(false);
        }
    });

    // On desktop the panel is always visible; closing it on entry leaves mobile
    // closed when the window is shrunk again.
    const desktop = window.matchMedia('(min-width: 768px)');

    desktop.addEventListener('change', (event) => {
        if (event.matches) {
            setNavOpen(false);
        }
    });
}

// Countdown on the 429 page: the end is calculated only once and each
// second the actual remaining time is painted, so it does not lag if the tab
// loses focus. When it reaches zero it goes back to the previous page.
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
        element.textContent = 'You can try again now. Going back…';
        window.setTimeout(() => window.location.assign(target), 1000);
    }, 1000);
});

// M09: Alpine ↔ Livewire ↔ map bridge (D147, D150, D168).
// `alpine:init` may have fired before this module is evaluated (Livewire's script is
// classic and this module is `defer`): the flag makes registration idempotent and
// both events are listened to.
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

    // Countdown of remaining time: a single source (the UTC `datetime`
    // printed by the server) and an interval cleared on destroy.
    window.Alpine.data('countdown', () => ({
        interval: null,

        init() {
            this.sync();
            this.interval = window.setInterval(() => this.paint(), 30000);
        },

        destroy() {
            window.clearInterval(this.interval);
        },

        // The attribute is re-read: the morph may have changed the date.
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
                this.$el.textContent = 'Expired';
                window.clearInterval(this.interval);

                return;
            }

            this.$el.textContent = formatRemaining(remaining);
        },
    }));

    // Bridge for the creation form: the map notifies once per gesture and here
    // the form is synced (one request) and the radius is re-sent. The
    // slider does NOT touch `$wire`: it only draws and updates the text (T20).
    //
    // View contract: `x-ref="map"` on <x-map>, `x-ref="radius"` (or
    // `[data-radius-slider]`) on the range input, `[data-radius-value]` on the
    // radius text, and `x-on:input="previewRadius($event.target.value)"`.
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
                output.textContent = `${km.toLocaleString('en', { maximumFractionDigits: 1 })} km`;
            }

            this.dispatchRadius(km);
        },
    }));
};

document.addEventListener('alpine:init', registerAlpine);
document.addEventListener('livewire:init', registerAlpine);
registerAlpine();

// Morph hook (JS-07): <time> elements that the morph creates or updates are
// formatted again; countdown ones are re-synced with their new date.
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

// M08/M10: map startup. The adapter (resources/js/map/outage-map.js) is
// the only one that knows Leaflet; here it is only instantiated per container and
// its event contract is wired to the panel UI. Initialization is
// idempotent (adapter's WeakMap), so repeating it does not duplicate maps.
const boots = new WeakMap();
const wiredPanels = new WeakSet();
let remainingTicker = null;

// The instance lives behind the dynamic Leaflet import promise.
async function withMap(element, callback) {
    // The import promise may reject (network, chunk): we do not leave an unhandled
    // promise or a dead click.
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

// The list is the accessible complement to the popup: same detail, semantic HTML
// and only textContent nodes (never innerHTML).
function renderList(list, outages) {
    list.replaceChildren();

    outages.forEach((outage) => {
        const item = document.createElement('li');
        item.className = 'rounded-[var(--radius)] border border-border bg-bg p-4';

        const details = document.createElement('dl');
        details.className = 'grid gap-1 text-sm';

        appendListDetail(details, 'Start', formatDate(outage.started_at));
        appendListDetail(details, 'Remaining', describeRemaining(outage), {
            expiresAt: outage.expires_at,
            durationType: outage.duration_type,
        });
        appendListDetail(details, 'Radius', formatRadius(outage.radius_m));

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
        // aria-live: only written if the text changes, so the announcement is not
        // repeated on every poll with the same count.
        if (counter && counter.textContent !== text) {
            counter.textContent = text;
        }
    };

    mapElement.addEventListener('map:outages-loading', (event) => {
        // The attempt started: the button is hidden here and not on click, so it
        // does not disappear when the reload never fires (F18).
        if (retry) {
            retry.hidden = true;
        }

        if (event.detail?.first) {
            setCounter('Loading outages…');
        }
    });

    mapElement.addEventListener('map:outages-updated', (event) => {
        const { count, outages, changed } = event.detail;

        if (count === 0) {
            setCounter('There are no active outages in the visible area.');
        } else if (count === 1) {
            setCounter('1 active outage in the visible area.');
        } else {
            setCounter(`${count} active outages in the visible area.`);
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
        // If the first load failed, "Loading outages…" is no longer true: the
        // error message takes precedence (F17).
        if (counter?.textContent === 'Loading outages…') {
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

// The list's remaining time changes with the clock, not with the payload: a single
// interval for all panels, cleared on navigation.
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

// `livewire:navigated` also runs on the initial load; the WeakMap and the
// WeakSet prevent duplicates in all cases.
document.addEventListener('livewire:navigating', () => {
    document.querySelectorAll('[data-map]').forEach((element) => {
        destroyMap(element);
        // The instance died: do not leave the old promise in the WeakMap.
        boots.delete(element);
    });
    window.clearInterval(remainingTicker);
    remainingTicker = null;
});

document.addEventListener('livewire:navigated', bootMaps);

bootMaps();
