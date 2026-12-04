'use strict';

// ==========================================
// ADMIN RESERVATION CONFIRMATIONS
// ==========================================

const reservationConfirmations = {

    confirm_booking:
        'Confirm this reservation?\n\n' +
        'The group will be approved to use the ' +
        'gymnasium at the scheduled date and time.',

    confirm_cancellation:
        'Confirm this cancellation?\n\n' +
        'The reservation will be cancelled and ' +
        'its hold on the time slot will be released.'
};

document.addEventListener('submit', function (event) {

    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (!form.closest('.admin-reservations')) {
        return;
    }

    const submitter = event.submitter;

    if (!submitter || submitter.name !== 'action') {
        return;
    }

    const action = submitter.value;

    if (!Object.hasOwn(
        reservationConfirmations,
        action
    )) {
        return;
    }

    const approved = window.confirm(
        reservationConfirmations[action]
    );

    if (!approved) {
        event.preventDefault();
    }
});