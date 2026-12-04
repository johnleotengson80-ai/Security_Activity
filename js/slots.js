'use strict';

// ==========================================
// SLOT EDITOR VALIDATION
// ==========================================

const editor = document.querySelector('#slot-editor');

function checkTimes() {

    if (!editor) return;

    const startField = editor.elements.start_time;
    const endField = editor.elements.end_time;
    const dateField = editor.elements.slot_date;

    const start = startField.value;
    const end = endField.value;

    // Use Philippine time regardless of browser timezone.

    const parts = new Intl.DateTimeFormat(
        'en-GB',
        {
            timeZone: 'Asia/Manila',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23'
        }
    ).formatToParts(new Date());

    const now = Object.fromEntries(
        parts.map(part => [part.type, part.value])
    );

    const today =
        now.year + '-' + now.month + '-' + now.day;

    const currentTime =
        now.hour + ':' + now.minute;

    const tooEarly =
        dateField.value === today &&
        start &&
        start <= currentTime;

    startField.setCustomValidity(
        tooEarly
            ? 'Choose a future start time.'
            : ''
    );

    endField.setCustomValidity(
        start && end && end <= start
            ? 'End time must be later than start time.'
            : ''
    );
}

if (editor) {

    editor.addEventListener('input', checkTimes);

    editor.addEventListener('submit', function (event) {

        checkTimes();

        if (!editor.reportValidity()) {
            event.preventDefault();
            return;
        }

        const actionField =
            editor.querySelector('input[name="action"]');

        if (actionField && actionField.value === 'edit') {

            const confirmed = window.confirm(
                'Save changes to this time slot?\n\n' +
                'Existing reservations linked to this slot ' +
                'will follow the updated schedule.'
            );

            if (!confirmed) {
                event.preventDefault();
            }
        }
    });

    checkTimes();
}

// ==========================================
// ADMIN ACTION CONFIRMATIONS
// ==========================================

const confirmationMessages = {

    close_slot:
        'Deactivate this time slot?\n\n' +
        'New bookings will be prevented. Existing ' +
        'reservations will not be cancelled.',

    open_slot:
        'Activate this time slot?\n\n' +
        'Bookings will be allowed if the slot is ' +
        'otherwise available and the date is not blocked.',

    block_date:
        'Block the selected date?\n\n' +
        'New bookings will be prevented for the entire ' +
        'date. Existing reservations will remain.',

    unblock_date:
        'Reopen the selected date?\n\n' +
        'Bookings may resume for eligible active ' +
        'time slots.'
};

document.addEventListener('submit', function (event) {

    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (!form.closest('.admin-slots')) {
        return;
    }

    if (form === editor) {
        return;
    }

    const submitter = event.submitter;

    if (!submitter || submitter.name !== 'action') {
        return;
    }

    const action = submitter.value;

    if (!Object.hasOwn(confirmationMessages, action)) {
        return;
    }

    if (!window.confirm(confirmationMessages[action])) {
        event.preventDefault();
    }
});