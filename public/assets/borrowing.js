// Module 3 (hardware borrowing and return) browser behaviour. Every rule here is also enforced by the server in
// app/modules/borrowing.php; the script only explains problems before a form is sent and prevents repeat submissions.
// Bootstrap's bundle (loaded by the layout) supplies the modal used for confirmations.

// 1. Confirmation modal ---------------------------------------------------------------------------------------------
// A form with data-confirm asks before it is submitted. The borrowing request form shows a review of the request.
let confirmModal = null;
function confirmDialog() {
    if (confirmModal) return confirmModal;
    const element = document.createElement('div');
    element.className = 'modal fade';
    element.tabIndex = -1;
    element.setAttribute('aria-labelledby', 'confirm-title');
    element.setAttribute('aria-hidden', 'true');
    const dialog = document.createElement('div');
    dialog.className = 'modal-dialog modal-dialog-centered';
    const content = document.createElement('div');
    content.className = 'modal-content';
    const header = document.createElement('div');
    header.className = 'modal-header';
    const title = document.createElement('h2');
    title.className = 'modal-title';
    title.id = 'confirm-title';
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('data-bs-dismiss', 'modal');
    close.setAttribute('aria-label', 'Close');
    header.append(title, close);
    const body = document.createElement('div');
    body.className = 'modal-body';
    const footer = document.createElement('div');
    footer.className = 'modal-footer';
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'btn btn-outline-primary';
    back.setAttribute('data-bs-dismiss', 'modal');
    const accept = document.createElement('button');
    accept.type = 'button';
    accept.className = 'btn btn-primary';
    footer.append(back, accept);
    content.append(header, body, footer);
    dialog.append(content);
    element.append(dialog);
    document.body.append(element);
    confirmModal = { element, title, body, back, accept, modal: new window.bootstrap.Modal(element) };
    return confirmModal;
}

function requestReview(form) {
    const nodes = [];
    const chosen = [...document.querySelectorAll('input[name="equipment_ids[]"]:checked')];
    const intro = document.createElement('p');
    intro.textContent = `${chosen.length} ${chosen.length === 1 ? 'unit' : 'units'} for ${form.dataset.period ?? 'the chosen dates'}:`;
    const list = document.createElement('ul');
    list.className = 'list-group list-group-flush mb-3';
    chosen.forEach((box) => {
        const item = document.createElement('li');
        item.className = 'list-group-item d-flex justify-content-between gap-3 px-0';
        const name = document.createElement('span');
        name.textContent = box.dataset.name;
        const tag = document.createElement('span');
        tag.className = 'ref text-body-secondary';
        tag.textContent = box.dataset.tag;
        item.append(name, tag);
        list.append(item);
    });
    const purpose = document.createElement('p');
    purpose.className = 'mb-0';
    const label = document.createElement('strong');
    label.textContent = 'Purpose: ';
    purpose.append(label, form.elements.purpose.value.trim());
    const note = document.createElement('p');
    note.className = 'form-text mb-0';
    note.textContent = 'Availability, your clearance and any restriction are checked again when you confirm.';
    nodes.push(intro, list, purpose, note);
    return nodes;
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.confirm !== undefined && form.dataset.confirmed !== 'true') {
        event.preventDefault();
        if (!window.bootstrap?.Modal) {
            // Without the modal library, fall back to the browser's own confirmation.
            if (window.confirm(form.dataset.confirm)) {
                form.dataset.confirmed = 'true';
                form.requestSubmit(event.submitter ?? undefined);
            }
            return;
        }
        const dialog = confirmDialog();
        dialog.title.textContent = form.dataset.confirmTitle ?? 'Please confirm';
        dialog.body.replaceChildren(...(form.id === 'borrow-form' ? requestReview(form) : [Object.assign(document.createElement('p'), {
            className: 'mb-0', textContent: form.dataset.confirm,
        })]));
        dialog.back.textContent = form.dataset.confirmBack ?? 'Go back';
        dialog.accept.textContent = form.dataset.confirmAction ?? 'Confirm';
        dialog.accept.className = `btn ${form.dataset.confirmDanger !== undefined ? 'btn-danger' : 'btn-primary'}`;
        dialog.accept.onclick = () => {
            form.dataset.confirmed = 'true';
            dialog.modal.hide();
            form.requestSubmit(event.submitter ?? undefined);
        };
        dialog.modal.show();
        return;
    }
    // 2. One submission per click: the server would reject a repeat, but this avoids the confusing error.
    if (form.dataset.once !== undefined) {
        if (form.dataset.sending === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.sending = 'true';
        const button = event.submitter ?? form.querySelector('[type="submit"]');
        if (button) {
            button.dataset.label = button.textContent;
            button.textContent = 'Saving…';
            button.setAttribute('aria-disabled', 'true');
            button.classList.add('disabled');
        }
    }
});
// Returning with the browser's back button restores the page from cache; let its forms be used again.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[data-sending="true"]').forEach((form) => {
        form.dataset.sending = 'false';
        form.dataset.confirmed = 'false';
        form.querySelectorAll('[data-label]').forEach((button) => {
            button.textContent = button.dataset.label;
            button.classList.remove('disabled');
            button.removeAttribute('aria-disabled');
        });
    });
});

// 3. Date ranges ----------------------------------------------------------------------------------------------------
// An input with data-after="id" must be later than (or, for dates, not before) the input it names.
function checkRange(field) {
    const earlier = document.getElementById(field.dataset.after);
    if (!earlier) return;
    const sameDayAllowed = field.type === 'date';
    const invalid = field.value !== '' && earlier.value !== ''
        && (sameDayAllowed ? field.value < earlier.value : field.value <= earlier.value);
    field.setCustomValidity(invalid ? (field.dataset.afterMessage ?? 'Choose a later date than the first one.') : '');
}
const rangeFields = () => [...document.querySelectorAll('[data-after]')];
// Times marked data-min-now cannot be in the past (pickup and return times, checkout deadlines).
const localNow = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
document.querySelectorAll('input[type="datetime-local"][data-min-now]').forEach((field) => {
    field.min = localNow();
    field.addEventListener('focus', () => { field.min = localNow(); });
});
document.addEventListener('input', (event) => {
    rangeFields().filter((field) => field === event.target || field.dataset.after === event.target.id).forEach(checkRange);
});
rangeFields().forEach(checkRange);

// A form with data-autosubmit reloads its report as soon as a valid choice is made.
document.querySelectorAll('form[data-autosubmit]').forEach((form) => {
    form.addEventListener('change', () => {
        rangeFields().forEach(checkRange);
        if (form.checkValidity()) {
            form.requestSubmit();
        } else {
            form.reportValidity();
        }
    });
});

// 4. Checkout at the desk -------------------------------------------------------------------------------------------
document.querySelectorAll('form[data-checkout]').forEach((form) => {
    const units = [...form.querySelectorAll('.verify-unit')];
    const identity = form.querySelector('[name="identity_checked"]');
    const deadline = form.querySelector('[name="expected_return"]');
    const agreement = form.querySelector('.deadline-agreement');
    const agreed = form.querySelector('[name="deadline_agreed"]');
    const progress = form.querySelector('.verify-progress');
    const submit = form.querySelector('[type="submit"]');
    const hint = form.querySelector('[data-ready-hint]');
    const update = () => {
        const done = units.filter((unit) => unit.checked).length;
        if (progress) progress.textContent = `${done} of ${units.length} ${units.length === 1 ? 'unit' : 'units'} verified`;
        const revised = deadline && deadline.value !== deadline.dataset.requested;
        if (agreement) agreement.hidden = !revised;
        if (agreed) {
            agreed.required = Boolean(revised);
            if (!revised) agreed.checked = false;
        }
        const ready = done === units.length && (!identity || identity.checked);
        submit.disabled = !ready;
        // Say why the button is greyed out, in words, next to it.
        if (hint) {
            const missing = [];
            if (identity && !identity.checked) missing.push('the student card');
            if (done < units.length) missing.push(units.length - done === 1 ? '1 more unit' : `${units.length - done} more units`);
            hint.textContent = ready ? '' : `To collect the equipment, tick ${missing.join(' and ')} in step 1.`;
        }
    };
    form.querySelector('[data-verify-all]')?.addEventListener('click', () => {
        units.forEach((unit) => { unit.checked = true; });
        update();
    });
    form.addEventListener('change', update);
    form.addEventListener('input', update);

    // Saving a pickup correction reloads the page. Keep the ticks and deadline the staff member already entered,
    // so the checkout does not have to be filled in again. The server still checks everything on checkout.
    const reference = form.querySelector('[name="reference"]')?.value;
    const key = `myfklab-checkout:${reference}`;
    const correction = form.closest('.staff-actions')?.querySelector('form [name="action"][value="update_request"]')?.form;
    correction?.addEventListener('submit', () => {
        try {
            sessionStorage.setItem(key, JSON.stringify({
                identity: Boolean(identity?.checked),
                units: units.filter((unit) => unit.checked).map((unit) => unit.value),
                deadline: deadline && deadline.value !== deadline.dataset.requested ? deadline.value : '',
                agreed: Boolean(agreed?.checked),
            }));
        } catch { /* storage unavailable: the form simply starts empty */ }
    });
    try {
        const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
        sessionStorage.removeItem(key);
        if (saved) {
            if (identity) identity.checked = saved.identity;
            units.forEach((unit) => { unit.checked = saved.units.includes(unit.value); });
            if (deadline && saved.deadline) deadline.value = saved.deadline;
            if (agreed) agreed.checked = saved.agreed;
        }
    } catch { /* ignore unreadable saved state */ }
    update();
});

// 5. Return inspection ----------------------------------------------------------------------------------------------
document.querySelectorAll('form[data-inspection]').forEach((form) => {
    const rows = [...form.querySelectorAll('[data-inspection-row]')];
    const all = form.querySelector('[data-select-all]');
    const submit = form.querySelector('[type="submit"]');
    const update = () => {
        let selected = 0;
        rows.forEach((row) => {
            const pick = row.querySelector('.inspect-select');
            const condition = row.querySelector('select');
            const note = row.querySelector('input[type="text"], textarea');
            const hint = row.querySelector('.condition-hint');
            condition.disabled = !pick.checked;
            note.disabled = !pick.checked;
            const needsNote = pick.checked && condition.value !== 'GOOD';
            note.required = needsNote;
            note.placeholder = !pick.checked ? 'Tick the item first' : !needsNote ? 'Optional note'
                : condition.value === 'MISSING' ? 'Required: when and where it was last seen'
                    : 'Required: describe the damage';
            if (hint) {
                hint.textContent = !pick.checked ? '' : {
                    GOOD: 'Returns the unit to service.',
                    MINOR_DAMAGE: 'Unit goes to maintenance; a damage violation is sent for penalty review.',
                    SEVERE_DAMAGE: 'Unit goes to maintenance; a damage violation is sent for penalty review.',
                    MISSING: 'No return time is recorded; the unit is marked missing and a loss violation is sent for review.',
                }[condition.value];
            }
            row.classList.toggle('table-active', pick.checked);
            if (pick.checked) selected += 1;
        });
        if (all) {
            all.checked = selected === rows.length;
            all.indeterminate = selected > 0 && selected < rows.length;
        }
        submit.disabled = selected === 0;
        submit.textContent = selected > 1 ? `Save inspection for ${selected} items` : 'Save inspection';
        const hint = form.querySelector('[data-ready-hint]');
        if (hint) hint.textContent = selected === 0 ? 'Tick at least one item above to save an inspection.' : '';
    };
    all?.addEventListener('change', () => {
        rows.forEach((row) => { row.querySelector('.inspect-select').checked = all.checked; });
        update();
    });
    form.addEventListener('change', update);
    update();
});

// 6. Live deadlines -------------------------------------------------------------------------------------------------
// [data-deadline] holds an ISO time; the text says how long remains, or how long the item has been overdue.
function duration(milliseconds) {
    const minutes = Math.floor(Math.abs(milliseconds) / 60000);
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    if (days) return `${days} d ${hours} h`;
    return hours ? `${hours} h ${minutes % 60} min` : `${minutes % 60} min`;
}
function tick() {
    document.querySelectorAll('[data-deadline]').forEach((element) => {
        const remaining = new Date(element.dataset.deadline).getTime() - Date.now();
        if (Number.isNaN(remaining)) return;
        element.textContent = remaining >= 0 ? `Due in ${duration(remaining)}` : `Overdue by ${duration(remaining)}`;
        element.classList.toggle('text-danger', remaining < 0);
    });
}
tick();
setInterval(tick, 30000);
