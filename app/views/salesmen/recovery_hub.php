<?php $title = __('Recovery'); $secTab = 'recovery'; require __DIR__ . '/../partials/salesmen_section_tabs.php'; ?>
<div class="panel">
  <h2><?= __('Salesman Recovery Overview') ?></h2>
  <p class="help"><?= __('Select a salesman to view their invoice-wise recovery details and remaining balances.') ?></p>
  <form class="filter-bar" method="get" action="<?= e(url('salesmen/recovery')) ?>">
    <input type="hidden" name="r" value="salesmen/recovery">
    <select name="salesman_id" class="f" onchange="this.form.submit()">
      <option value=""><?= __('— Select Salesman —') ?></option>
      <?php foreach ($salesmen as $s): ?>
        <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === ($filters['salesman_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['code'] . ' — ' . $s['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
</div>
<?php if (!empty($selectedSm)): ?>
<div class="stat-strip" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin:12px 0">
  <div class="stat-chip"><div class="sc-lbl"><?= __('Total Invoiced') ?></div><div class="sc-val"><?= money($recoveryData['total_invoiced'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Cash Received') ?></div><div class="sc-val"><?= money($recoveryData['cash_received'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Bank Received') ?></div><div class="sc-val"><?= money($recoveryData['bank_received'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Return Credits') ?></div><div class="sc-val"><?= money($recoveryData['return_credit'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Linked Expenses') ?></div><div class="sc-val"><?= money($recoveryData['total_linked_expenses'] ?? 0) ?></div></div>
  <div class="stat-chip" style="border-color:#fcc"><div class="sc-lbl"><?= __('Outstanding') ?></div><div class="sc-val" style="color:#8f1d13"><?= money($recoveryData['outstanding'] ?? 0) ?></div></div>
</div>
<div class="panel mt">
  <h2><?= __('Invoice-Wise Recovery for') ?> <?= e($selectedSm['name']) ?></h2>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('Invoice No') ?></th><th><?= __('Date') ?></th><th class="num"><?= __('Original Amount') ?></th><th class="num"><?= __('Expenses') ?></th><th class="num"><?= __('Payments') ?></th><th class="num"><?= __('Returns') ?></th><th class="num"><?= __('Remaining') ?></th><th><?= __('Actions') ?></th></tr></thead>
    <tbody>
    <?php foreach ($recoveryData['invoices'] ?? [] as $inv): ?>
    <tr>
      <td class="mono"><strong><?= e($inv['issue_no']) ?></strong></td>
      <td><?= date_display($inv['date']) ?></td>
      <td class="num"><?= money($inv['amount']) ?></td>
      <td class="num"><?= money($inv['expenses'] ?? 0) ?></td>
      <td class="num"><?= money($inv['paid']) ?></td>
      <td class="num"><?= money($inv['returned']) ?></td>
      <td class="num"><strong style="color:<?= (float)$inv['remaining'] > 0.009 ? '#8f1d13' : '#0a4d29' ?>"><?= money(max(0, (float)$inv['remaining'])) ?></strong></td>
      <td><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$selectedSm['id'] . '/issues/' . (int)$inv['id'] . '/view')) ?>"><?= __('Statement') ?></a></td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($recoveryData['invoices'])): ?><tr><td colspan="8" class="muted"><?= __('No invoices found.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <div class="btn-group mt">
    <a class="btn btn-primary" href="<?= e(url('salesmen/' . (int)$selectedSm['id'] . '/recovery')) ?>"><?= __('Open Full Recovery / Payment Form') ?></a>
  </div>
</div>
<?php endif; ?>
<?php if (empty($selectedSm)): ?>
<div class="panel mt">
  <h2><?= __('All Salesman Balances') ?></h2>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('Code') ?></th><th><?= __('Salesman') ?></th><th><?= __('Area') ?></th><th class="num"><?= __('Total Invoiced') ?></th><th class="num"><?= __('Total Recovered') ?></th><th class="num"><?= __('Outstanding') ?></th><th><?= __('Actions') ?></th></tr></thead>
    <tbody>
    <?php foreach ($allSalesmen as $s):
      $owed = round((float)($s['total_invoiced'] ?? 0) - (float)($s['total_recovered'] ?? 0), 2);
    ?>
    <tr>
      <td class="mono"><?= e($s['code']) ?></td><td><strong><?= e($s['name']) ?></strong></td><td><?= e($s['area'] ?? '') ?></td>
      <td class="num"><?= money($s['total_invoiced'] ?? 0) ?></td><td class="num"><?= money($s['total_recovered'] ?? 0) ?></td>
      <td class="num"><strong style="color:<?= $owed > 0.009 ? '#8f1d13' : '#0a4d29' ?>"><?= money(max(0, $owed)) ?></strong></td>
      <td><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/recovery', ['salesman_id' => (int)$s['id']])) ?>"><?= __('Details') ?></a></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
