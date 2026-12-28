// Module 4 form checks. The server checks everything again.

const DAY = 86400000;

function formatMoney(field) {
    const value = field.value.trim();
    const valid = /^\d{1,8}(\.\d{1,2})?$/.test(value);
    field.setCustomValidity(value === '' || valid ? '' : 'Enter an amount such as 25 or 25.50, with up to two decimal places.');
    if (valid) {
        field.value = Number(value).toFixed(2);
        // Full payment only: the amount must equal the fine.
        const { expected } = field.dataset;
        if (expected !== undefined && field.value !== expected) {
            field.setCustomValidity(Number(value) < Number(expected)
                ? `Partial payments are not accepted. Enter the full fine of RM ${expected}.`
                : `The amount is more than the fine of RM ${expected}.`);
        }
    }
    return valid;
}

// Build a local date, so the time zone cannot change the day.
function localDate(value) {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
}

function describeDueDate(field) {
    const hint = document.getElementById(field.dataset.dueHint);
    if (!field.value) {
        field.setCustomValidity('Choose a payment due date.');
        if (hint) hint.textContent = '';
        return;
    }
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const days = Math.round((localDate(field.value) - today) / DAY);
    field.setCustomValidity(days < 0 ? 'The payment due date must be today or later.' : '');
    if (hint) {
        const date = localDate(field.value).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
        hint.textContent = days < 0 ? 'This date has passed.' : `Payment due ${days === 0 ? 'today' : `in ${days} day${days === 1 ? '' : 's'}`} (${date}).`;
    }
}

function checkNotFuture(field) {
    const chosen = field.value ? new Date(field.value) : null;
    field.setCustomValidity(chosen && chosen > new Date() ? 'Enter an incident time that is not in the future.' : '');
}

function checkPeriod(toField) {
    const fromField = document.getElementById(toField.dataset.notBefore);
    const invalid = fromField && fromField.value && toField.value && toField.value < fromField.value;
    toField.setCustomValidity(invalid ? 'The To date must be on or after the From date.' : '');
}

function choosePeriod(select) {
    const [from, to] = select.value.split('|');
    document.getElementById(select.dataset.periodFrom).value = from;
    document.getElementById(select.dataset.periodTo).value = to;
    checkPeriod(document.getElementById(select.dataset.periodTo));
    select.form.requestSubmit();
}

function countCharacters(area) {
    const output = document.getElementById(area.dataset.count);
    if (output) {
        const missing = area.minLength - area.value.trim().length;
        const count = missing > 0 && area.value !== '' ? missing : area.maxLength - area.value.length;
        output.textContent = `${count} ${missing > 0 && area.value !== '' ? 'more ' : ''}character${count === 1 ? '' : 's'} ${missing > 0 && area.value !== '' ? 'needed' : 'left'}.`;
    }
}

function clearSearch(form) {
    form.querySelectorAll('input[type="search"], select').forEach((field) => { field.value = ''; });
    form.requestSubmit();
}

document.querySelectorAll('[data-money]').forEach((field) => {
    field.addEventListener('blur', () => formatMoney(field));
    // Clear the old error while typing, so Enter can send the form.
    field.addEventListener('input', () => field.setCustomValidity(''));
});
document.querySelectorAll('[data-due-hint]').forEach((field) => {
    describeDueDate(field);
    field.addEventListener('input', () => describeDueDate(field));
});
document.querySelectorAll('[data-not-future]').forEach((field) => field.addEventListener('input', () => checkNotFuture(field)));
document.querySelectorAll('[data-not-before]').forEach((toField) => {
    const fromField = document.getElementById(toField.dataset.notBefore);
    [toField, fromField].forEach((field) => field?.addEventListener('input', () => checkPeriod(toField)));
});
document.querySelectorAll('[data-period-from]').forEach((select) => select.addEventListener('change', () => choosePeriod(select)));
document.querySelectorAll('[data-count]').forEach((area) => {
    countCharacters(area);
    area.addEventListener('input', () => countCharacters(area));
});
document.querySelectorAll('[data-auto-submit]').forEach((select) => select.addEventListener('change', () => select.form.requestSubmit()));
document.querySelectorAll('[data-clear-search]').forEach((button) => button.addEventListener('click', () => clearSearch(button.form)));

document.querySelectorAll('.step-tabs .tab-selected').forEach((tab) => {
    const strip = tab.parentElement;
    strip.scrollLeft = tab.offsetLeft - (strip.clientWidth - tab.offsetWidth) / 2;
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form.method.toLowerCase() !== 'post') {
        return;
    }
    form.querySelectorAll('[data-money]').forEach(formatMoney);
    form.querySelectorAll('[data-due-hint]').forEach(describeDueDate);
    form.querySelectorAll('[data-not-future]').forEach(checkNotFuture);
    if (!form.checkValidity()) {
        event.preventDefault();
        form.reportValidity();
        return;
    }
    if (form.dataset.sending) {
        event.preventDefault();
        return;
    }
    form.dataset.sending = 'true';
    form.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = true; });
});

// The Back button can restore a page with disabled buttons; enable them again.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-sending]').forEach((form) => {
            delete form.dataset.sending;
            form.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = false; });
        });
    }
});
