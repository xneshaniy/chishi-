<?php $title = __('Customers / Shops'); ?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'customers']); ?>

<form method="get" class="toolbar" style="flex-wrap:wrap;gap:8px">
  <input type="hidden" name="r" value="customers">
  <input name="q" placeholder="<?= e(__('Search ID / shop / contact / phone / area…')) ?>" value="<?= e($q) ?>" style="min-width:220px">
  <select class="f" name="salesman_id">
    <option value=""><?= __('All Salesmen') ?></option>
    <?php foreach ($salesmen as $s): ?>
      <option value="<?= (int)$s['id'] ?>" <?= (int)$salesmanId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="f" name="customer_type">
    <option value=""><?= __('All Types') ?></option>
    <option value="shop" <?= $type === 'shop' ? 'selected' : '' ?>><?= __('Shop') ?></option>
    <option value="retailer" <?= $type === 'retailer' ? 'selected' : '' ?>><?= __('Retailer') ?></option>
    <option value="large_shop" <?= $type === 'large_shop' ? 'selected' : '' ?>><?= __('Large Shop') ?></option>
    <option value="other" <?= $type === 'other' ? 'selected' : '' ?>><?= __('Other') ?></option>
  </select>
  <select class="f" name="status">
    <option value=""><?= __('All Status') ?></option>
    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= __('Active') ?></option>
    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= __('Inactive') ?></option>
  </select>
  <select class="f" name="balance_filter">
    <option value=""><?= __('All Balances') ?></option>
    <option value="outstanding" <?= $balanceFilter === 'outstanding' ? 'selected' : '' ?>><?= __('Outstanding Customers') ?></option>
    <option value="paid" <?= $balanceFilter === 'paid' ? 'selected' : '' ?>><?= __('Fully Paid Customers') ?></option>
  </select>
  <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('customers')) ?>"><?= __('Reset') ?></a>
  <span style="flex:1"></span>
  <?php if (Auth::can('customers.create')): ?>
    <a class="btn btn-primary" href="<?= e(url('customers/new')) ?>">+ <?= __('New Customer / Shop') ?></a>
  <?php endif; ?>
  <a class="btn btn-outline" href="<?= e(url('customers/invoices')) ?>"><?= __('Customer Invoices') ?></a>
  <?php if (Auth::can('sales.create')): ?>
    <a class="btn btn-primary" href="<?= e(url('customers/invoices/new')) ?>">+ <?= __('Create Customer Invoice') ?></a>
  <?php endif; ?>
</form>

<div class="panel"><div class="table-wrap"><table class="tbl">
<thead><tr>
  <th><?= __('Customer ID') ?></th>
  <th><?= __('Shop / Customer') ?></th>
  <th><?= __('Type') ?></th>
  <th><?= __('Phone') ?></th>
  <th><?= __('City / Area') ?></th>
  <th><?= __('Assigned Salesman') ?></th>
  <th class="num"><?= __('Delivered') ?></th>
  <th class="num"><?= __('Collected') ?></th>
  <th class="num"><?= __('Remaining') ?></th>
  <th><?= __('Status') ?></th>
  <th></th>
</tr></thead>
<tbody>
<?php
$typeLabels = ['shop' => __('Shop'), 'retailer' => __('Retailer'), 'large_shop' => __('Large Shop'), 'other' => __('Other')];
foreach ($p['rows'] as $c):
  $bal = round((float)($c['delivery_balance'] ?? 0), 2);
  $ctype = $c['customer_type'] ?? 'shop';
?>
  <tr>
    <td class="mono"><?= e($c['code']) ?></td>
    <td>
      <strong><?= e($c['name']) ?></strong>
      <?php if (!empty($c['contact_person'])): ?><div class="muted" style="font-size:12px"><?= e($c['contact_person']) ?></div><?php endif; ?>
    </td>
    <td><span class="badge"><?= e($typeLabels[$ctype] ?? $ctype) ?></span></td>
    <td><?= e($c['phone'] ?: '—') ?></td>
    <td><?= e(trim(($c['city'] ?? '') . ($c['area'] ? ' / ' . $c['area'] : ''), ' /') ?: '—') ?></td>
    <td><?= e($c['salesman'] ?? '—') ?></td>
    <td class="num"><?= money($c['delivered_total'] ?? 0, false) ?></td>
    <td class="num"><?= money($c['collected_total'] ?? 0, false) ?></td>
    <td class="num" style="font-weight:700;color:<?= $bal > 0.01 ? 'var(--red)' : 'var(--green)' ?>">
      <?= money(abs($bal), false) ?><?= $bal > 0.01 ? ' Dr' : ($bal < -0.01 ? ' Cr' : '') ?>
    </td>
    <td><span class="badge <?= !empty($c['is_active']) ? 'green' : 'amber' ?>"><?= !empty($c['is_active']) ? __('Active') : __('Inactive') ?></span></td>
    <td class="btn-group" style="white-space:nowrap">
      <?php if (Auth::can('sales.create')): ?>
        <?php
          $issueParams = ['customer_id' => (int)$c['id']];
          if ((int)($c['salesman_id'] ?? 0) > 0) $issueParams['salesman_id'] = (int)$c['salesman_id'];
        ?>
        <a class="btn btn-primary btn-sm" href="<?= e(url('customers/invoices/new', $issueParams)) ?>">+ <?= __('Create Invoice') ?></a>
      <?php endif; ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url('customers/invoices', ['customer_id' => (int)$c['id']])) ?>"><?= __('Invoices') ?></a>
      <a class="btn btn-outline btn-sm" href="<?= e(url('customers/' . (int)$c['id'] . '/ledger')) ?>"><?= __('Ledger') ?></a>
      <?php if (Auth::can('customers.edit')): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('customers/' . (int)$c['id'] . '/edit')) ?>"><?= __('Edit') ?></a>
        <form method="post" action="<?= e(url('customers/' . (int)$c['id'] . '/toggle')) ?>" style="display:inline">
          <?= csrf_field() ?>
          <button class="btn btn-outline btn-sm" type="submit"><?= !empty($c['is_active']) ? __('Deactivate') : __('Activate') ?></button>
        </form>
      <?php endif; ?>
    </td>
  </tr>
<?php endforeach; ?>
<?php if (!$p['rows']): ?><tr><td colspan="11" class="muted"><?= __('No customers found.') ?></td></tr><?php endif; ?>
</tbody>
</table></div><?= pager_html($p, 'customers', ['q' => $q, 'salesman_id' => $salesmanId, 'customer_type' => $type, 'status' => $status, 'balance_filter' => $balanceFilter]) ?></div>
