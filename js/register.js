
// ==========================================
// GYM RESERVATION SYSTEM
// REGISTRATION CONTROLLER
// ==========================================

'use strict';


// ==========================================
// SECURITY QUESTION SELECTION
// ==========================================

function initializeSecurityQuestions() {
    const selects = Array.from(
        document.querySelectorAll(
            'select[name="question_1"], ' +
            'select[name="question_2"], ' +
            'select[name="question_3"]'
        )
    );

    if (selects.length === 0) return;

    const originalOptions = selects.map(select =>
        Array.from(select.options).map(option =>
            option.cloneNode(true)
        )
    );

    function updateSecurityQuestions() {
        const selectedValues = selects.map(select => select.value);
        const used = new Set();

        // Remove duplicate selections.
        selectedValues.forEach((value, index) => {
            if (value === '') return;

            if (used.has(value)) {
                selectedValues[index] = '';
            } else {
                used.add(value);
            }
        });

        selects.forEach((select, index) => {
            const currentValue = selectedValues[index];

            const usedByOthers = selectedValues.filter(
                (value, i) => i !== index && value !== ''
            );

            select.innerHTML = '';

            originalOptions[index].forEach(option => {
                if (
                    option.value === '' ||
                    !usedByOthers.includes(option.value)
                ) {
                    select.appendChild(option.cloneNode(true));
                }
            });

            select.value = currentValue;
        });
    }

    selects.forEach(select => {
        select.addEventListener('change', updateSecurityQuestions);
    });

    updateSecurityQuestions();
}


// ==========================================
// AGE CALCULATION
// ==========================================

function calculateAge() {
    const input = document.querySelector('#birthdate');
    const ageInput = document.querySelector('#age');

    if (!input || !ageInput) return;

    if (!input.value) {
        ageInput.value = '';
        return;
    }

    const birth = new Date(input.value + 'T00:00:00');
    const today = new Date();

    if (Number.isNaN(birth.getTime()) || birth > today) {
        ageInput.value = '';
        return;
    }

    let age = today.getFullYear() - birth.getFullYear();
    const month = today.getMonth() - birth.getMonth();

    if (
        month < 0 ||
        (month === 0 && today.getDate() < birth.getDate())
    ) {
        age--;
    }

    ageInput.value = age >= 0 ? String(age) : '';
}


// ==========================================
// NAME INPUT RESTRICTIONS
// ==========================================

function initializeNameValidation() {
    const nameFields = document.querySelectorAll(
        '#first_name, #middle_name, #family_name'
    );

    nameFields.forEach(field => {
        field.maxLength = 50;

        field.addEventListener('input', function () {
            this.value = this.value
                .replace(/[^A-Za-z ]/g, '')
                .replace(/ {2,}/g, ' ')
                .replace(/^ +/, '');
        });

        field.addEventListener('blur', function () {
            this.value = this.value.trim();
        });
    });
}


// ==========================================
// NAME EXTENSION
// ==========================================

function initializeNameExtension() {
    const extension = document.querySelector('#name_extension');
    const otherExtension = document.querySelector('#other_extension');

    if (!extension || !otherExtension) return;

    function updateExtension() {
        const isOther = extension.value === 'Other';

        otherExtension.hidden = !isOther;
        otherExtension.required = isOther;
        otherExtension.disabled = !isOther;
    }

    extension.addEventListener('change', updateExtension);

    updateExtension();
}


// ==========================================
// USERNAME AVAILABILITY
// ==========================================

function initializeUsernameValidation() {
    const username = document.querySelector('#username');
    const status = document.querySelector('#username_status');

    if (!username || !status) return;

    let usernameTimer;
    let requestVersion = 0;

    username.addEventListener('input', function () {
        clearTimeout(usernameTimer);

        const version = ++requestVersion;

        username.setCustomValidity('');
        status.textContent = '';

        const value = this.value.trim();

        if (!/^[A-Za-z][A-Za-z0-9]{5,19}$/.test(value)) {
            return;
        }

        status.textContent = 'Checking username...';

        usernameTimer = setTimeout(async function () {
            try {
                const response = await fetch(
                    '?page=check_username&username=' +
                    encodeURIComponent(value),
                    { cache: 'no-store' }
                );

                if (!response.ok) {
                    throw new Error('Username check failed.');
                }

                const result = await response.json();

                // Ignore outdated requests.
                if (version !== requestVersion) return;

                if (result.available) {
                    status.textContent = 'Username is available.';
                    username.setCustomValidity('');
                } else {
                    status.textContent = 'This username is already taken.';

                    username.setCustomValidity(
                        'This username is already taken.'
                    );
                }

            } catch (error) {
                if (version !== requestVersion) return;

                status.textContent = 'Could not check username.';
            }
        }, 300);
    });
}


// ==========================================
// REGISTRATION WIZARD
// ==========================================

function initializeRegistrationWizard() {
    const form = document.querySelector('.registration form');

    if (!form) return;

    const sections = Array.from(
        form.querySelectorAll('section.form-group')
    );

    const previousButton = document.getElementById('previous-step');
    const nextButton = document.getElementById('next-step');
    const submitButton = document.getElementById('register-submit');

    const progress = document.getElementById('registration-progress');
    const progressFill = document.getElementById('progress-fill');
    const progressTrack = document.querySelector('.progress-track');

    const stepCounter = document.getElementById('step-counter');
    const stepPercentage = document.getElementById('step-percentage');

    const indicators = document.querySelectorAll('.step-indicator');

    if (
        sections.length === 0 ||
        !previousButton ||
        !nextButton ||
        !submitButton ||
        !progress ||
        !progressFill ||
        !progressTrack ||
        !stepCounter ||
        !stepPercentage
    ) {
        console.error('Registration wizard elements are missing.');
        return;
    }

    let currentStep = 0;


    // ======================================
    // CONFIGURE VALIDATION RULES
    // ======================================

    function configureField(name, rules) {
        const field = form.elements.namedItem(name);

        if (!field) return;

        Object.entries(rules).forEach(([key, value]) => {
            field[key] = value;
        });
    }


    // STEP 1: PERSONAL DETAILS

    configureField('id_number', {
        required: true,
        pattern: '[0-9]{4}-[0-9]{4}',
        maxLength: 9
    });

    ['first_name', 'middle_name', 'family_name'].forEach(name => {
        configureField(name, {
            required: name !== 'middle_name',
            minLength: 2,
            maxLength: 50,
            pattern: '[A-Za-z]+( [A-Za-z]+)*'
        });
    });

    configureField('other_extension', {
        maxLength: 10,
        pattern: '[A-Za-z.]{1,10}'
    });

    configureField('birthdate', {
        required: true
    });


    // STEP 2: ADDRESS

    configureField('purok_street', {
        required: true,
        minLength: 3,
        maxLength: 50,
        pattern: '[A-Za-z0-9 ]{3,50}'
    });

    [
        'barangay',
        'municipality_city',
        'province',
        'country'
    ].forEach(name => {
        configureField(name, {
            required: true,
            minLength: 2,
            maxLength: 50,
            pattern: '[A-Za-z]+( [A-Za-z]+)*'
        });
    });

    configureField('zip_code', {
        required: true,
        pattern: '[0-9]{4}',
        maxLength: 4
    });


    // STEP 3: ACCOUNT DETAILS

    configureField('email', {
        required: true,
        maxLength: 100
    });

    configureField('username', {
        required: true,
        minLength: 6,
        maxLength: 20,
        pattern: '[A-Za-z][A-Za-z0-9]{5,19}'
    });

    configureField('password', {
        required: true,
        minLength: 8,
        maxLength: 64
    });

    configureField('re_password', {
        required: true
    });


    // STEP 4: ACCOUNT RECOVERY

    for (let i = 1; i <= 3; i++) {
        configureField('question_' + i, {
            required: true
        });

        configureField('answer_' + i, {
            required: true,
            minLength: 2,
            maxLength: 50,
            pattern: '[A-Za-z]+( [A-Za-z]+)*'
        });
    }


    // STEP 5: EMERGENCY CONTACT

    configureField('emergency_contact', {
        required: true,
        pattern: '09[0-9]{9}',
        maxLength: 11
    });


    // STEP 6: VERIFICATION

    configureField('captcha', {
        required: true,
        pattern: '[0-9]{6}',
        maxLength: 6
    });

    configureField('privacy_consent', {
        required: true
    });


    // ======================================
    // DISPLAY CURRENT STEP
    // ======================================

    function showStep(index, scroll = true) {
        if (index < 0 || index >= sections.length) return;

        currentStep = index;

        sections.forEach((section, i) => {
            section.hidden = i !== currentStep;
        });

        const percentage = Math.round(
            ((currentStep + 1) / sections.length) * 100
        );

        stepCounter.textContent =
            `Step ${currentStep + 1} of ${sections.length}`;

        stepPercentage.textContent = percentage + '%';

        progressFill.style.width = percentage + '%';

        progressTrack.setAttribute(
            'aria-valuenow',
            String(percentage)
        );

        indicators.forEach((indicator, i) => {
            indicator.classList.toggle(
                'active',
                i === currentStep
            );

            indicator.classList.toggle(
                'completed',
                i < currentStep
            );

            indicator.textContent =
                i < currentStep ? '\u2713' : String(i + 1);

            if (i === currentStep) {
                indicator.setAttribute('aria-current', 'step');
            } else {
                indicator.removeAttribute('aria-current');
            }
        });

        previousButton.hidden = currentStep === 0;

        nextButton.hidden =
            currentStep === sections.length - 1;

        submitButton.hidden =
            currentStep !== sections.length - 1;

        if (scroll) {
            document.querySelector('.registration')
                .scrollIntoView({
                    behavior: window.matchMedia(
                        '(prefers-reduced-motion: reduce)'
                    ).matches ? 'auto' : 'smooth',
                    block: 'start'
                });
        }
    }


    // ======================================
    // VALIDATE NAME FORMAT
    // ======================================

    function validateName(field) {
        const value = field.value.trim();

        field.setCustomValidity('');

        if (!value) return;

        if (value.length < 2 || value.length > 50) {
            field.setCustomValidity(
                'Name must contain 2 to 50 characters.'
            );
            return;
        }

        if (!/^[A-Za-z]+( [A-Za-z]+)*$/.test(value)) {
            field.setCustomValidity(
                'Only letters and single spaces are allowed.'
            );
            return;
        }

        if (value === value.toUpperCase()) {
            field.setCustomValidity(
                'Do not use all capital letters.'
            );
            return;
        }

        if (/(.)\1\1/i.test(value.replace(/ /g, ''))) {
            field.setCustomValidity(
                'Three consecutive identical letters are not allowed.'
            );
            return;
        }

        const validCapitalization = value.split(' ').every(word =>
            word === word.charAt(0).toUpperCase() +
                word.slice(1).toLowerCase()
        );

        if (!validCapitalization) {
            field.setCustomValidity(
                'Capitalize the first letter of each word.'
            );
        }
    }


    // ======================================
    // VALIDATE INDIVIDUAL STEP
    // ======================================

    function validateStep(index) {
        const section = sections[index];

        const fields = section.querySelectorAll(
            'input, select, textarea'
        );


        // PERSONAL DETAILS

        if (index === 0) {
            ['first_name', 'middle_name', 'family_name']
                .forEach(name => {
                    const field = form.elements.namedItem(name);

                    if (field) {
                        field.value = field.value.trim();
                        validateName(field);
                    }
                });

            const birthdate = form.elements.namedItem('birthdate');
            const age = form.elements.namedItem('age');

            if (birthdate && age) {
                birthdate.setCustomValidity('');

                calculateAge();

                if (birthdate.value) {
                    if (!age.value) {
                        birthdate.setCustomValidity(
                            'Please enter a valid birthdate.'
                        );
                    } else if (Number(age.value) < 18) {
                        birthdate.setCustomValidity(
                            'You must be at least 18 years old to register.'
                        );
                    }
                }
            }
        }


        // ADDRESS

        if (index === 1) {
            [
                'barangay',
                'municipality_city',
                'province',
                'country'
            ].forEach(name => {
                const field = form.elements.namedItem(name);

                if (!field) return;

                field.setCustomValidity('');
                field.value = field.value.trim();

                if (!field.value) return;

                const valid = field.value.split(' ').every(word =>
                    word === word.charAt(0).toUpperCase() +
                        word.slice(1).toLowerCase()
                );

                if (!valid) {
                    field.setCustomValidity(
                        'Capitalize the first letter of each word.'
                    );
                }
            });

            const purok = form.elements.namedItem('purok_street');

            if (purok) {
                purok.setCustomValidity('');
                purok.value = purok.value.trim();

                if (/ {2,}/.test(purok.value)) {
                    purok.setCustomValidity(
                        'Double spaces are not allowed.'
                    );
                }
            }
        }


        // ACCOUNT DETAILS

        if (index === 2) {
            const password = form.elements.namedItem('password');
            const confirmPassword = form.elements.namedItem('re_password');

            if (password && confirmPassword) {
                confirmPassword.setCustomValidity(
                    password.value !== confirmPassword.value
                        ? 'Passwords do not match.'
                        : ''
                );
            }
        }


        // ACCOUNT RECOVERY

        if (index === 3) {
            const questionFields = Array.from(
                section.querySelectorAll('select')
            );

            const selectedQuestions = questionFields.map(
                field => field.value
            );

            const used = new Set();

            questionFields.forEach((field, i) => {
                field.setCustomValidity('');

                const value = selectedQuestions[i];

                if (!value) return;

                if (used.has(value)) {
                    field.setCustomValidity(
                        'Choose three different security questions.'
                    );
                }

                used.add(value);
            });
        }


        // CHECK ALL FIELDS IN THE CURRENT STEP

        for (const field of fields) {
            if (
                field.disabled ||
                field.readOnly ||
                field.hidden ||
                field.type === 'hidden'
            ) {
                continue;
            }

            if (!field.checkValidity()) {
                showStep(index, false);

                field.reportValidity();
                field.focus();

                return false;
            }
        }

        return true;
    }


    // ======================================
    // NEXT BUTTON
    // ======================================

    nextButton.addEventListener('click', function () {
        if (!validateStep(currentStep)) return;

        if (currentStep < sections.length - 1) {
            showStep(currentStep + 1);
        }
    });


    // ======================================
    // BACK BUTTON
    // ======================================

    previousButton.addEventListener('click', function () {
        if (currentStep > 0) {
            showStep(currentStep - 1);
        }
    });


    // ======================================
    // CLEAR VALIDATION WHILE EDITING
    // ======================================

    function clearValidation(event) {
        const field = event.target;

        if (typeof field.setCustomValidity !== 'function') {
            return;
        }

        field.setCustomValidity('');

        if (field.name === 'password') {
            const confirmPassword =
                form.elements.namedItem('re_password');

            if (confirmPassword) {
                confirmPassword.setCustomValidity('');
            }
        }
    }

    form.addEventListener('input', clearValidation);
    form.addEventListener('change', clearValidation);


    // ======================================
    // HANDLE ENTER KEY
    // ======================================

    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') return;

        if (currentStep === sections.length - 1) return;

        if (
            event.target.tagName === 'TEXTAREA' ||
            event.target.tagName === 'BUTTON' ||
            event.target.tagName === 'SELECT'
        ) {
            return;
        }

        event.preventDefault();

        nextButton.click();
    });


    // ======================================
    // FINAL REGISTRATION SUBMISSION
    // ======================================

    form.addEventListener('submit', function (event) {
        if (currentStep !== sections.length - 1) {
            event.preventDefault();

            if (validateStep(currentStep)) {
                showStep(currentStep + 1);
            }

            return;
        }

        // Validate every section before submission.
        for (let i = 0; i < sections.length; i++) {
            if (!validateStep(i)) {
                event.preventDefault();
                return;
            }
        }

        // Prevent repeated submission.
        submitButton.disabled = true;
        submitButton.textContent = 'Registering...';
    });


    // ======================================
    // BACKEND VALIDATION ERRORS
    // ======================================

    const errorStep = sections.findIndex(section =>
        Array.from(section.querySelectorAll('.error'))
            .some(error => error.textContent.trim() !== '')
    );

    progress.hidden = false;

    showStep(errorStep >= 0 ? errorStep : 0, false);

    console.log('Registration wizard initialized.');
}


// ==========================================
// INITIALIZE ALL REGISTRATION FEATURES
// ==========================================

function initializeRegistration() {
    initializeSecurityQuestions();
    initializeNameValidation();
    initializeNameExtension();
    initializeUsernameValidation();

    const birthdate = document.querySelector('#birthdate');

    if (birthdate) {
        birthdate.addEventListener('change', calculateAge);
        calculateAge();
    }

    initializeRegistrationWizard();

    console.log('Registration controller loaded successfully.');
}


// ==========================================
// DOCUMENT READY
// ==========================================

if (document.readyState === 'loading') {
    document.addEventListener(
        'DOMContentLoaded',
        initializeRegistration
    );
} else {
    initializeRegistration();
}
