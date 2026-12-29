<?php
/**
 * Sets the theme on <html> before the stylesheet loads, so a dark page
 * never flashes white.
 *
 * The saved choice is light, dark or system. "system" follows the
 * operating system. A first visit has no saved choice, so it is system.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');
?>
<script>
(function () {
    try {
        var choice = localStorage.getItem('sms-theme');
        if (choice !== 'light' && choice !== 'dark' && choice !== 'system') {
            choice = 'system';
        }
        var theme = choice;
        if (choice === 'system') {
            theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }
        var root = document.documentElement;
        root.setAttribute('data-theme-choice', choice);
        root.setAttribute('data-theme', theme);
    } catch (e) {
        /* Storage can be blocked. The light default then stays. */
    }
})();
</script>
