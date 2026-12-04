<?php $title = __('Goods Issue Invoices'); $secTab = 'goods_issues'; require __DIR__ . '/../partials/salesmen_section_tabs.php'; ?>
<div class="panel">
  <h2><?= __('Goods Issue Invoices') ?></h2>
  <form class="filter-bar" method="get" action="<?= e(url('salesmen/goods-issues')) ?>">
    <input type="hidden" name="r" value="salesmen/goods-issues">
    <select name="salesman_id" class="f" onchange="this.form.submit()">
      <option value=""><?= __('All Salesmen') ?></option>
      <?php foreach ($salesmen as $s): ?>
        <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === ($filters['salesman_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['code'] . ' — ' . $s['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input class="f" type="date" name="from" value="<?= e($filters['from'] ?? '') ?>" placeholder="<?= __('From') ?>">
    <input class="f" type="date" name="to" value="<?= e($filters['to'] ?? '') ?>" placeholder="<?= __('To') ?>">
    <button class="btn btn-outline btn-sm"><?= __('Filter') ?></button>
  </form>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Invoice No') ?></th><th><?= __('Date') ?></th><th><?= __('Salesman') ?></th>
      <th class="num"><?= __('Original Amount') ?></th><th class="num"><?= __('Expenses') ?></th>
      <th class="num"><?= __('Payments') ?></th><th class="num"><?= __('Returns') ?></th>
      <th class="num"><?= __('Outstanding') ?></th><th><?= __('Status') ?></th><th><?= __('Actions') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($invoices as $inv):
      $rem = round((float)$inv['total_payable'] - (float)$inv['expense_amount'] - (float)$inv['paid_amount'] - (float)$inv['return_amount'], 2);
    ?>
      <tr>
        <td class="mono"><strong><?= e($inv['issue_no']) ?></strong></td>
        <td><?= date_display($inv['date']) ?></td>
        <td><?= e($inv['salesman_code'] . ' — ' . $inv['salesman_name']) ?></td>
        <td class="num"><?= money($inv['total_payable']) ?></td>
        <td class="num"><?= money($inv['expense_amount']) ?></td>
        <td class="num"><?= money($inv['paid_amount']) ?></td>
        <td class="num"><?= money($inv['return_amount']) ?></td>
        <td class="num"><strong style="color:<?= $rem > 0.009 ? '#8f1d13' : '#0a4d29' ?>"><?= money(max(0, $rem)) ?></strong></td>
        <td><span class="badge <?= $inv['status'] === 'posted' ? 'green' : 'amber' ?>"><?= strtoupper(e($inv['status'])) ?></span></td>
        <td><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$inv['salesman_id'] . '/issues/' . (int)$inv['id'] . '/view')) ?>"><?= __('View') ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$invoices): ?><tr><td colspan="10" class="muted"><?= __('No goods issue invoices found.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
