(function () {
    'use strict';

    var modal = document.getElementById('auth-modal');
    if (!modal) return;

    var form = modal.querySelector('[data-auth-form]');
    var message = modal.querySelector('[data-auth-message]');
    var loginView = modal.querySelector('[data-auth-view="login"]');
    var resetView = modal.querySelector('[data-auth-view="reset"]');
    var resetForm = modal.querySelector('[data-auth-reset-form]');
    var resetMessage = modal.querySelector('[data-auth-reset-message]');
    var loginFields = modal.querySelector('[data-auth-fields="login"]');
    var modeInput = form.querySelector('[name="mode"]');
    var returnInput = form.querySelector('[name="return_to"]');
    var modalTitle = modal.querySelector('[data-auth-title]');

    function setMode() {
        loginView.hidden = false;
        resetView.hidden = true;
        modeInput.value = 'login';
        loginFields.hidden = false;
        loginFields.querySelectorAll('input').forEach(function (input) {
            input.required = input.type !== 'checkbox';
        });
        modalTitle.textContent = 'Welcome back';
        modal.querySelector('[data-auth-subtitle]').textContent = 'Log in to continue to your learning destination.';
        form.querySelector('.auth-submit').textContent = 'Log in';
        message.hidden = true;
        message.textContent = '';
    }

    function showResetView() {
        loginView.hidden = true;
        resetView.hidden = false;
        modalTitle.textContent = 'Reset password';
        resetMessage.hidden = true;
        resetMessage.textContent = '';
        resetForm.reset();
        resetForm.querySelector('input[type="email"]').focus();
    }

    function openModal(returnTo) {
        returnInput.value = returnTo || 'index.php';
        setMode();
        modal.hidden = false;
        document.body.classList.add('modal-open');
        var firstInput = loginFields.querySelector('input');
        if (firstInput) firstInput.focus();
    }

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove('modal-open');
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-auth-open]');
        if (trigger) {
            event.preventDefault();
            openModal(trigger.getAttribute('data-return-to'));
        }
        if (event.target.closest('[data-auth-close]') || event.target === modal.querySelector('.auth-modal-backdrop')) {
            closeModal();
        }
        if (event.target.closest('[data-auth-forgot]')) {
            event.preventDefault();
            showResetView();
        }
        if (event.target.closest('[data-auth-back-to-login]')) {
            event.preventDefault();
            setMode();
            loginFields.querySelector('input').focus();
        }
        var passwordToggle = event.target.closest('[data-password-toggle]');
        if (passwordToggle) {
            var target = document.getElementById(passwordToggle.getAttribute('data-password-toggle'));
            target.type = target.type === 'password' ? 'text' : 'password';
            passwordToggle.textContent = target.type === 'password' ? 'Show' : 'Hide';
        }
        var socialButton = event.target.closest('[data-social-login="google"]');
        if (socialButton) {
            event.preventDefault();
            socialButton.disabled = true;
            fetch('google_auth.php?return_to=' + encodeURIComponent(returnInput.value), {
                credentials: 'same-origin',
            }).then(function (response) {
                return response.json().then(function (body) {
                    if (!response.ok) throw new Error(body.message || 'Google login could not be started.');
                    return body;
                });
            }).then(function (body) {
                if (body && body.redirect) window.location.href = body.redirect;
                socialButton.disabled = false;
            }).catch(function (error) {
                message.hidden = false;
                message.className = 'auth-modal-message error-message';
                message.textContent = error.message;
                socialButton.disabled = false;
            });
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) closeModal();
    });

    resetForm.addEventListener('submit', function (event) {
        event.preventDefault();
        var submit = resetForm.querySelector('[type="submit"]');
        submit.disabled = true;
        resetMessage.hidden = true;
        fetch('forgot_password_action.php', {
            method: 'POST',
            body: new FormData(resetForm),
            credentials: 'same-origin',
        }).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok) throw new Error(body.message || 'Unable to request a password reset.');
                return body;
            });
        }).then(function (body) {
            resetMessage.className = 'auth-modal-message notice';
            resetMessage.textContent = body.message || 'If an account exists for that email, a reset link has been sent.';
            if (body.reset_url) {
                var link = document.createElement('a');
                link.href = body.reset_url;
                link.textContent = 'Open development password reset link';
                link.className = 'auth-verification-link';
                resetMessage.appendChild(document.createElement('br'));
                resetMessage.appendChild(link);
            }
            resetMessage.hidden = false;
        }).catch(function (error) {
            resetMessage.className = 'auth-modal-message error-message';
            resetMessage.textContent = error.message;
            resetMessage.hidden = false;
        }).finally(function () {
            submit.disabled = false;
        });
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        message.hidden = true;
        var data = new FormData(form);
        fetch('auth_action.php', { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) {
                return response.json().then(function (body) {
                    if (!response.ok) throw new Error(body.message || 'Unable to continue.');
                    return body;
                });
            })
            .then(function (body) {
                if (body.redirect) {
                    window.location.href = body.redirect;
                    return;
                }
                message.hidden = false;
                message.className = 'auth-modal-message notice';
                message.textContent = body.message || 'Please check your email to continue.';
                if (body.verification_url) {
                    var link = document.createElement('a');
                    link.href = body.verification_url;
                    link.textContent = 'Open development verification link';
                    link.className = 'auth-verification-link';
                    message.appendChild(document.createElement('br'));
                    message.appendChild(link);
                }
                submit.disabled = false;
            })
            .catch(function (error) {
                message.hidden = false;
                message.className = 'auth-modal-message error-message';
                message.textContent = error.message;
                submit.disabled = false;
            });
    });
}());
