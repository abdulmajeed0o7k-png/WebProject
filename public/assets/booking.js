// Module 2 booking times. The forms also work without this file, and the server checks everything again.
document.querySelectorAll('[data-booking-times]').forEach((form) => {
    const [date, start, end] = ['date', 'start', 'end'].map((name) => form.elements[name]);
    const hint = form.querySelector('[data-duration]');
    const rule = hint.textContent;

    function minutesBetween() {
        return (new Date(`2000-01-01T${end.value}`) - new Date(`2000-01-01T${start.value}`)) / 60000;
    }

    // Suggests an end time one hour after the start time.
    function suggestEnd() {
        if (!start.value || end.value) return;
        const [hour, minute] = start.value.split(':').map(Number);
        if (hour < 23) end.value = `${String(hour + 1).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
    }

    // Explains a wrong time before the form is sent.
    function checkTimes() {
        [date, start, end].forEach((field) => field.setCustomValidity(''));
        if (!date.value && !start.value && !end.value) return;
        const missing = [date, start, end].find((field) => !field.value);
        if (missing) {
            missing.setCustomValidity('Choose the date, the start time and the end time.');
        } else if (minutesBetween() <= 0) {
            end.setCustomValidity('The end time must be after the start time.');
        } else if (minutesBetween() < 30 || minutesBetween() > 480) {
            end.setCustomValidity('A booking must be between 30 minutes and 8 hours long.');
        }
    }

    // Shows how long the booking is while the user chooses the times.
    function showDuration() {
        const minutes = start.value && end.value ? minutesBetween() : 0;
        const hours = Math.floor(minutes / 60);
        const parts = [hours ? `${hours} hour${hours === 1 ? '' : 's'}` : '', minutes % 60 ? `${minutes % 60} minutes` : ''];
        hint.textContent = minutes > 0 ? `Length: ${parts.filter(Boolean).join(' ')}. ${rule}` : rule;
    }

    start.addEventListener('change', () => { suggestEnd(); checkTimes(); showDuration(); });
    form.addEventListener('input', () => { checkTimes(); showDuration(); });
    checkTimes();
    showDuration();
});
