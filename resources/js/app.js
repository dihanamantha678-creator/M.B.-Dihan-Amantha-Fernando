import './bootstrap';
import './live'; // live updates (Part 5)
import './push'; // alerts on this device, even when DMEAS is closed (FR-30)

// The map (Part 8) is big, so it is only downloaded on the page that has one.
if (document.getElementById('dmeas-map')) {
    import('./map');
}
// The same for the admin forms that place shelters, hospitals and routes on a map (8.5).
if (document.querySelector('[data-place-picker], [data-route-drawer]')) {
    import('./map-picker');
}

// Bootstrap 5 JavaScript for dropdowns, alerts and modals.
// (Bootstrap's CSS, its icons and the font are imported in resources/css/app.css.)
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

// Helpers for the location fields (FR-11).
// Coordinates are kept to 7 decimal places (about 1 cm), without padding them with zeros.
const setCoordinates = (form, latitude, longitude) => {
    form.querySelector('[name="latitude"]').value = String(Number(Number(latitude).toFixed(7)));
    form.querySelector('[name="longitude"]').value = String(Number(Number(longitude).toFixed(7)));
    // Tell anything watching the boxes, such as a map pin (8.5). 'change', not 'input':
    // the report form treats 'input' as numbers typed by hand.
    ['latitude', 'longitude'].forEach((name) => {
        form.querySelector(`[name="${name}"]`).dispatchEvent(new Event('change', { bubbles: true }));
    });
};

// Sets a hidden field if the form has it. The report form has location_source and
// location_accuracy; the register and profile forms do not, so nothing happens there.
const setHidden = (form, name, value) => {
    const field = form.querySelector(`[name="${name}"]`);
    if (field) {
        field.value = value;
    }
};

// 30 -> "30 m", 3240 -> "3.2 km"
const describeDistance = (metres) => (metres < 1000
    ? `${Math.max(1, Math.round(metres))} m`
    : `${(metres / 1000).toFixed(1).replace(/\.0$/, '')} km`);

// "Use my current location" buttons: fill the latitude and longitude fields from the device (FR-11).
// A laptop has no GPS chip, so the browser estimates from Wi-Fi or the internet address.
// coords.accuracy says how far off the estimate may be, in metres.
// One listener for the whole page (not one per button), so buttons that live updates
// add later, such as on the Teams page, work too.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-gps-fill]');
    if (!button) {
        return;
    }

    const form = button.closest('form');
    const status = form.querySelector('[data-gps-status]');

    if (!navigator.geolocation) {
        status.textContent = 'This browser cannot share its location.';
        return;
    }

    status.classList.remove('is-rough');
    status.textContent = 'Finding your location...';
    navigator.geolocation.getCurrentPosition(
        (position) => {
            const { latitude, longitude, accuracy } = position.coords;
            setCoordinates(form, latitude, longitude);
            setHidden(form, 'location_source', 'gps');
            setHidden(form, 'location_accuracy', Math.round(accuracy));

            const isRough = accuracy > Number(button.dataset.roughAfter || 500);
            status.classList.toggle('is-rough', isRough);
            status.textContent = isRough
                ? `Location added, but it is only accurate to about ${describeDistance(accuracy)}. ${button.dataset.roughMessage || ''}`.trim()
                : `Location added, accurate to about ${describeDistance(accuracy)}.`;
        },
        () => {
            status.textContent = button.dataset.blockedMessage || 'Location was blocked. Your district centre will be used instead.';
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
});

// Report form: numbers typed into the boxes by hand have no known accuracy.
// (Setting .value from code does not fire the 'input' event, so only real typing lands here.)
document.querySelectorAll('[name="location_source"]').forEach((sourceField) => {
    const { form } = sourceField;
    form.querySelectorAll('[name="latitude"], [name="longitude"]').forEach((input) => {
        input.addEventListener('input', () => {
            sourceField.value = 'typed';
            setHidden(form, 'location_accuracy', '');
            form.querySelector('[data-gps-status]')?.classList.remove('is-rough');
        });
    });
});

// Admin staff form (FR-07): show the department field only for department officers
// and the team field only for responders. Without JavaScript both fields simply stay visible.
document.querySelectorAll('[data-role-select]').forEach((select) => {
    const form = select.closest('form');
    const showFieldsForRole = () => {
        form.querySelectorAll('[data-role-field]').forEach((field) => {
            field.hidden = field.dataset.roleField !== select.value;
        });
    };

    select.addEventListener('change', showFieldsForRole);
    showFieldsForRole();
});

// Ask before destructive actions. Use: <form data-confirm="Deactivate this account?">
// One listener for the whole page, so forms added later by live updates (Release buttons) work too.
// The last argument, true, runs it before any other submit handler (the "capture" phase).
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
}, true);

// Report form: "Use my home location" copies the saved home coordinates into the form.
document.querySelectorAll('[data-fill-coords]').forEach((button) => {
    button.addEventListener('click', () => {
        const form = button.closest('form');
        setCoordinates(form, button.dataset.lat, button.dataset.lng);
        setHidden(form, 'location_source', 'home');
        setHidden(form, 'location_accuracy', '');

        const status = form.querySelector('[data-gps-status]');
        if (status) {
            status.classList.remove('is-rough');
            status.textContent = 'Your home location has been added.';
        }
    });
});

// Report form evidence (FR-14, FR-15): show the chosen files and check them before sending.
// The server checks again (a browser can be changed), but this stops a 100 MB upload that would fail anyway.
document.querySelectorAll('[data-media-input]').forEach((input) => {
    const fieldset = input.closest('fieldset');
    const preview = fieldset.querySelector('[data-media-preview]');
    const error = fieldset.querySelector('[data-media-error]');
    const maxFiles = Number(input.dataset.maxFiles);
    const maxBytes = Number(input.dataset.maxMb) * 1024 * 1024;
    const allowedTypes = ['image/jpeg', 'image/png', 'video/mp4'];
    let previewUrls = [];

    const sizeText = (bytes) => (bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`);

    input.addEventListener('change', () => {
        // Free the memory used by the last preview.
        previewUrls.forEach((url) => URL.revokeObjectURL(url));
        previewUrls = [];
        preview.replaceChildren();

        const files = Array.from(input.files);
        const problems = [];

        if (files.length > maxFiles) {
            problems.push(`You chose ${files.length} files. You can attach up to ${maxFiles}.`);
        }
        files.forEach((file) => {
            if (!allowedTypes.includes(file.type)) {
                problems.push(`${file.name} is not a JPG, PNG or MP4 file.`);
            } else if (file.size > maxBytes) {
                problems.push(`${file.name} is larger than ${input.dataset.maxMb} MB.`);
            }
        });

        if (problems.length > 0) {
            error.textContent = `${problems.join(' ')} Please choose again.`;
            input.value = ''; // clear the choice so these files are not sent
            return;
        }
        error.textContent = '';

        files.forEach((file) => {
            const item = document.createElement('li');
            if (file.type.startsWith('image/')) {
                const url = URL.createObjectURL(file);
                previewUrls.push(url);
                const img = document.createElement('img');
                img.src = url;
                img.alt = '';
                item.append(img);
            } else {
                const icon = document.createElement('i');
                icon.className = 'bi bi-camera-video';
                icon.setAttribute('aria-hidden', 'true');
                item.append(icon);
            }
            const label = document.createElement('span');
            label.textContent = `${file.name} (${sizeText(file.size)})`; // textContent: never treated as HTML
            item.append(label);
            preview.append(item);
        });
    });
});

// Forms with data-sending-label: stop double sending while a large upload is on its way.
document.querySelectorAll('form[data-sending-label]').forEach((form) => {
    const button = form.querySelector('[type="submit"]');
    const originalLabel = button.innerHTML;

    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return; // the officer pressed Cancel on a confirm question
        }
        button.disabled = true;
        button.textContent = form.dataset.sendingLabel;
    });

    // Coming back with the browser's Back button: make the button usable again.
    window.addEventListener('pageshow', () => {
        button.disabled = false;
        button.innerHTML = originalLabel;
    });
});

// Message threads (FR-60) scroll inside their panel: start at the bottom, where the newest message is.
document.querySelectorAll('[data-thread]').forEach((thread) => {
    thread.scrollTop = thread.scrollHeight;
});

// Search forms (incident history, FR-57): leave empty filters out of the address, so a search
// reads /history?type=1&district=Colombo, not ...&to=&status=&q=. Clean links are easier to share.
// The formdata event lets the page edit what is sent, without touching the fields themselves.
document.querySelectorAll('form[data-drop-empty]').forEach((form) => {
    form.addEventListener('formdata', (event) => {
        [...event.formData.entries()]
            .filter(([, value]) => value === '')
            .forEach(([name]) => event.formData.delete(name));
    });
});

// ---------- Log-in pages (Part 11) ----------

// Show or hide a password. The button says what it will do next, for screen readers too.
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const field = document.getElementById(button.dataset.passwordToggle);
    if (!field) {
        return;
    }
    button.hidden = false; // hidden in the HTML, so it only appears when it works
    button.addEventListener('click', () => {
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.querySelector('.bi').className = `bi ${show ? 'bi-eye-slash' : 'bi-eye'}`;
    });
});

// Forms with data-busy: while sending, the button says "Logging in..." and can't be pressed twice.
// Like data-sending-label above, but it keeps the button's icon.
document.querySelectorAll('form[data-busy]').forEach((form) => {
    const button = form.querySelector('[type="submit"]');
    const text = button?.querySelector('[data-busy-text]');
    if (!button || !text) {
        return;
    }
    const idle = text.textContent;

    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }
        text.textContent = text.dataset.busyText;
        button.classList.add('is-busy');
        button.disabled = true;
    });

    // Back to this page with the browser's Back button: the button works again.
    window.addEventListener('pageshow', () => {
        text.textContent = idle;
        button.classList.remove('is-busy');
        button.disabled = false;
    });
});
