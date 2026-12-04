<?php $title = __('Customer Invoices'); ?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'customers']); ?>

<div class="panel">
  <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
    <div>
      <h2 style="margin:0"><?= __('Customer Invoices') ?></h2>
      <p class="help" style="margin:4px 0 0"><?= __('Product issued to customers — one invoice per issue, with salesman and customer history saved.') ?></p>
    </div>
    <div class="btn-group">
      <?php if (Auth::can('sales.create')): ?>
        <a class="btn btn-primary" href="<?= e(url('customers/invoices/new')) ?>">+ <?= __('Create Customer Invoice') ?></a>
      <?php endif; ?>
      <?php if (Auth::can('customers.create')): ?>
        <a class="btn btn-outline" href="<?= e(url('customers/new')) ?>">+ <?= __('New Customer / Shop') ?></a>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="panel mt">
  <form method="get" class="toolbar" style="flex-wrap:wrap;gap:8px">
    <input type="hidden" name="r" value="customers/invoices">
    <input name="q" value="<?= e($q) ?>" placeholder="<?= e(__('Search by customer or invoice number…')) ?>" style="min-width:260px">
    <select class="f" name="customer_id">
      <option value=""><?= __('All Customers') ?></option>
      <?php foreach ($customers as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= (int)$customerId === (int)$c['id'] ? 'selected' : '' ?>><?= e(($c['code'] ? $c['code'] . ' — ' : '') . $c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit"><?= __('Search') ?></button>
    <a class="btn btn-outline" href="<?= e(url('customers/invoices')) ?>"><?= __('Reset') ?></a>
  </form>
</div>

<?php if (!empty($selectedCustomer)): ?>
  <div class="panel mt">
    <strong><?= __('Customer-wise Invoice History') ?>:</strong>
    <?= e($selectedCustomer['code'] . ' — ' . $selectedCustomer['name']) ?>
    <?php if ($selectedCustomer['phone']): ?> · <?= e($selectedCustomer['phone']) ?><?php endif; ?>
    <?php if ($selectedCustomer['address']): ?> · <?= e($selectedCustomer['address']) ?><?php endif; ?>
  </div>
<?php endif; ?>

<div class="panel mt"><div class="table-wrap"><table class="tbl">
<thead><tr>
  <th><?= __('Invoice No') ?></th>
  <th><?= __('Date') ?></th>
  <th><?= __('Customer') ?></th>
  <th><?= __('Salesman') ?></th>
  <th class="num"><?= __('Items') ?></th>
  <th class="num"><?= __('Invoice Amount') ?></th>
  <th class="num"><?= __('Collected') ?></th>
  <th class="num"><?= __('Remaining Balance') ?></th>
  <th><?= __('Status') ?></th>
  <th class="no-print"><?= __('Actions') ?></th>
</tr></thead>
<tbody>
<?php foreach ($p['rows'] as $inv): ?>
  <?php $status = strtolower((string)$inv['status']); ?>
  <tr>
    <td class="mono"><a href="<?= e(url('customers/invoices/' . (int)$inv['id'])) ?>"><?= e($inv['invoice_no']) ?></a></td>
    <td><?= date_display($inv['date']) ?></td>
    <td>
      <strong><?= e($inv['customer_name'] ?: '—') ?></strong>
      <?php if ($inv['customer_code']): ?><div class="muted" style="font-size:11px"><?= e($inv['customer_code']) ?></div><?php endif; ?>
      <?php if ($inv['customer_phone']): ?><div class="muted" style="font-size:11px"><?= e($inv['customer_phone']) ?></div><?php endif; ?>
    </td>
    <td><?= e($inv['salesman'] ?: '—') ?></td>
    <td class="num"><?= (int)$inv['item_count'] ?></td>
    <td class="num"><?= money($inv['total'], false) ?></td>
    <td class="num"><?= money($inv['paid_amount'], false) ?></td>
    <td class="num" style="font-weight:700;color:<?= (float)$inv['balance_amount'] > 0.01 ? 'var(--red)' : 'var(--green)' ?>"><?= money($inv['balance_amount'], false) ?></td>
    <td><span class="badge <?= $status === 'posted' ? 'green' : ($status === 'pending' ? 'amber' : '') ?>"><?= e(strtoupper($status)) ?></span></td>
    <td class="no-print" style="white-space:nowrap">
      <a class="btn btn-outline btn-sm" href="<?= e(url('customers/invoices/' . (int)$inv['id'])) ?>"><?= __('View') ?></a>
      <a class="btn btn-dark btn-sm" href="<?= e(url('customers/invoices/' . (int)$inv['id'], ['print' => 1])) ?>" target="_blank"><?= __('🖨 Print / Save as PDF') ?></a>
      <?php if (!empty($inv['customer_id'])): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('customers/invoices', ['customer_id' => (int)$inv['customer_id']])) ?>"><?= __('History') ?></a>
      <?php endif; ?>
    </td>
  </tr>
<?php endforeach; ?>
<?php if (!$p['rows']): ?><tr><td colspan="10" class="muted"><?= __('No invoices found.') ?></td></tr><?php endif; ?>
</tbody>
</table></div><?= pager_html($p, 'customers/invoices', ['q' => $q, 'customer_id' => $customerId]) ?></div>
