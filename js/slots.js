const editor = document.querySelector('#slot-editor');
function checkTimes() {
    const start = editor.elements.start_time.value;
    const end = editor.elements.end_time;
    // Compare against gym time even when the browser is in another time zone.
    const parts = new Intl.DateTimeFormat('en-GB', {timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit',
        day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}).formatToParts(new Date());
    const now = Object.fromEntries(parts.map(part => [part.type, part.value]));
    const today = now.year + '-' + now.month + '-' + now.day;
    const tooEarly = editor.elements.slot_date.value === today && start && start <= now.hour + ':' + now.minute;
    editor.elements.start_time.setCustomValidity(tooEarly ? 'Choose a future start time.' : '');
    end.setCustomValidity(start && end.value && end.value <= start ? 'End time must be later than start time.' : '');
}
editor.addEventListener('input', checkTimes);
checkTimes();
