/**
 * ParkSmart - Client-Side Form Validation & Interactive Helpers (Member 4)
 */
(function () {
    'use strict';

    const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
    const PHONE_REGEX = /^[0-9+\-\s()]{7,20}$/;

    function getFeedbackElement(input) {
        const group = input.closest('.input-group');
        const container = group ? group.parentElement : input.parentElement;
        if (!container) return null;

        let feedback = container.querySelector('.invalid-feedback[data-pms-feedback="1"]');
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback d-block';
            feedback.setAttribute('data-pms-feedback', '1');
            if (group) {
                group.insertAdjacentElement('afterend', feedback);
            } else {
                input.insertAdjacentElement('afterend', feedback);
            }
        }
        return feedback;
    }

    function clearFieldError(input) {
        input.classList.remove('is-invalid');
        const group = input.closest('.input-group');
        const container = group ? group.parentElement : input.parentElement;
        if (container) {
            const feedback = container.querySelector('.invalid-feedback[data-pms-feedback="1"]');
            if (feedback) {
                feedback.remove();
            }
        }
    }

    function setFieldError(input, message) {
        input.classList.remove('is-valid');
        input.classList.add('is-invalid');
        const feedback = getFeedbackElement(input);
        if (feedback) {
            feedback.textContent = message;
        }
    }

    function markFieldValid(input) {
        clearFieldError(input);
        if (input.value.trim() !== '') {
            input.classList.add('is-valid');
        } else {
            input.classList.remove('is-valid');
        }
    }

    function validateField(input, formType) {
        const name = input.getAttribute('name') || '';
        const value = input.value.trim();
        const rawValue = input.value;

        if (name === 'name') {
            if (value === '') {
                setFieldError(input, 'Full name is required.');
                return false;
            }
            if (value.length < 2 || value.length > 100) {
                setFieldError(input, 'Full name must be between 2 and 100 characters.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'email') {
            if (value === '') {
                setFieldError(input, 'Email address is required.');
                return false;
            }
            if (!EMAIL_REGEX.test(value) || value.length > 150) {
                setFieldError(input, 'Please enter a valid email address.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'phone') {
            const isOptional = formType === 'contact' && !input.hasAttribute('required');
            if (value === '') {
                if (isOptional) {
                    clearFieldError(input);
                    input.classList.remove('is-valid');
                    return true;
                }
                setFieldError(input, 'Phone number is required.');
                return false;
            }
            if (!PHONE_REGEX.test(value)) {
                setFieldError(input, 'Enter a valid phone number (7 to 20 characters).');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'subject') {
            if (value === '') {
                setFieldError(input, 'Subject is required.');
                return false;
            }
            if (value.length < 3 || value.length > 120) {
                setFieldError(input, 'Subject must be between 3 and 120 characters.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'message') {
            if (value === '') {
                setFieldError(input, 'Message is required.');
                return false;
            }
            if (value.length < 10 || value.length > 1000) {
                setFieldError(input, 'Message must be between 10 and 1000 characters.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'password') {
            if (rawValue === '') {
                setFieldError(input, 'Password is required.');
                return false;
            }
            if (formType === 'register' && rawValue.length < 8) {
                setFieldError(input, 'Password must be at least 8 characters long.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'current_password') {
            if (rawValue === '') {
                setFieldError(input, 'Current password is required.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'new_password') {
            if (rawValue === '') {
                setFieldError(input, 'New password is required.');
                return false;
            }
            if (rawValue.length < 8) {
                setFieldError(input, 'New password must be at least 8 characters long.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (name === 'confirm_password') {
            const form = input.form;
            const primary = form
                ? (form.querySelector('[name="new_password"]') || form.querySelector('[name="password"]'))
                : null;
            if (rawValue === '') {
                setFieldError(input, 'Please confirm your password.');
                return false;
            }
            if (primary && rawValue !== primary.value) {
                setFieldError(input, 'Passwords do not match.');
                return false;
            }
            markFieldValid(input);
            return true;
        }

        if (input.hasAttribute('required') && value === '') {
            setFieldError(input, 'This field is required.');
            return false;
        }

        clearFieldError(input);
        return true;
    }

    function attachValidation(form) {
        const formType = form.getAttribute('data-validate') || 'generic';
        const inputs = Array.from(form.querySelectorAll('input:not([type="hidden"]), textarea, select'));

        inputs.forEach(function (input) {
            input.addEventListener('blur', function () {
                validateField(input, formType);
            });

            input.addEventListener('input', function () {
                if (input.classList.contains('is-invalid')) {
                    validateField(input, formType);
                }
                if (input.name === 'password' || input.name === 'new_password') {
                    const confirmInput = form.querySelector('[name="confirm_password"]');
                    if (confirmInput && confirmInput.value !== '') {
                        validateField(confirmInput, formType);
                    }
                }
            });
        });

        form.addEventListener('submit', function (event) {
            let allValid = true;
            let firstInvalid = null;

            inputs.forEach(function (input) {
                const ok = validateField(input, formType);
                if (!ok) {
                    allValid = false;
                    if (!firstInvalid) {
                        firstInvalid = input;
                    }
                }
            });

            if (!allValid) {
                event.preventDefault();
                event.stopPropagation();
                if (firstInvalid) {
                    firstInvalid.focus();
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[data-validate]').forEach(attachValidation);

        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                const msg = form.getAttribute('data-confirm');
                if (msg && !window.confirm(msg)) {
                    event.preventDefault();
                }
            });
        });
    });
})();
