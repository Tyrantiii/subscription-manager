/*
 * Small interface behaviour only.
 * Nothing here is trusted for security: the server checks every rule again.
 */

(function () {
    'use strict';

    // Light and dark mode. The choice is kept in this browser only.
    var themeButtons = document.querySelectorAll('[data-theme-toggle]');
    var root = document.documentElement;
    if (themeButtons.length) {
        var syncThemeButton = function () {
            var dark = root.getAttribute('data-theme') === 'dark';
            themeButtons.forEach(function (button) {
                button.textContent = dark ? 'Light mode' : 'Dark mode';
                button.setAttribute('aria-pressed', dark ? 'true' : 'false');
            });
        };
        themeButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                root.setAttribute('data-theme', next);
                try {
                    localStorage.setItem('sms-theme', next);
                } catch (e) {
                    /* Storage can be blocked. The theme still changes for this page. */
                }
                syncThemeButton();
            });
        });
        syncThemeButton();
    }

    // Mobile sidebar.
    var toggle = document.getElementById('navToggle');
    var sidebar = document.getElementById('sidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('is-open');
        });
    }

    // Show the custom-interval field only for a custom cycle.
    var cycle = document.getElementById('billing_cycle');
    var customField = document.getElementById('customDaysField');
    if (cycle && customField) {
        var syncCustom = function () {
            customField.style.display = cycle.value === 'custom' ? '' : 'none';
        };
        cycle.addEventListener('change', syncCustom);
        syncCustom();
    }

    // Confirm before a destructive action. The text comes from data-confirm.
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (event) {
            if (!window.confirm(el.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    // Stop a second submit while the first one is still running.
    // The button is not disabled: Chromium cancels a submit whose own button
    // was disabled inside the submit event, and the form would never send.
    document.querySelectorAll('form[data-once]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = '1';

            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.textContent = 'Saving…';
            }
        });
    });
})();
