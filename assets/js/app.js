/*
 * Small interface behaviour only.
 * Nothing here is trusted for security: the server checks every rule again.
 */

(function () {
    'use strict';

    // Theme label. The button is now a submit button in a small form: the
    // server saves the next display mode, so the choice is kept across
    // sessions and devices, not just in this browser.
    var themeButtons = document.querySelectorAll('[data-theme-toggle]');
    var root = document.documentElement;
    if (themeButtons.length) {
        var labels = { system: 'System theme', light: 'Light mode', dark: 'Dark mode', auto: 'Auto theme' };
        var choice = root.getAttribute('data-theme-choice') || 'system';
        themeButtons.forEach(function (button) {
            button.textContent = labels[choice] || 'Theme';
            button.setAttribute('title', 'Theme: ' + (labels[choice] || 'theme') + '. Click to change and save it.');
        });

        // On the sign-in pages there is no server form. The button then
        // changes the look of this page only.
        themeButtons.forEach(function (button) {
            if (button.closest('form')) {
                return;
            }
            var localOrder = ['system', 'light', 'dark'];
            var media = window.matchMedia('(prefers-color-scheme: dark)');
            var localChoice = root.getAttribute('data-theme-choice') || 'system';
            button.addEventListener('click', function () {
                localChoice = localOrder[(localOrder.indexOf(localChoice) + 1) % localOrder.length];
                root.setAttribute('data-theme-choice', localChoice);
                root.setAttribute('data-theme', localChoice === 'system'
                    ? (media.matches ? 'dark' : 'light')
                    : localChoice);
                button.textContent = labels[localChoice];
            });
        });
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

    // ------------------------------------------------------ settings: passwords
    // Each Show button flips its own field between text and password.
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        var input = document.getElementById(button.getAttribute('data-toggle-password'));
        if (!input) {
            return;
        }
        button.addEventListener('click', function () {
            var hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            button.classList.toggle('is-visible', hidden);
            button.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            button.setAttribute('aria-label', (hidden ? 'Hide' : 'Show') + ' password');
            button.setAttribute('title', (hidden ? 'Hide' : 'Show') + ' password');
            // Text buttons change their label; icon buttons swap the eye mark.
            if (!button.querySelector('svg')) {
                button.textContent = hidden ? 'Hide' : 'Show';
            }
        });
    });

    // ------------------------------------------------------ settings: appearance
    // A theme card paints the page at once. The radio inside the form saves
    // the choice, so the same look is there on the next visit.
    var modeRadios = Array.prototype.slice.call(document.querySelectorAll('[data-mode-preview]'));
    var themeRadios = Array.prototype.slice.call(document.querySelectorAll('[data-theme-preview]'));
    var wallRadios = Array.prototype.slice.call(document.querySelectorAll('[data-wallpaper-preview]'));
    var densityField = document.getElementById('density');
    var motionField = document.querySelector('input[name="reduced_motion"]');

    var markSelected = function (radios, selector) {
        radios.forEach(function (radio) {
            var card = radio.closest(selector);
            if (card) {
                card.classList.toggle('is-selected', radio.checked);
            }
        });
    };

    if (window.SMS_PREFS) {
        var live = window.SMS_PREFS;
        var paintPreview = function () {
            if (window.SMS_PAINT_THEME) {
                window.SMS_PAINT_THEME();
            }
        };
        modeRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                live.mode = radio.value;
                paintPreview();
                markSelected(modeRadios, '.mode-card');
            });
        });
        themeRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                live.theme = radio.value;
                paintPreview();
                markSelected(themeRadios, '.theme-card');
            });
        });
        wallRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                live.wallpaper = radio.value;
                paintPreview();
                markSelected(wallRadios, '.wall-card');
            });
        });
        if (densityField) {
            densityField.addEventListener('change', function () {
                live.density = densityField.value;
                paintPreview();
            });
        }
        if (motionField) {
            motionField.addEventListener('change', function () {
                live.reducedMotion = motionField.checked ? 1 : 0;
                paintPreview();
            });
        }

        // Sliders change the background live and update their number.
        var rangeMap = {
            opacity: ['opacity', 100],
            blur: ['blur', 1],
            brightness: ['brightness', 100],
            saturation: ['saturation', 100]
        };
        document.querySelectorAll('[data-range]').forEach(function (range) {
            var key = range.getAttribute('data-range');
            var out = document.querySelector('[data-range-out="' + range.id + '"]');
            range.addEventListener('input', function () {
                if (out) {
                    out.textContent = range.value;
                }
                if (rangeMap[key]) {
                    live[rangeMap[key][0]] = parseInt(range.value, 10) || 0;
                    paintPreview();
                }
            });
        });
    }

    // Favourite ticks must not also submit the appearance form.
    document.querySelectorAll('.theme-fav').forEach(function (star) {
        star.addEventListener('click', function (event) {
            event.stopPropagation();
        });
    });

    // Recovery codes: copy or download, from the one-time panel.
    document.querySelectorAll('[data-copy-recovery]').forEach(function (button) {
        button.addEventListener('click', function () {
            var text = button.getAttribute('data-copy-recovery') || '';
            var done = function () {
                var old = button.textContent;
                button.textContent = 'Copied';
                window.setTimeout(function () { button.textContent = old; }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, done);
            } else {
                window.prompt('Copy these codes:', text);
            }
        });
    });
    document.querySelectorAll('[data-download-recovery]').forEach(function (button) {
        button.addEventListener('click', function () {
            var text = button.getAttribute('data-recovery-text') || '';
            var blob = new Blob(['Recovery codes\n\n' + text + '\n'], { type: 'text/plain' });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'recovery-codes.txt';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
        });
    });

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
