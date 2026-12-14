// Progressive enhancement for the contact form: without JavaScript the form
// still posts normally and the server redirects to /contact/thanks.
(function () {
    'use strict';
    var form = document.querySelector('[data-contact-form]');
    var status = document.querySelector('[data-form-status]');
    if (!form || !status || !window.fetch || !window.URLSearchParams) {
        return;
    }

    function setStatus(message, isError) {
        status.textContent = message;
        status.classList.toggle('is-error', !!isError);
    }

    function clearFieldErrors() {
        form.querySelectorAll('.field-error').forEach(function (el) { el.remove(); });
        form.querySelectorAll('[aria-invalid]').forEach(function (el) {
            el.removeAttribute('aria-invalid');
            el.removeAttribute('aria-describedby');
        });
    }

    function showFieldErrors(errors) {
        Object.keys(errors || {}).forEach(function (name) {
            var input = form.elements[name];
            if (!input) { return; }
            var p = document.createElement('p');
            p.className = 'field-error';
            p.id = name + '-error';
            p.textContent = errors[name];
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', p.id);
            input.insertAdjacentElement('afterend', p);
        });
        var first = form.querySelector('[aria-invalid="true"]');
        if (first) { first.focus(); }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var button = form.querySelector('button[type="submit"]');
        clearFieldErrors();
        setStatus('Sending…', false);
        button.disabled = true;

        fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: new URLSearchParams(new FormData(form))
        })
            .then(function (res) {
                return res.json().catch(function () { return { ok: false, message: 'Unexpected response from the server.' }; });
            })
            .then(function (data) {
                setStatus(data.message || (data.ok ? 'Message sent.' : 'Your message could not be sent.'), !data.ok);
                if (data.ok) {
                    form.reset();
                } else {
                    showFieldErrors(data.errors);
                }
            })
            .catch(function () {
                setStatus('Network error: your message was not sent. Please check your connection and try again.', true);
            })
            .then(function () {
                button.disabled = false;
            });
    });
}());
