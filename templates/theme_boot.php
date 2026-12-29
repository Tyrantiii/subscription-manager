<?php
/**
 * Sets the theme and wallpaper before the stylesheet loads, so a page never
 * flashes the wrong colours.
 *
 * The choice is stored in the database (user_preferences) and printed here
 * by PHP. "System" follows the operating system. "Auto" follows the saved
 * dark/light schedule. The top-bar button is a form, so a click is saved.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

$bootUser = current_user();
$bootPrefs = $bootUser ? user_preferences((int) $bootUser['id']) : default_preferences();
$bootBase = preference_base_theme($bootPrefs);
$bootMode = $bootPrefs['theme_mode'];
$bootTheme = theme_exists((string) $bootPrefs['theme_name']) ? (string) $bootPrefs['theme_name'] : 'default';
$bootWallpaper = wallpaper_exists((string) $bootPrefs['wallpaper']) ? (string) $bootPrefs['wallpaper'] : 'none';

$bootThemes = [];
foreach (theme_catalogue() as $slug => $theme) {
    $bootThemes[$slug] = $theme['mode'];
}
?>
<script>
window.SMS_PREFS = <?= json_encode([
    'mode'          => $bootMode,
    'base'          => $bootBase,
    'theme'         => $bootTheme,
    'wallpaper'     => $bootWallpaper,
    'autoDarkFrom'  => substr((string) $bootPrefs['auto_dark_from'], 0, 5),
    'autoLightFrom' => substr((string) $bootPrefs['auto_light_from'], 0, 5),
    'opacity'       => (int) $bootPrefs['wallpaper_opacity'],
    'blur'          => (int) $bootPrefs['wallpaper_blur'],
    'brightness'    => (int) $bootPrefs['wallpaper_brightness'],
    'saturation'    => (int) $bootPrefs['wallpaper_saturation'],
    'density'       => (string) $bootPrefs['density'],
    'reducedMotion' => (int) $bootPrefs['reduced_motion'],
], JSON_UNESCAPED_SLASHES) ?>;
window.SMS_THEME_MODES = <?= json_encode($bootThemes, JSON_UNESCAPED_SLASHES) ?>;
(function () {
    var prefs = window.SMS_PREFS || {mode: 'system', base: 'system', theme: 'default', wallpaper: 'none'};
    var root = document.documentElement;

    function minutes(value) {
        var parts = String(value || '0:0').split(':');
        return (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
    }

    function autoIsDark() {
        var now = new Date();
        var current = now.getHours() * 60 + now.getMinutes();
        var dark = minutes(prefs.autoDarkFrom);
        var light = minutes(prefs.autoLightFrom);
        if (dark === light) { return false; }
        return dark > light ? (current >= dark || current < light) : (current >= dark && current < light);
    }

    function baseTheme() {
        if (prefs.mode === 'light' || prefs.mode === 'dark') { return prefs.mode; }
        if (prefs.mode === 'auto') { return autoIsDark() ? 'dark' : 'light'; }
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function paint() {
        root.setAttribute('data-theme-choice', prefs.mode);
        root.setAttribute('data-theme', baseTheme());
        root.setAttribute('data-theme-name', prefs.theme || 'default');
        root.setAttribute('data-wallpaper', prefs.wallpaper || 'none');
        root.setAttribute('data-density', prefs.density || 'comfortable');
        root.setAttribute('data-reduced-motion', prefs.reducedMotion ? '1' : '0');
        root.style.setProperty('--wp-opacity', (prefs.opacity / 100).toFixed(2));
        root.style.setProperty('--wp-blur', prefs.blur + 'px');
        root.style.setProperty('--wp-brightness', (prefs.brightness / 100).toFixed(2));
        root.style.setProperty('--wp-saturation', (prefs.saturation / 100).toFixed(2));
    }

    window.SMS_PAINT_THEME = paint;
    paint();

    // Auto theme: follow the clock, and the system when the mode is system.
    setInterval(paint, 60000);
    var media = window.matchMedia('(prefers-color-scheme: dark)');
    if (media.addEventListener) { media.addEventListener('change', paint); }
})();
</script>
