<?php
$title = __('Customer Ledger') . ' — ' . $customer['name'];
if (!empty($print)):
?>
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title><?= e($title) ?></title>
<style>
  body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 20px; }
  h2, h3 { margin: 0 0 6px; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
  th { background: #f3f4f6; }
  .num { text-align: right; }
  .summary { display: flex; gap: 16px; margin: 10px 0; flex-wrap: wrap; }
  .box { border: 1px solid #ccc; padding: 8px 12px; border-radius: 4px; }
  @media print { .no-print { display: none; } }
</style></head><body>
<div class="no-print" style="margin-bottom:10px"><button onclick="window.print()">🖨️ <?= __('Print') ?></button></div>
<h2>JUSTI NUMBER ONE ERP — <?= __('Customer Statement') ?></h2>
<div><strong><?= e($customer['code']) ?> — <?= e($customer['name']) ?></strong>
  <?php if (!empty($customer['contact_person'])): ?> · <?= e($customer['contact_person']) ?><?php endif; ?>
  <?php if (!empty($customer['phone'])): ?> · <?= e($customer['phone']) ?><?php endif; ?>
</div>
<div style="color:#555"><?= e(trim(($customer['address'] ?? '') . ' ' . ($customer['area'] ?? '') . ' ' . ($customer['city'] ?? ''))) ?></div>
<?php else: ?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'customers']); ?>
<div class="section-hero" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
  <div>
    <h1><?= e($customer['name']) ?> <span class="mono" style="font-size:14px;opacity:.7">(<?= e($customer['code']) ?>)</span></h1>
    <p>
      <?= e($customer['contact_person'] ?: '—') ?> · <?= e($customer['phone'] ?: '—') ?> ·
      <?= e(trim(($customer['city'] ?? '') . ($customer['area'] ? ' / ' . $customer['area'] : ''), ' /') ?: '—') ?> ·
      <?= __('Salesman') ?>: <strong><?= e($customer['salesman_name'] ?? '—') ?></strong>
    </p>
  </div>
  <div class="btn-group">
    <a class="btn btn-outline" target="_blank" href="<?= e(url('customers/' . (int)$customer['id'] . '/ledger', array_filter($filters) + ['print' => 1])) ?>">🖨️ <?= __('Print Statement') ?></a>
    <a class="btn btn-outline" href="<?= e(url('customers')) ?>">← <?= __('Back to Customers') ?></a>
  </div>
</div>

<form method="get" class="toolbar" style="flex-wrap:wrap;gap:8px;margin-bottom:12px">
  <input type="hidden" name="r" value="customers/<?= (int)$customer['id'] ?>/ledger">
  <input type="date" class="f" name="from" value="<?= e($filters['from'] ?? '') ?>">
  <input type="date" class="f" name="to" value="<?= e($filters['to'] ?? '') ?>">
  <select class="f" name="salesman_id">
    <option value=""><?= __('All Salesmen') ?></option>
    <?php foreach ($salesmen as $s): ?>
      <option value="<?= (int)$s['id'] ?>" <?= (int)($filters['salesman_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="f" name="product_id">
    <option value=""><?= __('All Products') ?></option>
    <?php foreach ($products as $pr): ?>
      <option value="<?= (int)$pr['id'] ?>" <?= (int)($filters['product_id'] ?? 0) === (int)$pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="f" name="payment_method">
    <option value=""><?= __('All Methods') ?></option>
    <option value="cash" <?= ($filters['payment_method'] ?? '') === 'cash' ? 'selected' : '' ?>><?= __('Cash') ?></option>
    <option value="bank" <?= ($filters['payment_method'] ?? '') === 'bank' ? 'selected' : '' ?>><?= __('Bank') ?></option>
  </select>
  <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('customers/' . (int)$customer['id'] . '/ledger')) ?>"><?= __('Reset') ?></a>
</form>
<?php endif; ?>

<div class="<?= !empty($print) ? 'summary' : 'stats' ?>" style="margin-bottom:14px">
  <div class="<?= !empty($print) ? 'box' : 'stat' ?>"><span><?= __('Opening Balance') ?></span><strong><?= money($ledger['opening_balance'] ?? 0) ?></strong></div>
  <div class="<?= !empty($print) ? 'box' : 'stat' ?>"><span><?= __('Goods Delivered') ?></span><strong><?= money($ledger['delivered_total'] ?? 0) ?></strong></div>
  <div class="<?= !empty($print) ? 'box' : 'stat' ?>"><span><?= __('Payments Received') ?></span><strong style="color:var(--green)"><?= money($ledger['collected_total'] ?? 0) ?></strong></div>
  <div class="<?= !empty($print) ? 'box' : 'stat' ?>"><span><?= __('Returns / Credits') ?></span><strong><?= money($ledger['returns_total'] ?? 0) ?></strong></div>
  <div class="<?= !empty($print) ? 'box' : 'stat' ?>"><span><?= __('Remaining Balance') ?></span><strong style="color:<?= ($ledger['remaining_balance'] ?? 0) > 0.01 ? 'var(--red)' : 'var(--green)' ?>"><?= money($ledger['remaining_balance'] ?? 0) ?></strong></div>
</div>

<div class="panel"><div class="table-wrap"><table class="tbl">
<thead><tr>
  <th><?= __('Date') ?></th>
  <th><?= __('Type') ?></th>
  <th><?= __('Reference') ?></th>
  <th><?= __('Salesman') ?></th>
  <th><?= __('Details') ?></th>
  <th class="num"><?= __('Delivered (Dr)') ?></th>
  <th class="num"><?= __('Paid / Credit (Cr)') ?></th>
  <th class="num"><?= __('Balance') ?></th>
</tr></thead>
<tbody>
  <tr>
    <td>—</td><td><?= __('Opening') ?></td><td>—</td><td>—</td><td><?= __('Opening Balance') ?></td>
    <td class="num">—</td><td class="num">—</td>
    <td class="num"><strong><?= money($ledger['opening_balance'] ?? 0, false) ?></strong></td>
  </tr>
  <?php foreach ($ledger['events'] ?? [] as $ev): ?>
  <tr>
    <td><?= e($ev['date']) ?></td>
    <td><?= e(ucfirst($ev['type'])) ?></td>
    <td class="mono"><?= e($ev['ref']) ?></td>
    <td><?= e($ev['salesman']) ?></td>
    <td><?= e($ev['details']) ?></td>
    <td class="num"><?= $ev['debit'] > 0 ? money($ev['debit'], false) : '—' ?></td>
    <td class="num"><?= $ev['credit'] > 0 ? money($ev['credit'], false) : '—' ?></td>
    <td class="num"><strong><?= money($ev['balance'], false) ?></strong></td>
  </tr>
  <?php endforeach; ?>
  <?php if (empty($ledger['events'])): ?>
    <tr><td colspan="8" class="muted"><?= __('No transactions found.') ?></td></tr>
  <?php endif; ?>
</tbody>
</table></div></div>

<?php if (!empty($print)): ?></body></html><?php endif; ?>
