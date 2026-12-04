<?php
$title = __('Return Product');
$totGoodQty = 0.0; $totDamagedQty = 0.0; $totCredit = 0.0;
foreach ($returnItems as $ri) {
    if (($ri['return_condition'] ?? 'good') === 'damaged') $totDamagedQty += (float)$ri['qty'];
    else {
        $totGoodQty += (float)$ri['qty'];
        $totCredit += (float)$ri['line_payable'];
    }
}
?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'returns']); ?>

<div class="section-hero" style="display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap">
  <div>
    <h1><?= __('Return Product (Invoice-Wise Deduction)') ?></h1>
    <p><?= __('Every product returned by a salesman is linked to its original issue invoice and deducted at that exact invoice\'s issue rate.') ?></p>
  </div>
  <div class="no-print">
    <button class="btn btn-dark" type="button" onclick="window.print()">🖨 <?= __('Print Report') ?></button>
  </div>
</div>

<div class="panel no-print" style="margin-bottom:14px">
  <h2 style="margin-top:0"><?= __('Record New Return — Select Salesman') ?></h2>
  <p class="help" style="margin-top:0"><?= __('Tap a salesman to record a product return against a specific invoice at that invoice\'s rate.') ?></p>
  <?php $routeFor = function (int $id) { return 'salesmen/' . $id . '/account#goods-return'; }; $picker = 'salesmen/'; require __DIR__ . '/../partials/salesman_picker.php'; ?>
  <?php if (!$salesmen): ?><p class="muted"><?= __('No salesmen on file yet.') ?></p><?php endif; ?>
</div>

<form method="get" class="toolbar no-print" style="margin-bottom:12px">
  <input type="hidden" name="r" value="salesmen/returns">
  <select class="f" name="salesman_id" style="min-width:220px">
    <option value=""><?= __('All Salesmen') ?></option>
    <?php foreach ($salesmen as $s): ?>
      <option value="<?= (int)$s['id'] ?>" <?= (int)($filters['salesman_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
        <?= e($s['code'] . ' — ' . $s['name']) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <input type="date" class="f" name="from" value="<?= e($filters['from'] ?? '') ?>">
  <input type="date" class="f" name="to" value="<?= e($filters['to'] ?? '') ?>">
  <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('salesmen/returns')) ?>"><?= __('Reset') ?></a>
</form>

<div class="print-area">
  <div class="print-only" style="margin-bottom:12px">
    <?= partial('partials/doc_head', [
      'docTitle' => __('SALESMAN RETURN PRODUCT REPORT'),
      'docNo'    => (!empty($filters['from']) || !empty($filters['to'])) ? (($filters['from'] ?: 'Start') . ' → ' . ($filters['to'] ?: today())) : __('All Dates'),
      'docDate'  => date_display(today()),
    ]) ?>
  </div>

  <div class="stat-strip" style="margin-bottom:14px">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Accepted Return Qty (Packets)') ?></div><div class="sc-val"><?= qty($totGoodQty) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Damaged / Rejected Qty') ?></div><div class="sc-val"><?= qty($totDamagedQty) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Deducted From Invoices') ?></div><div class="sc-val" style="color:#1d6530"><?= money($totCredit) ?></div></div>
  </div>

  <div class="panel">
    <h2 style="margin-top:0"><?= __('Returned Products History') ?></h2>
    <?php if (!$returnItems): ?>
      <p class="muted"><?= __('No returned products match these filters.') ?></p>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr>
          <th><?= __('Return Date') ?></th>
          <th><?= __('Return No') ?></th>
          <th><?= __('Salesman') ?></th>
          <th><?= __('Original Invoice') ?></th>
          <th><?= __('Product') ?></th>
          <th class="num"><?= __('Returned Qty (Packets)') ?></th>
          <th class="num"><?= __('Invoice Rate') ?></th>
          <th class="num"><?= __('Deducted Amount') ?></th>
          <th><?= __('Condition') ?></th>
          <th><?= __('Notes') ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($returnItems as $ri): $isDamaged = ($ri['return_condition'] ?? 'good') === 'damaged'; ?>
          <tr>
            <td><?= date_display($ri['return_date']) ?></td>
            <td class="mono"><?= e($ri['return_no']) ?></td>
            <td><a href="<?= e(url('salesmen/' . (int)$ri['salesman_id'] . '/account')) ?>"><strong><?= e($ri['salesman_code']) ?></strong> <?= e($ri['salesman_name']) ?></a></td>
            <td>
              <?php if (!empty($ri['related_issue_id'])): ?>
                <a class="mono" href="<?= e(url('salesmen/' . (int)$ri['salesman_id'] . '/issues/' . (int)$ri['related_issue_id'] . '/view')) ?>" target="_blank"><?= e($ri['invoice_no']) ?></a>
                <?php if (!empty($ri['invoice_date'])): ?><br><span class="muted"><?= date_display($ri['invoice_date']) ?></span><?php endif; ?>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
            <td><strong><?= e($ri['sku'] ?? '') ?></strong> <?= e($ri['product_name'] ?? '—') ?></td>
            <td class="num"><?= qty($ri['qty']) ?></td>
            <td class="num"><?= money($ri['issue_rate']) ?></td>
            <td class="num" style="font-weight:800"><?= money($ri['line_payable']) ?></td>
            <td><span class="badge" style="background:<?= $isDamaged ? '#f8d7da' : '#d9f1df' ?>"><?= $isDamaged ? __('Damaged / Rejected') : __('Accepted / Saleable') ?></span></td>
            <td><?= e($ri['notes'] ?: '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr style="font-weight:800;background:#f7f7f7">
          <td colspan="5"><?= __('TOTAL (Accepted)') ?></td>
          <td class="num"><?= qty($totGoodQty) ?></td>
          <td></td>
          <td class="num"><?= money($totCredit) ?></td>
          <td colspan="2"></td>
        </tr></tfoot>
      </table></div>
    <?php endif; ?>
  </div>
</div>
