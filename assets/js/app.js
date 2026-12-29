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

    // ---------------------------------------------------------- service picker
    // A tile fills the name and the category. Typing a known name does the
    // same highlight, so both ways of entering a service look the same.
    var picker = document.querySelector('[data-brand-picker]');
    var nameField = document.getElementById('service_name');
    var preview = document.getElementById('brandPreview');

    if (picker && nameField) {
        var tiles = Array.prototype.slice.call(picker.querySelectorAll('[data-brand-name]'));
        var brandKey = function (value) {
            return value.toLowerCase().replace(/[^a-z0-9]/g, '');
        };
        var logoOf = function (tile) {
            var logo = tile.querySelector('.brand-logo');
            return logo ? logo.outerHTML : '';
        };
        // "Spotify Family" still counts as Spotify, the same rule the server
        // uses to show the logo in lists.
        var findTile = function (value) {
            var needle = brandKey(value);
            if (needle === '') {
                return null;
            }
            var i;
            for (i = 0; i < tiles.length; i++) {
                if (brandKey(tiles[i].getAttribute('data-brand-name')) === needle) {
                    return tiles[i];
                }
            }
            for (i = 0; i < tiles.length; i++) {
                var key = brandKey(tiles[i].getAttribute('data-brand-name'));
                if (key.length >= 4 && needle.indexOf(key) !== -1) {
                    return tiles[i];
                }
            }
            return null;
        };
        var syncBrand = function () {
            var hit = findTile(nameField.value);
            tiles.forEach(function (tile) {
                var on = tile === hit;
                tile.classList.toggle('is-selected', on);
                tile.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            if (!preview) {
                return;
            }
            var typed = nameField.value.trim();
            if (hit) {
                preview.innerHTML = logoOf(hit);
            } else if (typed !== '') {
                preview.innerHTML = '<span class="brand-logo is-letter"><span>' +
                    typed.charAt(0).toUpperCase() + '</span></span>';
            } else {
                preview.innerHTML = '';
            }
        };

        tiles.forEach(function (tile) {
            tile.addEventListener('click', function () {
                nameField.value = tile.getAttribute('data-brand-name');
                var category = tile.getAttribute('data-brand-category');
                var select = document.getElementById('category_id');
                if (select && category && category !== '0') {
                    select.value = category;
                }
                syncBrand();
            });
        });
        nameField.addEventListener('input', syncBrand);
        syncBrand();
    }

    // ------------------------------------------------------ live list filter
    // Narrows the cards already on the page. The server search still works.
    var liveInput = document.querySelector('[data-live-search]');
    var liveItems = Array.prototype.slice.call(document.querySelectorAll('[data-live-item]'));
    if (liveInput && liveItems.length) {
        var liveNote = document.querySelector('[data-live-note]');
        var liveEmpty = document.querySelector('[data-live-empty]');
        var runLive = function () {
            var query = liveInput.value.trim().toLowerCase();
            var shown = 0;
            liveItems.forEach(function (item) {
                var hit = query === '' || item.textContent.toLowerCase().indexOf(query) !== -1;
                item.hidden = !hit;
                if (hit) {
                    shown++;
                }
            });
            if (liveNote) {
                liveNote.hidden = query === '';
                liveNote.textContent = query === ''
                    ? ''
                    : shown + ' of ' + liveItems.length + ' shown';
            }
            if (liveEmpty) {
                liveEmpty.hidden = !(query !== '' && shown === 0);
            }
        };
        liveInput.addEventListener('input', runLive);
        runLive();
    }

    // ------------------------------------------------------ subscription layout
    // Grid, compact grid and list draw the same cards. The choice is kept in
    // this browser, so a reload does not move the user back to the grid.
    var viewRoot = document.querySelector('[data-subs-view]');
    var viewButtons = Array.prototype.slice.call(document.querySelectorAll('[data-view-btn]'));
    if (viewRoot && viewButtons.length) {
        var views = ['grid', 'compact', 'list'];
        var paintView = function (name) {
            viewRoot.setAttribute('data-view', name);
            viewButtons.forEach(function (button) {
                var on = button.getAttribute('data-view-btn') === name;
                button.classList.toggle('is-active', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        };
        var savedView = 'grid';
        try {
            savedView = localStorage.getItem('sms-subs-view') || 'grid';
        } catch (e) {
            /* Storage can be blocked. The grid still works. */
        }
        paintView(views.indexOf(savedView) === -1 ? 'grid' : savedView);

        viewButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var name = button.getAttribute('data-view-btn');
                paintView(name);
                try {
                    localStorage.setItem('sms-subs-view', name);
                } catch (e) {
                    /* Not saved, but the layout changed for this page. */
                }
            });
        });
    }

    // Stop a second submit while the first one is still running.
    // The button is not disabled: Chromium cancels a submit whose own button
    // was disabled inside the submit event, and the form would never send.
    document.querySelectorAll('form[data-once]').forEach(function (form) {
        // A browser check that stops the first submit (an empty required
        // field, for example) must not lock the button for the next try.
        var release = function () {
            form.dataset.submitting = '0';
        };
        form.addEventListener('input', release);
        form.addEventListener('invalid', release, true);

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
