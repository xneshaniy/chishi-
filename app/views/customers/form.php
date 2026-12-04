<?php $title = $customer ? __('Edit Customer') : __('New Customer / Shop'); ?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'customers']); ?>

<form method="post" class="panel"><?= csrf_field() ?>
<h2><?= $customer ? __('Edit Customer') . ' — ' . e($customer['code']) : __('New Customer / Shop / Retailer') ?></h2>
<div class="form-grid">
  <div>
    <label class="f"><?= __('Customer ID (Auto)') ?></label>
    <input class="f" name="code" required value="<?= e($customer['code'] ?? $suggestedCode) ?>">
  </div>
  <div style="grid-column:span 2">
    <label class="f"><?= __('Customer / Shop Name *') ?></label>
    <input class="f" name="name" required value="<?= e($customer['name'] ?? '') ?>" placeholder="<?= e(__('e.g. Bismillah Karyana Store')) ?>">
  </div>
  <div>
    <label class="f"><?= __('Shop Owner / Contact Person') ?></label>
    <input class="f" name="contact_person" value="<?= e($customer['contact_person'] ?? '') ?>">
  </div>
  <div>
    <label class="f"><?= __('Mobile Number') ?></label>
    <input class="f" name="phone" value="<?= e($customer['phone'] ?? '') ?>" placeholder="03xx-xxxxxxx">
  </div>
  <div>
    <label class="f"><?= __('Customer Type') ?></label>
    <?php $ct = $customer['customer_type'] ?? 'shop'; ?>
    <select class="f" name="customer_type">
      <option value="shop" <?= $ct === 'shop' ? 'selected' : '' ?>><?= __('Shop') ?></option>
      <option value="retailer" <?= $ct === 'retailer' ? 'selected' : '' ?>><?= __('Retailer') ?></option>
      <option value="large_shop" <?= $ct === 'large_shop' ? 'selected' : '' ?>><?= __('Large Shop') ?></option>
      <option value="other" <?= $ct === 'other' ? 'selected' : '' ?>><?= __('Other') ?></option>
    </select>
  </div>
  <div>
    <label class="f"><?= __('Province') ?></label>
    <select class="f" name="province_id">
      <option value="">—</option>
      <?php foreach ($provinces ?? [] as $pr): ?>
        <option value="<?= (int)$pr['id'] ?>" <?= ((int)($customer['province_id'] ?? 0) === (int)$pr['id']) ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="f"><?= __('City') ?></label>
    <input class="f" name="city" value="<?= e($customer['city'] ?? '') ?>">
  </div>
  <div>
    <label class="f"><?= __('Area / Locality') ?></label>
    <input class="f" name="area" value="<?= e($customer['area'] ?? '') ?>" placeholder="<?= e(__('Enter area / locality manually')) ?>">
  </div>
  <div>
    <label class="f"><?= __('Assigned Salesman / Distributor') ?></label>
    <select class="f" name="salesman_id">
      <option value="">—</option>
      <?php foreach ($salesmen as $s): ?>
        <option value="<?= (int)$s['id'] ?>" <?= ((int)($customer['salesman_id'] ?? 0) === (int)$s['id']) ? 'selected' : '' ?>><?= e($s['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="f"><?= __('Opening Balance (Rs)') ?></label>
    <input class="f" name="opening_balance" type="number" step="0.01" min="0" value="<?= e($customer['opening_balance'] ?? '0.00') ?>">
  </div>
  <div>
    <label class="f"><?= __('Opening Type') ?></label>
    <select class="f" name="opening_type">
      <option value="debit" <?= ($customer['opening_type'] ?? 'debit') === 'debit' ? 'selected' : '' ?>><?= __('Debit (receivable)') ?></option>
      <option value="credit" <?= ($customer['opening_type'] ?? '') === 'credit' ? 'selected' : '' ?>><?= __('Credit') ?></option>
    </select>
  </div>
  <div>
    <label class="f"><?= __('Alt Phone') ?></label>
    <input class="f" name="alt_phone" value="<?= e($customer['alt_phone'] ?? '') ?>">
  </div>
  <div>
    <label class="f"><?= __('Credit Limit (Rs)') ?></label>
    <input class="f" name="credit_limit" type="number" step="0.01" min="0" value="<?= e($customer['credit_limit'] ?? '0.00') ?>">
  </div>
</div>
<label class="f mt"><?= __('Complete Address') ?></label>
<input class="f" name="address" value="<?= e($customer['address'] ?? '') ?>">
<label class="f mt"><?= __('Notes') ?></label>
<textarea class="f" name="notes" rows="2"><?= e($customer['notes'] ?? '') ?></textarea>
<?php if ($customer): ?>
  <label class="mt" style="display:flex;gap:8px;align-items:center">
    <input type="checkbox" name="is_active" value="1" <?= !empty($customer['is_active']) ? 'checked' : '' ?>>
    <?= __('Active') ?>
  </label>
<?php endif; ?>
<div class="btn-group mt">
  <button class="btn btn-primary" type="submit"><?= __('Save Customer') ?></button>
  <a class="btn btn-outline" href="<?= e(url('customers')) ?>"><?= __('Cancel') ?></a>
</div>
</form>
