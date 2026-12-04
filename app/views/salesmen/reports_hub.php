<?php $title = __('Salesman Reports'); $secTab = 'reports'; require __DIR__ . '/../partials/salesmen_section_tabs.php'; ?>
<div class="panel">
  <h2><?= __('Salesman Reports') ?></h2>
  <p class="help"><?= __('Quick access to all salesman-related reports, statements, and analytics.') ?></p>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px;margin-top:14px">
    <a class="stat-chip" href="<?= e(url('salesmen/goods-issues')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Goods Issue Invoices') ?></div><div class="sc-sub"><?= __('All issued invoices with outstanding balances') ?></div></a>
    <a class="stat-chip" href="<?= e(url('salesmen/money-collection')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Money Collection') ?></div><div class="sc-sub"><?= __('Payment receipts from salesmen') ?></div></a>
    <a class="stat-chip" href="<?= e(url('salesmen/recovery')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Recovery Overview') ?></div><div class="sc-sub"><?= __('Invoice-wise recovery status per salesman') ?></div></a>
    <a class="stat-chip" href="<?= e(url('salesmen/expenses')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Salesman Expenses') ?></div><div class="sc-sub"><?= __('Expense history linked to invoices') ?></div></a>
    <a class="stat-chip" href="<?= e(url('salesmen/returns')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Goods Returns') ?></div><div class="sc-sub"><?= __('Returned products and credits') ?></div></a>
    <a class="stat-chip" href="<?= e(url('salesmen/collections')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Collection / Payments History') ?></div><div class="sc-sub"><?= __('Detailed payment entries') ?></div></a>
    <a class="stat-chip" href="<?= e(url('reports/salesman-stock')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Salesman Stock Report') ?></div><div class="sc-sub"><?= __('Current van stock per salesman') ?></div></a>
    <a class="stat-chip" href="<?= e(url('reports/daily-sales')) ?>" style="text-decoration:none"><div class="sc-lbl"><?= __('Daily Sales Report') ?></div><div class="sc-sub"><?= __('Date-wise sales summary') ?></div></a>
  </div>
</div>
<div class="panel mt">
  <h2><?= __('Salesman Summary') ?></h2>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('Code') ?></th><th><?= __('Salesman') ?></th><th><?= __('Area') ?></th><th class="num"><?= __('Total Invoiced') ?></th><th class="num"><?= __('Total Recovered') ?></th><th class="num"><?= __('Outstanding') ?></th></tr></thead>
    <tbody>
    <?php $grand = 0; foreach ($salesmenSummary as $s):
      $owed = round((float)($s['total_invoiced'] ?? 0) - (float)($s['total_recovered'] ?? 0), 2);
      $grand += max(0, $owed);
    ?>
    <tr>
      <td class="mono"><?= e($s['code']) ?></td>
      <td><strong><a href="<?= e(url('salesmen/' . (int)$s['id'] . '/account')) ?>"><?= e($s['name']) ?></a></strong></td>
      <td><?= e($s['area'] ?? '') ?></td>
      <td class="num"><?= money($s['total_invoiced'] ?? 0) ?></td>
      <td class="num"><?= money($s['total_recovered'] ?? 0) ?></td>
      <td class="num"><strong style="color:<?= $owed > 0.009 ? '#8f1d13' : '#0a4d29' ?>"><?= money(max(0, $owed)) ?></strong></td>
    </tr>
    <?php endforeach; ?>
    <tr style="background:#f7f7f7"><th colspan="5" style="text-align:right"><?= __('Grand Total Outstanding') ?></th><th class="num"><strong style="color:#8f1d13"><?= money($grand) ?></strong></th></tr>
    </tbody>
  </table></div>
</div>
