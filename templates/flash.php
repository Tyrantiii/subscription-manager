<?php
/**
 * Prints the queued messages once, then clears them.
 * Colours: success (green), error (red), info (grey).
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

$flashes = take_flashes();
if (!$flashes) {
    return;
}
?>
<div class="alerts">
    <?php foreach ($flashes as $flash): ?>
        <?php
        $kind = in_array($flash['type'], ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
        ?>
        <div class="alert alert-<?= e($kind) ?>" role="status"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>
</div>
