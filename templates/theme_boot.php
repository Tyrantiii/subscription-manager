<?php
/**
 * Sets the theme on <html> before the stylesheet loads, so a dark page
 * never flashes white. The saved choice wins; otherwise the system rule.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');
?>
<script>
(function () {
    try {
        var saved = localStorage.getItem('sms-theme');
        if (saved !== 'light' && saved !== 'dark') {
            saved = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }
        document.documentElement.setAttribute('data-theme', saved);
    } catch (e) {
        /* Storage can be blocked. The light default then stays. */
    }
})();
</script>
