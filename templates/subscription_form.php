<?php
/**
 * Subscription form, shared by create.php and edit.php.
 *
 * Expects:
 *   $formValues  array of current values
 *   $formErrors  array of field => message
 *   $formAction  string, the URL to post to
 *   $submitLabel string
 *   $categories  array from categories_all()
 *   $cancelHref  string
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

$val = static fn (string $key, string $fallback = ''): string =>
    (string) ($formValues[$key] ?? $fallback);
$err = static fn (string $key): string => (string) ($formErrors[$key] ?? '');
$invalid = static fn (string $key): string => $err($key) !== '' ? ' is-invalid' : '';
$categoryIdBySlug = [];
foreach ($categories as $category) {
    $categoryIdBySlug[(string) $category['slug']] = (int) $category['id'];
}
?>
<form method="post" action="<?= e($formAction) ?>" novalidate>
    <?= csrf_field() ?>

    <div class="panel">
        <div class="panel-head">
            <h3>Common services</h3>
            <span class="panel-link hint">Pick one to fill the name and category</span>
        </div>
        <div class="panel-body">
            <div class="brand-picker" data-brand-picker>
                <?php foreach (brand_catalogue() as $brand): ?>
                    <button type="button" class="brand-tile"
                            data-brand-name="<?= e($brand['name']) ?>"
                            data-brand-category="<?= (int) ($categoryIdBySlug[$brand['category']] ?? 0) ?>"
                            aria-pressed="false"
                            title="Use <?= e($brand['name']) ?>">
                        <?= brand_logo($brand['name']) ?>
                        <span class="brand-tile-name"><?= e($brand['name']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Service</h3></div>
        <div class="panel-body">
            <div class="form-grid">
                <div class="field">
                    <label for="service_name">Service name <span class="brand-preview" id="brandPreview" aria-hidden="true"></span></label>
                    <input type="text" id="service_name" name="service_name" maxlength="100"
                           value="<?= e($val('service_name')) ?>" class="form-control<?= $invalid('service_name') ?>" required>
                    <?php if ($err('service_name')): ?><div class="field-error"><?= e($err('service_name')) ?></div><?php endif; ?>
                </div>

                <div class="field">
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id" class="form-select<?= $invalid('category_id') ?>" required>
                        <option value="">Choose a category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>"
                                <?= (int) $val('category_id') === (int) $category['id'] ? 'selected' : '' ?>>
                                <?= e($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err('category_id')): ?><div class="field-error"><?= e($err('category_id')) ?></div><?php endif; ?>
                </div>

                <div class="field full">
                    <label for="description">Description <span class="hint">(optional)</span></label>
                    <input type="text" id="description" name="description" maxlength="255"
                           value="<?= e($val('description')) ?>" class="form-control<?= $invalid('description') ?>"
                           placeholder="Netflix Standard, 2 screens">
                    <?php if ($err('description')): ?><div class="field-error"><?= e($err('description')) ?></div><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Billing</h3></div>
        <div class="panel-body">
            <div class="form-grid">
                <div class="field">
                    <label for="cost">Cost per cycle</label>
                    <input type="text" id="cost" name="cost" inputmode="decimal"
                           value="<?= e($val('cost')) ?>" class="form-control<?= $invalid('cost') ?>" required>
                    <?php if ($err('cost')): ?><div class="field-error"><?= e($err('cost')) ?></div><?php endif; ?>
                </div>

                <div class="field">
                    <label for="currency">Currency</label>
                    <input type="text" id="currency" name="currency" maxlength="3"
                           value="<?= e($val('currency', 'USD')) ?>" class="form-control<?= $invalid('currency') ?>"
                           placeholder="USD" required>
                    <div class="hint">Three letters, for example USD, TZS or EUR.</div>
                    <?php if ($err('currency')): ?><div class="field-error"><?= e($err('currency')) ?></div><?php endif; ?>
                </div>

                <div class="field">
                    <label for="billing_cycle">Billing cycle</label>
                    <select id="billing_cycle" name="billing_cycle" class="form-select<?= $invalid('billing_cycle') ?>" required>
                        <?php foreach (billing_cycles() as $cycle): ?>
                            <option value="<?= e($cycle) ?>" <?= $val('billing_cycle', 'monthly') === $cycle ? 'selected' : '' ?>>
                                <?= e(cycle_label($cycle, 30)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err('billing_cycle')): ?><div class="field-error"><?= e($err('billing_cycle')) ?></div><?php endif; ?>
                </div>

                <div class="field" id="customDaysField">
                    <label for="custom_interval_days">Custom interval (days)</label>
                    <input type="number" id="custom_interval_days" name="custom_interval_days" min="1" max="366"
                           value="<?= e($val('custom_interval_days')) ?>"
                           class="form-control<?= $invalid('custom_interval_days') ?>">
                    <div class="hint">Only used when the cycle is custom.</div>
                    <?php if ($err('custom_interval_days')): ?><div class="field-error"><?= e($err('custom_interval_days')) ?></div><?php endif; ?>
                </div>

                <div class="field">
                    <label for="start_date">Start date</label>
                    <input type="date" id="start_date" name="start_date"
                           value="<?= e($val('start_date')) ?>" class="form-control<?= $invalid('start_date') ?>" required>
                    <?php if ($err('start_date')): ?><div class="field-error"><?= e($err('start_date')) ?></div><?php endif; ?>
                </div>

                <div class="field">
                    <label for="next_renewal_date">Next renewal date</label>
                    <input type="date" id="next_renewal_date" name="next_renewal_date"
                           value="<?= e($val('next_renewal_date')) ?>"
                           class="form-control<?= $invalid('next_renewal_date') ?>" required>
                    <div class="hint">Suggested from the start date. You can change it.</div>
                    <?php if ($err('next_renewal_date')): ?><div class="field-error"><?= e($err('next_renewal_date')) ?></div><?php endif; ?>
                </div>

                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-select<?= $invalid('status') ?>">
                        <?php foreach (subscription_statuses() as $status): ?>
                            <option value="<?= e($status) ?>" <?= $val('status', 'active') === $status ? 'selected' : '' ?>>
                                <?= e(status_label($status)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err('status')): ?><div class="field-error"><?= e($err('status')) ?></div><?php endif; ?>
                </div>

                <div class="field full">
                    <label for="notes">Notes <span class="hint">(optional)</span></label>
                    <textarea id="notes" name="notes" rows="3" maxlength="2000"
                              class="form-control<?= $invalid('notes') ?>"><?= e($val('notes')) ?></textarea>
                    <?php if ($err('notes')): ?><div class="field-error"><?= e($err('notes')) ?></div><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <a class="btn" href="<?= e($cancelHref) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
    </div>
</form>
