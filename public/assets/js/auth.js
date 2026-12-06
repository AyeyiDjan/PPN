/* 
========================================================================
   BOOTSTRAP 5 ADMIN TEMPLATE - SPARK ADMIN
   AUTHENTICATION MODULE JAVASCRIPT
   Developed with premium UI/UX standards

   Template Name: Spark Admin
   Version: 1.0 
   Author: Spark Admin Team 
   Email: hello.sparkadmin@gmail.com
   URL: https://sparkadmin.web.id
========================================================================
*/

document.addEventListener('DOMContentLoaded', function () {
    const REMEMBER_EMAIL_KEY = 'ppn_remember_email';

    /**
     * Password Visibility Toggle Logic
     * Enables toggling password input between obscured dots and plain text.
     */
    const togglePassword = document.getElementById('toggle-password');
    const passwordInput = document.getElementById('password');

    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function () {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);

            const icon = this.querySelector('i');
            if (type === 'text') {
                if (icon) {
                    icon.classList.remove('bi-eye');
                    icon.classList.add('bi-eye-slash');
                }
                this.setAttribute('aria-label', 'Hide password');
            } else {
                if (icon) {
                    icon.classList.remove('bi-eye-slash');
                    icon.classList.add('bi-eye');
                }
                this.setAttribute('aria-label', 'Show password');
            }
        });
    }

    /**
     * API Login Form Submission & Remember-Me Email/Credential Persistence
     */
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        const emailInput = document.getElementById('email');
        const rememberInput = document.getElementById('rememberMe');
        const submitBtn = document.getElementById('btn-submit');
        const errorBox = document.getElementById('login-error');

        function readSavedEmail() {
            try {
                return localStorage.getItem(REMEMBER_EMAIL_KEY) || '';
            } catch (e) {
                return '';
            }
        }

        function saveEmail(email) {
            try {
                localStorage.setItem(REMEMBER_EMAIL_KEY, email);
            } catch (e) {
                // Ignore storage quota / privacy-mode errors
            }
        }

        function clearSavedEmail() {
            try {
                localStorage.removeItem(REMEMBER_EMAIL_KEY);
            } catch (e) {
                // Ignore privacy-mode errors
            }
        }

        const savedEmail = readSavedEmail();
        if (savedEmail && emailInput && rememberInput) {
            emailInput.value = savedEmail;
            rememberInput.checked = true;
            if (passwordInput) {
                passwordInput.focus();
            }
        }

        if (rememberInput) {
            rememberInput.addEventListener('change', function () {
                if (!rememberInput.checked) {
                    clearSavedEmail();
                }
            });
        }

        function showError(message) {
            if (!errorBox) return;
            errorBox.textContent = message;
            errorBox.classList.remove('d-none');
        }

        function clearError() {
            if (!errorBox) return;
            errorBox.textContent = '';
            errorBox.classList.add('d-none');
        }

        loginForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            clearError();

            if (!loginForm.checkValidity()) {
                event.stopPropagation();
                loginForm.classList.add('was-validated');
                return;
            }

            loginForm.classList.add('was-validated');

            const email = emailInput ? emailInput.value.trim() : '';
            const password = passwordInput ? passwordInput.value : '';
            const remember = rememberInput ? Boolean(rememberInput.checked) : false;

            const originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span>Signing In...</span>';
            }

            try {
                const response = await fetch(loginForm.getAttribute('action') || '/api/v1/auth/login', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        email: email,
                        password: password,
                        remember: remember,
                        device_name: 'Web Browser',
                    }),
                });

                const payload = await response.json().catch(function () {
                    return null;
                });

                if (!response.ok) {
                    let message = (payload && payload.message) ? payload.message : 'Unable to sign in. Please check your credentials.';
                    if (payload && payload.errors && typeof payload.errors === 'object') {
                        const firstField = Object.keys(payload.errors)[0];
                        if (firstField && Array.isArray(payload.errors[firstField]) && payload.errors[firstField][0]) {
                            message = payload.errors[firstField][0];
                        }
                    }
                    showError(message);
                    return;
                }

                if (remember) {
                    saveEmail(email);
                    try {
                        if ('PasswordCredential' in window && navigator.credentials && typeof navigator.credentials.store === 'function') {
                            await navigator.credentials.store(new window.PasswordCredential({
                                id: email,
                                password: password,
                                name: (payload && payload.data && payload.data.user && payload.data.user.name) || email,
                            }));
                        }
                    } catch (e) {
                        // Browser credential manager declined or unsupported; continue redirect
                    }
                } else {
                    clearSavedEmail();
                }

                window.location.href = loginForm.dataset.redirectUrl || '/';
            } catch (err) {
                showError('Network error while connecting to the server. Please try again.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnHtml;
                }
            }
        });
    }
});
