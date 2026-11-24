const showPassword = document.querySelector('#show-password');
if (showPassword) {
    showPassword.addEventListener('change', () => {
        document.querySelector('#password').type = showPassword.checked ? 'text' : 'password';
    });
}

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
if (lock) countdown(lock, seconds => {
    const link = document.querySelector('#register-link');
    document.querySelector('#login-button').disabled = seconds > 0;
    if (seconds) link.removeAttribute('href');
    else {
        link.href = '?page=register';
        link.removeAttribute('aria-disabled');
    }
    lock.textContent = seconds ? 'Try again in ' + seconds + ' seconds.' : '';
});

const resend = document.querySelector('#resend_countdown');
if (resend) countdown(resend, seconds => {
    document.querySelector('#resend_button').disabled = seconds > 0;
    resend.textContent = seconds ? 'Resend available in ' + seconds + ' seconds.' : '';
});

const newPassword = document.querySelector('#new-password');
if (newPassword) {
    const confirm = document.querySelector('#confirm');
    function checkPassword() {
        const value = newPassword.value;
        const types = [/[A-Z]/, /[a-z]/, /[0-9]/, /[^A-Za-z0-9]/].filter(rule => rule.test(value)).length;
        let strength = 'Weak';
        if (value.length >= newPassword.minLength && types >= 3) strength = 'Medium';
        if (value.length >= 12 && types === 4) strength = 'Strong';
        document.querySelector('#strength').textContent = strength;
        newPassword.setCustomValidity(strength === 'Weak' ? 'Choose a stronger password.' : '');
        confirm.setCustomValidity(confirm.value === value ? '' : 'Mismatch Password');
    }
    newPassword.addEventListener('input', checkPassword);
    confirm.addEventListener('input', checkPassword);
}
document.querySelectorAll('[data-repeat]').forEach(repeat => {
    const first = document.getElementById(repeat.dataset.repeat);
    function compare() {
        repeat.setCustomValidity(first.value.toLowerCase() === repeat.value.toLowerCase() ? '' : 'Answers do not match.');
    }
    first.addEventListener('input', compare);
    repeat.addEventListener('input', compare);
});

const member = document.querySelector('[data-timeout]');
if (member) {
    setTimeout(() => {
        document.querySelector('#idle-warning').textContent = 'Your session is about to expire. Refresh to stay logged in.';
    }, Number(member.dataset.warning) * 1000);
    setTimeout(() => location.replace('?page=member'), Number(member.dataset.timeout) * 1000);
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
}
