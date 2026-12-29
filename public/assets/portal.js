document.querySelectorAll('.password-toggle').forEach((button) => {
    button.addEventListener('click', () => {
        const field = document.getElementById(button.getAttribute('aria-controls'));
        const visible = field.type === 'password';
        field.type = visible ? 'text' : 'password';
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.querySelector('.show-password').hidden = visible;
        button.querySelector('.hide-password').hidden = !visible;
    });
});

// Copies the text of a field, for example a password reset link.
document.querySelectorAll('[data-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        const field = document.getElementById(button.dataset.copy);
        field.select();
        try {
            await navigator.clipboard.writeText(field.value);
            button.textContent = 'Copied';
        } catch {
            button.textContent = 'Press Ctrl+C';
        }
    });
});

const menuButton = document.querySelector('.menu-toggle');
if (menuButton) {
    menuButton.addEventListener('click', () => {
        const expanded = menuButton.getAttribute('aria-expanded') === 'true';
        menuButton.setAttribute('aria-expanded', String(!expanded));
        document.getElementById('sidebar').classList.toggle('sidebar-open', !expanded);
    });
}

// Presentation only: give each table cell its column label so narrow screens can stack rows as records.
// The explicit roles keep table semantics when the stylesheet changes the display type. Compact tables
// marked data-no-stack (a few short columns) keep their grid at every width.
document.querySelectorAll('.table-wrap table:not([data-no-stack])').forEach((table) => {
    const headings = [...table.querySelectorAll('thead th')].map((heading) => heading.textContent.trim());
    table.setAttribute('role', 'table');
    table.querySelectorAll('thead, tbody').forEach((group) => group.setAttribute('role', 'rowgroup'));
    table.querySelectorAll('tr').forEach((row) => row.setAttribute('role', 'row'));
    table.querySelectorAll('thead th').forEach((heading) => heading.setAttribute('role', 'columnheader'));
    table.querySelectorAll('tbody tr').forEach((row) => {
        [...row.cells].forEach((cell, index) => {
            cell.setAttribute('role', 'cell');
            cell.dataset.label = headings[index] ?? '';
            // Empty cells would leave a label with no value in the stacked layout.
            cell.classList.toggle('is-blank', cell.childElementCount === 0 && cell.textContent.trim() === '');
        });
    });
    table.classList.add('is-stackable');
});

// Equipment catalogue (presentation only). The catalogue is still the GET form and the request is still the
// borrow-form POST; this script refreshes the results in place when the dates or filters change, keeps the
// student's selection, shows equipment details in a dialog and swaps in a symbol when a photograph fails.
const catalogueForm = document.getElementById('catalogue-filters');
const results = document.getElementById('equipment-results');
const MAX_UNITS = 10; // create_borrowing() accepts between 1 and 10 units.

function markMissingPhotos(root) {
    root.querySelectorAll('.equipment-photo img').forEach((image) => {
        const fail = () => image.closest('.equipment-photo').classList.add('is-fallback');
        if (image.complete && image.naturalWidth === 0) {
            fail();
        } else {
            image.addEventListener('error', fail, { once: true });
        }
    });
}
markMissingPhotos(document);
// After a failed submission the page marks the form's dialog so it reopens next to its error.
document.querySelector('dialog[data-reopen]')?.showModal();

// Record payment: the receipt must be the payment transaction reference, never the penalty's own reference.
// The server enforces the same rule; this only explains it before submitting.
document.addEventListener('input', (event) => {
    const field = event.target.closest?.('[data-penalty-reference]');
    if (field) {
        const same = field.value.trim().toUpperCase() === field.dataset.penaltyReference.toUpperCase();
        field.setCustomValidity(same ? 'Enter the payment transaction reference, not the penalty reference.' : '');
    }
});

document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-dialog]');
    if (opener) {
        const dialog = document.getElementById(opener.dataset.dialog);
        if (dialog && typeof dialog.showModal === 'function') {
            event.preventDefault();
            markMissingPhotos(dialog);
            dialog.showModal();
        }
        return;
    }
    if (event.target.closest('.dialog-close')) {
        event.target.closest('dialog').close();
    } else if (event.target instanceof HTMLDialogElement) {
        event.target.close(); // A click on the backdrop.
    }
});

const unitBoxes = () => [...document.querySelectorAll('input[name="equipment_ids[]"]')];

function updateSelection(note = '') {
    const boxes = unitBoxes();
    const chosen = boxes.filter((box) => box.checked);
    boxes.forEach((box) => {
        const limited = !box.checked && chosen.length >= MAX_UNITS;
        if (limited || box.dataset.limited === 'true') {
            box.disabled = limited;
            box.dataset.limited = String(limited);
            box.closest('.select-toggle').title = limited ? 'A request can include up to 10 units.' : '';
        }
    });
    const bar = document.querySelector('.selection-bar');
    if (bar) {
        bar.hidden = chosen.length === 0;
        bar.querySelector('.selection-total').textContent = String(chosen.length);
        bar.querySelector('.selection-noun').textContent = chosen.length === 1 ? 'unit selected' : 'units selected';
    }
    const summary = document.querySelector('.selection-summary');
    if (summary) {
        summary.hidden = chosen.length === 0 && note === '';
        summary.querySelector('.selection-count').textContent = chosen.length
            ? `${chosen.length} of up to ${MAX_UNITS} units selected`
            : 'No units selected yet. Choose equipment from the catalogue above.';
        const list = summary.querySelector('.selection-list');
        list.replaceChildren(...chosen.map((box) => {
            const item = document.createElement('li');
            const tag = document.createElement('span');
            tag.className = 'ref';
            tag.textContent = box.dataset.tag;
            item.append(box.dataset.name, ' ', tag);
            return item;
        }));
        summary.querySelector('.selection-note')?.remove();
        if (note) {
            const message = document.createElement('p');
            message.className = 'selection-note';
            message.setAttribute('role', 'status');
            message.textContent = note;
            summary.append(message);
        }
    }
    const submit = document.querySelector('#borrow-form [type="submit"]');
    if (submit) {
        submit.disabled = chosen.length === 0;
    }
}

document.addEventListener('change', (event) => {
    if (event.target.matches('input[name="equipment_ids[]"]')) {
        updateSelection();
    }
});

if (catalogueForm && results) {
    results.removeAttribute('aria-live');
    const status = document.createElement('p');
    status.className = 'visually-hidden';
    status.setAttribute('role', 'status');
    catalogueForm.append(status);

    const start = catalogueForm.querySelector('#start');
    const end = catalogueForm.querySelector('#end');
    const localNow = () => {
        const now = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
        return now.toISOString().slice(0, 16);
    };
    const setLimits = () => {
        if (start && end) {
            start.min = localNow();
            end.min = start.value || start.min;
        }
    };
    setLimits();

    let pending;
    let timer;
    const refresh = async () => {
        // Availability needs both times; wait until the second one is chosen.
        if (start && end && (start.value === '') !== (end.value === '')) {
            status.textContent = start.value ? 'Choose a return time to check availability.' : 'Choose a pickup time to check availability.';
            return;
        }
        const params = new URLSearchParams(new FormData(catalogueForm));
        const url = `index.php?${params}`;
        const kept = unitBoxes().filter((box) => box.checked).map((box) => box.value);
        const purpose = document.getElementById('purpose')?.value ?? '';
        pending?.abort();
        pending = new AbortController();
        results.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { credentials: 'same-origin', signal: pending.signal });
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.getElementById('equipment-results');
            if (!fresh || response.redirected) {
                window.location.href = url; // For example, the session ended: let the server handle it.
                return;
            }
            results.replaceChildren(...[...fresh.childNodes].map((node) => document.importNode(node, true)));
            history.replaceState(null, '', url);
            markMissingPhotos(results);
            let dropped = 0;
            kept.forEach((id) => {
                const box = unitBoxes().find((candidate) => candidate.value === id);
                if (box && !box.disabled) {
                    box.checked = true;
                } else {
                    dropped += 1;
                }
            });
            const field = document.getElementById('purpose');
            if (field && purpose && field.value === '') {
                field.value = purpose;
            }
            updateSelection(dropped ? `${dropped} selected ${dropped === 1 ? 'unit is' : 'units are'} not available for these dates and ${dropped === 1 ? 'was' : 'were'} removed from your selection.` : '');
            status.textContent = results.querySelector('.catalogue-header p, .alert-danger')?.textContent.trim() ?? '';
        } catch (error) {
            if (error.name !== 'AbortError') {
                catalogueForm.submit();
            }
        } finally {
            results.removeAttribute('aria-busy');
        }
    };
    const schedule = (delay) => {
        clearTimeout(timer);
        timer = setTimeout(refresh, delay);
    };
    catalogueForm.addEventListener('change', (event) => {
        if (event.target === start) {
            setLimits();
        }
        schedule(event.target.type === 'datetime-local' ? 450 : 0);
    });
    catalogueForm.querySelector('#q')?.addEventListener('input', () => schedule(400));
    catalogueForm.addEventListener('submit', (event) => {
        event.preventDefault();
        schedule(0);
    });
}
updateSelection();
