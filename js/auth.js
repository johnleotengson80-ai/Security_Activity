document.querySelectorAll('.password-toggle').forEach(button => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    button.hidden = false;
    button.addEventListener('click', () => {
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(reveal));
    });
});

function countdown(element, update) {
    const end = Date.now() + Number(element.dataset.wait) * 1000;
    function tick() {
        const seconds = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        update(seconds);
        if (seconds) setTimeout(tick, 1000);
    }
    tick();
}

const lock = document.querySelector('#lock-countdown');

if (lock) {
    const attempts = document.querySelector('#login-attempts');

    countdown(lock, seconds => {
        const link = document.querySelector('#register-link');
        const loginButton = document.querySelector('#login-button');

        loginButton.disabled = seconds > 0;

        if (seconds > 0) {
            link.removeAttribute('href');
            link.setAttribute('aria-disabled', 'true');

            if (attempts) {
                attempts.textContent =
                    'You have 0 attempts remaining.';

                attempts.dataset.remaining = '0';
            }

        } else {
            link.href = '?page=register';
            link.removeAttribute('aria-disabled');

            if (attempts) {
                const remaining =
                    Number(attempts.dataset.nextAttempts);

                attempts.textContent =
                    'You have ' + remaining +
                    (remaining === 1 ? ' attempt' : ' attempts') +
                    ' remaining.';

                attempts.dataset.remaining = String(remaining);
            }
        }

        lock.textContent = seconds > 0
            ? 'Try again in ' + seconds + ' seconds.'
            : '';
    });
}

const resend = document.querySelector('#resend_countdown');
if (resend) {
    const link = document.querySelector('#resend-link');
    const form = resend.closest('form');
    link.hidden = false;
    link.addEventListener('click', event => {
        event.preventDefault();
        if (link.hasAttribute('href')) form.requestSubmit();
    });
    countdown(resend, seconds => {
        if (seconds) {
            link.removeAttribute('href');
            link.setAttribute('aria-disabled', 'true');
        } else {
            link.href = '#otp';
            link.removeAttribute('aria-disabled');
        }
        resend.textContent = seconds ? 'Resend available in ' + seconds + ' seconds.' : '';
    });
}

const rules = document.querySelector('.password-rules');
if (rules) {
    const form = rules.closest('form');
    const password = form.elements.password;
    const repeat = form.elements.re_password || form.elements.confirm;
    const types = {lower: /[a-z]/, upper: /[A-Z]/, digit: /[0-9]/, symbol: /[^A-Za-z0-9]/};
    const result = rules.querySelector('output');
    const mismatch = form.querySelector('[data-password-mismatch]');

    function updateRules() {
        const value = password.value;
        // Match the byte limits enforced by PHP strlen().
        const length = new TextEncoder().encode(value).length;
        const validLength = length >= Number(rules.dataset.min) && length <= Number(rules.dataset.max);
        rules.querySelector('[data-rule="length"]').checked = validLength;
        let matched = 0;
        for (const [type, pattern] of Object.entries(types)) {
            const present = pattern.test(value);
            rules.querySelector('[data-rule="' + type + '"]').checked = present;
            if (present) matched++;
        }
        const valid = validLength && matched >= 3;
        const strength = valid ? (length >= 12 && matched === 4 ? 'Strong' : 'Medium') : 'Weak';
        const summary = value ? matched + ' of 4 character types used · Strength: ' + strength : '';
        if (result.textContent !== summary) result.textContent = summary;
        password.setCustomValidity(valid ? '' : 'Meet the length requirement and include at least three character types.');
        const message = repeat.value === value ? '' : 'Passwords do not match.';
        repeat.setCustomValidity(message);
        if (repeat.value || mismatch.textContent === 'Passwords do not match.') mismatch.textContent = repeat.value ? message : '';
    }
    password.addEventListener('input', updateRules);
    repeat.addEventListener('input', updateRules);
    window.addEventListener('pageshow', updateRules);
    form.addEventListener('submit', event => {
        updateRules();
        if (!password.reportValidity() || !repeat.reportValidity()) event.preventDefault();
    });
    updateRules();
}
document.querySelectorAll('[data-repeat]').forEach(repeat => {
    const first = document.getElementById(repeat.dataset.repeat);
    function compare() {
        repeat.setCustomValidity(first.value.toLowerCase() === repeat.value.toLowerCase() ? '' : 'Answers do not match.');
    }
    first.addEventListener('input', compare);
    repeat.addEventListener('input', compare);
});

// ==========================================
// ABSOLUTE SESSION TIMEOUT
// ==========================================

const member = document.querySelector('[data-timeout]');

if (member) {
    const warning = document.querySelector('#idle-warning');

    const timeoutSeconds = Number(member.dataset.timeout);
    const warningSeconds = Number(member.dataset.warning);

    const startedAt = Date.now();
    const expiresAt = startedAt + (timeoutSeconds * 1000);
    const warningAt = startedAt + (warningSeconds * 1000);

    let sessionExpired = false;

    function checkSession() {
        if (sessionExpired) return;

        const now = Date.now();

        const remaining = Math.max(
            0,
            Math.ceil((expiresAt - now) / 1000)
        );

        // Session has expired.
        if (now >= expiresAt) {
            sessionExpired = true;

            if (warning) {
                warning.textContent =
                    'Your session has expired. Please log in again.';
            }

            // PHP will invalidate the expired session.
            window.location.replace('?page=member');
            return;
        }

        // Display the remaining session time.
        if (now >= warningAt && warning) {
            warning.textContent =
                'Your session will expire in ' +
                remaining +
                ' second' +
                (remaining === 1 ? '' : 's') +
                '. Please save your work.';
        }

        setTimeout(checkSession, 1000);
    }

    // Recheck when returning to the browser tab.
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() >= expiresAt) {
            checkSession();
        }
    });

    // Prevent cached pages from bypassing expiration.
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    checkSession();
}
