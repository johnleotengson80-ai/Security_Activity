function calculateAge() {
    const input = document.querySelector('[name="birthdate"]');
    const ageInput = document.querySelector('#age');
    if (!input.value) {
        ageInput.value = '';
        return;
    }
    const birth = new Date(input.value + 'T00:00:00');
    const today = new Date();
    let age = today.getFullYear() - birth.getFullYear();
    const month = today.getMonth() - birth.getMonth();
    if (month < 0 || (month === 0 && today.getDate() < birth.getDate())) {
        age--;
    }
    ageInput.value = age >= 0 ? String(age) : '';
}

function passwordStrength(password) {
    if (password.length < 8) return 'Weak';
    let types = 0;
    if (/[A-Z]/.test(password)) types++;
    if (/[a-z]/.test(password)) types++;
    if (/\d/.test(password)) types++;
    if (/[^A-Za-z0-9]/.test(password)) types++;
    if (password.length >= 12 && types === 4) return 'Strong';
    if (types >= 3) return 'Medium';
    return 'Weak';
}

const extensionSelect = document.querySelector('#name_extension');
const otherExtension = document.querySelector('#other_extension');
extensionSelect.addEventListener('change', function () {
    otherExtension.hidden = this.value !== 'Other';
});

document.querySelector('#birthdate').addEventListener('change', calculateAge);
calculateAge();

const password = document.querySelector('#password');
const rePassword = document.querySelector('#re_password');
password.addEventListener('input', function () {
    const strength = passwordStrength(this.value);
    document.querySelector('#password_strength').textContent = 'Strength: ' + strength;
});
rePassword.addEventListener('input', function () {
    const next = this.closest('.field').querySelector('.error');
    next.textContent = this.value !== password.value ? 'Passwords do not match.' : '';
});

const username = document.querySelector('#username');
let usernameTimer;
username.addEventListener('input', function () {
    clearTimeout(usernameTimer);
    const status = document.querySelector('#username_status');
    status.textContent = '';
    const value = this.value.trim();
    if (!/^[A-Za-z][A-Za-z0-9]{5,19}$/.test(value)) return;
    usernameTimer = setTimeout(function () {
        fetch('?page=check_username&username=' + encodeURIComponent(value))
            .then(function (response) { return response.json(); })
            .then(function (result) {
                status.textContent = result.available ? 'Username is available.' : 'This username is already taken.';
            })
            .catch(function () {
                status.textContent = 'Could not check username.';
            });
    }, 300);
});

document.querySelector('form').addEventListener('submit', function (event) {
    const strength = passwordStrength(password.value);
    if (strength === 'Weak') {
        event.preventDefault();
        password.closest('.field').querySelector('.error').textContent =
            'Password strength is Weak. Choose a stronger password.';
    }
});
