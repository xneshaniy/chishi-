<?php
$title = __('Money Collection');
$sumIssued = 0.0; $sumCash = 0.0; $sumBank = 0.0; $sumReturns = 0.0; $sumRemaining = 0.0;
foreach ($summary as $smRow) {
    $sumIssued    += (float)$smRow['total_issued'];
    $sumCash      += (float)$smRow['cash_received'];
    $sumBank      += (float)$smRow['bank_received'];
    $sumReturns   += (float)$smRow['returns_credit'];
    $sumRemaining += (float)$smRow['remaining'];
}
$sumCollected = $sumCash + $sumBank;
?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'money_collection']); ?>

<div class="section-hero" style="display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap">
  <div>
    <h1><?= __('Money Collection (Salesman Recovery)') ?></h1>
    <p><?= __('Complete record of salesman goods issued, partial cash/bank collections, bank accounts used, and remaining balance.') ?></p>
  </div>
  <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn btn-dark" type="button" onclick="window.print()">🖨 <?= __('Print Report') ?></button>
  </div>
</div>

<div class="print-area">
  <div class="print-only" style="margin-bottom:12px">
    <?= partial('partials/doc_head', [
      'docTitle' => __('MONEY COLLECTION REPORT'),
      'docNo'    => ($filters['from'] || $filters['to']) ? (($filters['from'] ?: 'Start') . ' → ' . ($filters['to'] ?: today())) : __('All Dates'),
      'docDate'  => date_display(today()),
    ]) ?>
  </div>

  <div class="stat-strip" style="margin-bottom:14px">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Goods Issued') ?></div><div class="sc-val"><?= money($sumIssued) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Cash Received') ?></div><div class="sc-val"><?= money($sumCash) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Bank Received') ?></div><div class="sc-val"><?= money($sumBank) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Collected') ?></div><div class="sc-val" style="color:var(--green)"><?= money($sumCollected) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Returns Credit') ?></div><div class="sc-val"><?= money($sumReturns) ?></div></div>
    <div class="stat-chip" style="border-color:<?= $sumRemaining > 0 ? '#f2b8b5' : '#cfe8d5' ?>">
      <div class="sc-lbl"><?= __('Remaining With Salesmen') ?></div>
      <div class="sc-val" style="color:<?= $sumRemaining > 0 ? '#8f1d13' : '#1d6530' ?>"><?= money(abs($sumRemaining)) ?></div>
    </div>
  </div>
</div>

<form method="get" class="toolbar no-print" style="margin-bottom:12px">
  <input type="hidden" name="r" value="salesmen/money-collection">
  <select class="f" name="salesman_id" style="min-width:220px">
    <option value=""><?= __('All Salesmen') ?></option>
    <?php foreach ($salesmen as $s): ?>
      <option value="<?= (int)$s['id'] ?>" <?= (int)$filters['salesman_id'] === (int)$s['id'] ? 'selected' : '' ?>>
        <?= e($s['code'] . ' — ' . $s['name']) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <input type="date" class="f" name="from" value="<?= e($filters['from']) ?>" title="<?= e(__('From date')) ?>">
  <input type="date" class="f" name="to" value="<?= e($filters['to']) ?>" title="<?= e(__('To date')) ?>">
  <select class="f" name="method" style="min-width:130px">
    <option value="all" <?= $filters['method'] === 'all' ? 'selected' : '' ?>><?= __('All Methods') ?></option>
    <option value="cash" <?= $filters['method'] === 'cash' ? 'selected' : '' ?>><?= __('Cash Only') ?></option>
    <option value="bank" <?= $filters['method'] === 'bank' ? 'selected' : '' ?>><?= __('Bank Only') ?></option>
    <option value="split" <?= $filters['method'] === 'split' ? 'selected' : '' ?>><?= __('Cash + Bank') ?></option>
  </select>
  <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('salesmen/money-collection')) ?>"><?= __('Reset') ?></a>
</form>

<?php if (Auth::can('salesmen.settle')): ?>
<?php partial('partials/approval_notice', ['noticeKey' => 'Payment approval notice']); ?>
<form method="post" action="<?= e(url('salesmen/money-collection')) ?>" class="panel no-print" style="margin-bottom:14px" id="mcPayForm">
  <?= csrf_field() ?>
  <input type="hidden" name="allocation_mode" value="auto">
  <input type="hidden" name="idem_key" value="<?= e($idemKey) ?>">
  <input type="hidden" name="total_amount" id="mcTotalHidden" value="0.00">
  <h2 style="margin-top:0"><?= __('Record Money Collection (Cash / Bank)') ?></h2>
  <div class="form-grid">
    <div>
      <label class="f"><?= __('Collection Date *') ?></label>
      <input class="f" type="date" name="date" value="<?= e(today()) ?>" required>
    </div>
    <div>
      <label class="f"><?= __('Salesman *') ?></label>
      <select class="f" name="salesman_id" id="mcSalesman" required>
        <option value=""><?= __('— Select Salesman —') ?></option>
        <?php foreach ($salesmen as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= (int)$filters['salesman_id'] === (int)$s['id'] ? 'selected' : '' ?>>
            <?= e($s['code'] . ' — ' . $s['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Goods Issue Invoice (optional)') ?></label>
      <select class="f" name="invoice_id" id="mcInvoice">
        <option value=""><?= __('— Auto (oldest outstanding first) —') ?></option>
        <?php foreach ($invoices ?? [] as $inv):
          $iRem = round(max(0, (float)$inv['total_payable'] - (float)$inv['paid_amount'] - (float)$inv['return_amount'] - (float)($inv['expense_amount'] ?? 0)), 2);
          if ($iRem <= 0.009) continue;
        ?>
          <option value="<?= (int)$inv['id'] ?>" data-sm="<?= (int)$inv['salesman_id'] ?>">
            <?= e($inv['issue_no'] . ' — ' . date_display($inv['date']) . ' — Rem: Rs ' . number_format($iRem, 2)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Cash Amount (Rs)') ?></label>
      <input class="f" type="number" step="0.01" min="0" name="cash_amount" id="mcCash" value="0.00">
    </div>
    <div>
      <label class="f"><?= __('Cash Account (Cash-in-Hand)') ?></label>
      <select class="f" name="cash_account_id">
        <?php foreach ($cashAccounts as $a): ?>
          <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Bank Amount (Rs)') ?></label>
      <input class="f" type="number" step="0.01" min="0" name="bank_amount" id="mcBank" value="0.00">
    </div>
    <div>
      <label class="f"><?= __('Bank Account') ?></label>
      <select class="f" name="bank_account_id" id="mcBankAcct">
        <option value=""><?= __('— not used —') ?></option>
        <?php foreach ($bankAccounts as $a): ?>
          <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Bank Transaction Reference') ?></label>
      <input class="f" name="bank_reference" id="mcBankRef" placeholder="<?= e(__('e.g. TRX-000123')) ?>">
    </div>
    <div>
      <label class="f"><?= __('Total Collected (auto)') ?></label>
      <input class="f" id="mcTotalText" value="Rs 0.00" readonly style="font-weight:800">
    </div>
    <div class="span-2">
      <label class="f"><?= __('Notes') ?></label>
      <input class="f" name="notes" placeholder="<?= e(__('e.g. partial payment against today\'s invoice')) ?>">
    </div>
    <div class="span-2">
      <button class="btn btn-primary btn-xl" type="submit"><?= __('Save Money Collection') ?></button>
    </div>
  </div>
</form>
<script>
(function () {
  var cash = document.getElementById('mcCash'), bank = document.getElementById('mcBank');
  var totT = document.getElementById('mcTotalText'), totH = document.getElementById('mcTotalHidden');
  var bAcct = document.getElementById('mcBankAcct'), bRef = document.getElementById('mcBankRef');
  function sync() {
    var c = Math.round((parseFloat(cash.value || '0') || 0) * 100) / 100;
    var b = Math.round((parseFloat(bank.value || '0') || 0) * 100) / 100;
    var t = Math.round((c + b) * 100) / 100;
    totT.value = 'Rs ' + t.toFixed(2);
    totH.value = t.toFixed(2);
    if (bAcct) bAcct.required = b > 0;
    if (bRef) bRef.required = b > 0;
  }
  if (cash) cash.addEventListener('input', sync);
  if (bank) bank.addEventListener('input', sync);
  sync();
})();
</script>
<?php endif; ?>

<div class="print-area">
  <div class="panel" style="margin-bottom:14px">
    <h2 style="margin-top:0"><?= __('Salesman-Wise Recovery Summary') ?></h2>
    <?php if (!$summary): ?>
      <p class="muted"><?= __('No salesmen found.') ?></p>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr>
          <th><?= __('Salesman') ?></th>
          <th><?= __('Area') ?></th>
          <th class="num"><?= __('Total Issued') ?></th>
          <th class="num"><?= __('Cash Received') ?></th>
          <th class="num"><?= __('Bank Received') ?></th>
          <th class="num"><?= __('Total Collected') ?></th>
          <th class="num"><?= __('Returns Credit') ?></th>
          <th class="num"><?= __('Remaining Balance') ?></th>
          <th class="no-print"><?= __('Actions') ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($summary as $smRow):
            $collected = round((float)$smRow['cash_received'] + (float)$smRow['bank_received'], 2);
            $rem = (float)$smRow['remaining'];
          ?>
          <tr>
            <td><a href="<?= e(url('salesmen/' . (int)$smRow['id'] . '/account')) ?>"><strong><?= e($smRow['code']) ?></strong> — <?= e($smRow['name']) ?></a></td>
            <td><?= e($smRow['area'] ?: '—') ?></td>
            <td class="num"><?= money($smRow['total_issued']) ?></td>
            <td class="num"><?= money($smRow['cash_received']) ?></td>
            <td class="num"><?= money($smRow['bank_received']) ?></td>
            <td class="num" style="font-weight:700;color:#1d6530"><?= money($collected) ?></td>
            <td class="num"><?= money($smRow['returns_credit']) ?></td>
            <td class="num" style="font-weight:800;color:<?= $rem > 0.01 ? '#8f1d13' : '#1d6530' ?>"><?= money($rem) ?></td>
            <td class="no-print" style="white-space:nowrap">
              <a class="btn btn-primary btn-sm" href="<?= e(url('salesmen/' . (int)$smRow['id'] . '/account#money-collection')) ?>">+ <?= __('Collect') ?></a>
              <a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$smRow['id'] . '/recovery')) ?>"><?= __('History') ?></a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr style="font-weight:800;background:#f7f7f7">
          <td colspan="2"><?= __('TOTAL') ?></td>
          <td class="num"><?= money($sumIssued) ?></td>
          <td class="num"><?= money($sumCash) ?></td>
          <td class="num"><?= money($sumBank) ?></td>
          <td class="num"><?= money($sumCollected) ?></td>
          <td class="num"><?= money($sumReturns) ?></td>
          <td class="num"><?= money($sumRemaining) ?></td>
          <td class="no-print"></td>
        </tr></tfoot>
      </table></div>
    <?php endif; ?>
  </div>

  <div class="panel" style="margin-bottom:14px">
    <h2 style="margin-top:0"><?= __('Invoice-Wise Recovery Status') ?></h2>
    <?php if (empty($invoices)): ?>
      <p class="muted"><?= __('No issued invoices match these filters.') ?></p>
    <?php else: ?>
      <?php
        $sumInvTotal = 0.0; $sumInvExp = 0.0; $sumInvPaid = 0.0; $sumInvRet = 0.0; $sumInvRem = 0.0;
      ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr>
          <th><?= __('Issue Date') ?></th>
          <th><?= __('Invoice No') ?></th>
          <th><?= __('Salesman') ?></th>
          <th class="num"><?= __('Invoice Amount') ?></th>
          <th class="num"><?= __('Approved Expenses') ?></th>
          <th class="num"><?= __('Paid (Cash/Bank)') ?></th>
          <th class="num"><?= __('Returns Deducted') ?></th>
          <th class="num"><?= __('Remaining on Invoice') ?></th>
          <th class="no-print"><?= __('Actions') ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($invoices as $inv):
            $invTot = (float)$inv['total_payable'];
            $invExp = (float)($inv['expense_amount'] ?? 0);
            $invPaid = (float)$inv['paid_amount'];
            $invRet = (float)$inv['return_amount'];
            $invRem = round(max(0, $invTot - $invExp - $invPaid - $invRet), 2);
            $saleInvId = (int)($inv['invoice_id'] ?? 0);
            $sumInvTotal = round($sumInvTotal + $invTot, 2);
            $sumInvExp = round($sumInvExp + $invExp, 2);
            $sumInvPaid = round($sumInvPaid + $invPaid, 2);
            $sumInvRet = round($sumInvRet + $invRet, 2);
            $sumInvRem = round($sumInvRem + $invRem, 2);
          ?>
          <tr>
            <td><?= date_display($inv['date']) ?></td>
            <td class="mono"><a href="<?= e($saleInvId > 0 ? url('sales/invoices/' . $saleInvId) : url('salesmen/' . (int)$inv['salesman_id'] . '/issues/' . (int)$inv['id'] . '/view')) ?>" target="_blank"><?= e($inv['issue_no']) ?></a></td>
            <td><a href="<?= e(url('salesmen/' . (int)$inv['salesman_id'] . '/account')) ?>"><strong><?= e($inv['salesman_code']) ?></strong> <?= e($inv['salesman_name']) ?></a></td>
            <td class="num"><?= money($invTot) ?></td>
            <td class="num"><?= money($invExp) ?></td>
            <td class="num" style="color:#1d6530"><?= money($invPaid) ?></td>
            <td class="num"><?= money($invRet) ?></td>
            <td class="num" style="font-weight:800;color:<?= $invRem > 0.01 ? '#8f1d13' : '#1d6530' ?>"><?= money($invRem) ?></td>
            <td class="no-print" style="white-space:nowrap">
              <?php if ($invRem > 0.009 && $saleInvId > 0): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('sales/invoices/' . $saleInvId . '#collect')) ?>">+ <?= __('Collect') ?></a>
              <?php elseif ($invRem > 0.009): ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$inv['salesman_id'] . '/account#money-collection')) ?>">+ <?= __('Collect') ?></a>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr style="font-weight:800;background:#f7f7f7">
          <td colspan="3"><?= __('TOTAL') ?></td>
          <td class="num"><?= money($sumInvTotal) ?></td>
          <td class="num"><?= money($sumInvExp) ?></td>
          <td class="num"><?= money($sumInvPaid) ?></td>
          <td class="num"><?= money($sumInvRet) ?></td>
          <td class="num"><?= money($sumInvRem) ?></td>
          <td class="no-print"></td>
        </tr></tfoot>
      </table></div>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2 style="margin-top:0"><?= __('Detailed Collection Entries (Date, Cash / Bank Account & Invoice)') ?></h2>
    <?php if (!$payments): ?>
      <p class="muted"><?= __('No money collection entries match these filters.') ?></p>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr>
          <th><?= __('Collection Date') ?></th>
          <th><?= __('Receipt No') ?></th>
          <th><?= __('Salesman') ?></th>
          <th><?= __('Method') ?></th>
          <th class="num"><?= __('Cash Amount') ?></th>
          <th class="num"><?= __('Bank Amount') ?></th>
          <th><?= __('Bank / Cash Account') ?></th>
          <th><?= __('Invoices Covered') ?></th>
          <th class="num"><?= __('Total Paid') ?></th>
          <th class="num"><?= __('Salesman Remaining') ?></th>
          <th><?= __('Notes') ?></th>
          <th class="no-print"><?= __('Print') ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($payments as $p):
            $pid = (int)$p['id'];
            $smId = (int)$p['salesman_id'];
            $allocs = $allocMap[$pid] ?? [];
            $acctParts = [];
            if ((float)$p['cash_amount'] > 0) $acctParts[] = __('Cash') . ': ' . ($p['cash_account'] ?: 'Cash-in-Hand');
            if ((float)$p['bank_amount'] > 0) {
                $bLabel = __('Bank') . ': ' . ($p['bank_account'] ?: 'Bank');
                if (!empty($p['bank_reference'])) $bLabel .= ' (Ref: ' . $p['bank_reference'] . ')';
                $acctParts[] = $bLabel;
            }
          ?>
          <tr>
            <td><?= date_display($p['date']) ?></td>
            <td class="mono"><?= e($p['receipt_no'] ?: ('SP-' . $pid)) ?></td>
            <td><a href="<?= e(url('salesmen/' . $smId . '/account')) ?>"><strong><?= e($p['salesman_code']) ?></strong> <?= e($p['salesman_name']) ?></a></td>
            <td><span class="badge"><?= e(strtoupper($p['payment_method'] ?? 'cash')) ?></span></td>
            <td class="num"><?= money($p['cash_amount']) ?></td>
            <td class="num"><?= money($p['bank_amount']) ?></td>
            <td><?= e(implode(' | ', $acctParts) ?: '—') ?></td>
            <td>
              <?php if (!$allocs): ?>
                <span class="muted"><?= __('On account / general recovery') ?></span>
              <?php else: ?>
                <?php foreach ($allocs as $al): ?>
                  <div>
                    <a class="mono" href="<?= e(url('salesmen/' . $smId . '/issues/' . (int)$al['issue_id'] . '/view')) ?>" target="_blank"><?= e($al['issue_no']) ?></a>
                    <span class="muted">(<?= date_display($al['issue_date']) ?>)</span>:
                    <strong><?= money($al['amount']) ?></strong>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </td>
            <td class="num" style="font-weight:800"><?= money($p['total_amount'] ?? ((float)$p['cash_amount'] + (float)$p['bank_amount'])) ?></td>
            <td class="num" style="font-weight:700;color:<?= ($remBySm[$smId] ?? 0) > 0.01 ? '#8f1d13' : '#1d6530' ?>"><?= money($remBySm[$smId] ?? 0) ?></td>
            <td><?= e($p['notes'] ?: '—') ?></td>
            <td class="no-print"><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . $smId . '/payments/' . $pid . '/print')) ?>" target="_blank">🖨 <?= __('Receipt') ?></a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </div>
</div>
