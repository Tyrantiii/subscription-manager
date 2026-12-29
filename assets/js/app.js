/*
 * Small interface behaviour only.
 * Nothing here is trusted for security: the server checks every rule again.
 */

(function () {
    'use strict';

    // Theme: system, light, dark. The button moves to the next one and
    // shows the current one. The choice is kept in this browser only.
    var themeButtons = document.querySelectorAll('[data-theme-toggle]');
    var root = document.documentElement;
    if (themeButtons.length) {
        var order = ['system', 'light', 'dark'];
        var labels = { system: 'System theme', light: 'Light mode', dark: 'Dark mode' };
        var nextLabels = { system: 'light mode', light: 'dark mode', dark: 'the system setting' };
        var media = window.matchMedia('(prefers-color-scheme: dark)');
        var choice = root.getAttribute('data-theme-choice') || 'system';

        var paint = function () {
            var theme = choice === 'system' ? (media.matches ? 'dark' : 'light') : choice;
            root.setAttribute('data-theme-choice', choice);
            root.setAttribute('data-theme', theme);
            themeButtons.forEach(function (button) {
                button.textContent = labels[choice];
                button.setAttribute('title', 'Theme: ' + labels[choice].toLowerCase() + '. Click for ' + nextLabels[choice] + '.');
            });
        };

        themeButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                choice = order[(order.indexOf(choice) + 1) % order.length];
                try {
                    localStorage.setItem('sms-theme', choice);
                } catch (e) {
                    /* Storage can be blocked. The theme still changes for this page. */
                }
                paint();
            });
        });

        // While the choice is system, a change in the operating system shows at once.
        var onSystemChange = function () {
            if (choice === 'system') {
                paint();
            }
        };
        if (media.addEventListener) {
            media.addEventListener('change', onSystemChange);
        } else if (media.addListener) {
            media.addListener(onSystemChange);
        }

        paint();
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
