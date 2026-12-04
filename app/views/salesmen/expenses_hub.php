<?php
$title = __('Salesman Expenses Management');
$secTab = 'expenses';
require __DIR__ . '/../partials/salesmen_section_tabs.php';

$dateRangeLabel = ($filters['from'] !== '' || $filters['to'] !== '')
    ? (($filters['from'] !== '' ? $filters['from'] : '…') . ' → ' . ($filters['to'] !== '' ? $filters['to'] : '…'))
    : __('All Dates');
$todayParams = array_filter([
    'salesman_id' => $filters['salesman_id'] ?? 0,
    'invoice_no'  => $filters['invoice_no'] ?? '',
    'from'        => today(),
    'to'          => today(),
], fn($v) => $v !== '' && $v !== 0);
$allParams = array_filter([
    'salesman_id' => $filters['salesman_id'] ?? 0,
    'invoice_no'  => $filters['invoice_no'] ?? '',
], fn($v) => $v !== '' && $v !== 0);
?>
<div class="panel">
  <h2><?= __('Salesman Expenses Management') ?></h2>
  <p class="help"><?= __('Every expense is saved against the selected invoice and salesman. Only approved expenses deduct from that invoice\'s remaining payable balance.') ?></p>
  <form class="filter-bar" method="get" action="<?= e(url('salesmen/expenses')) ?>">
    <input type="hidden" name="r" value="salesmen/expenses">
    <select name="salesman_id" class="f" onchange="this.form.submit()">
      <option value=""><?= __('All Salesmen') ?></option>
      <?php foreach ($salesmen as $s): ?>
        <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === (int)($filters['salesman_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['code'] . ' — ' . $s['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input class="f" type="text" name="invoice_no" value="<?= e($filters['invoice_no'] ?? '') ?>" placeholder="<?= e(__('Invoice Number')) ?>" aria-label="<?= e(__('Invoice Number')) ?>">
    <input class="f" type="date" name="from" value="<?= e($filters['from'] ?? '') ?>" aria-label="<?= e(__('From')) ?>">
    <input class="f" type="date" name="to" value="<?= e($filters['to'] ?? '') ?>" aria-label="<?= e(__('To')) ?>">
    <button class="btn btn-outline btn-sm"><?= __('Filter') ?></button>
    <a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/expenses', $todayParams)) ?>"><?= __('Today') ?></a>
    <a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/expenses', $allParams)) ?>"><?= __('All Dates') ?></a>
  </form>
</div>

<div class="stat-strip" style="margin:14px 0">
  <div class="stat-chip">
    <div class="sc-lbl"><?= __('Daily Goods Issued') ?></div>
    <div class="sc-val"><?= money($dailySummary['issued']) ?></div>
    <div class="sc-sub"><?= (int)$dailySummary['invoice_count'] ?> <?= __('Invoices') ?> · <?= e($dateRangeLabel) ?></div>
  </div>
  <div class="stat-chip">
    <div class="sc-lbl"><?= __('Daily Expenses') ?></div>
    <div class="sc-val"><?= money($dailySummary['expenses']) ?></div>
    <div class="sc-sub"><?= e($dateRangeLabel) ?></div>
  </div>
  <div class="stat-chip" style="border-color:<?= $dailySummary['remaining'] > 0.009 ? '#f0c9b0' : '#cfe8d5' ?>">
    <div class="sc-lbl"><?= __('Remaining Amount') ?></div>
    <div class="sc-val" style="color:<?= $dailySummary['remaining'] > 0.009 ? '#8f1d13' : '#1d6530' ?>"><?= money($dailySummary['remaining']) ?></div>
    <div class="sc-sub"><?= __('After expenses, collections and returns') ?></div>
  </div>
</div>

<div class="panel mt">
  <h2 style="margin-top:0"><?= __('Invoice Details') ?></h2>
  <p class="help"><?= __('New product issue invoices appear here automatically with their salesman, products, quantities and total amount.') ?></p>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Invoice Number') ?></th>
      <th><?= __('Salesman Name') ?></th>
      <th><?= __('Invoice Date') ?></th>
      <th><?= __('Products Issued') ?></th>
      <th><?= __('Product Quantities') ?></th>
      <th class="num"><?= __('Total Invoice Amount') ?></th>
      <th class="num"><?= __('Approved Expenses') ?></th>
      <th class="num"><?= __('Paid (Cash/Bank)') ?></th>
      <th class="num"><?= __('Returns Deducted') ?></th>
      <th class="num"><?= __('Remaining Amount') ?></th>
      <th class="no-print"><?= __('Actions') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($invoices as $inv):
      $expenseParams = array_filter([
          'salesman_id' => (int)$inv['salesman_id'],
          'issue_id'    => (int)$inv['id'],
          'invoice_no'  => $filters['invoice_no'] ?? '',
          'from'        => $filters['from'] ?? '',
          'to'          => $filters['to'] ?? '',
      ], fn($v) => $v !== '' && $v !== 0);
      $settled = (float)$inv['remaining'] <= 0.009;
    ?>
      <tr>
        <td class="mono">
          <strong><?= e($inv['invoice_no']) ?></strong>
          <?php if (!empty($inv['issue_no']) && $inv['issue_no'] !== $inv['invoice_no']): ?>
            <div class="muted" style="font-size:11px"><?= e(__('Issue No')) ?>: <?= e($inv['issue_no']) ?></div>
          <?php endif; ?>
          <?php if (!empty($inv['customer_name'])): ?><div class="muted" style="font-size:11px"><?= e($inv['customer_name']) ?></div><?php endif; ?>
        </td>
        <td><?= e($inv['salesman_code'] . ' — ' . $inv['salesman_name']) ?></td>
        <td><?= date_display($inv['date']) ?></td>
        <td>
          <?php if (!empty($inv['products'])): ?>
            <?php foreach ($inv['products'] as $product): ?><div><?= e($product) ?></div><?php endforeach; ?>
          <?php else: ?>—<?php endif; ?>
        </td>
        <td>
          <?php if (!empty($inv['quantities'])): ?>
            <?php foreach ($inv['quantities'] as $qty): ?><div><?= e($qty) ?></div><?php endforeach; ?>
          <?php else: ?>—<?php endif; ?>
        </td>
        <td class="num"><strong><?= money($inv['amount']) ?></strong></td>
        <td class="num"><?= money($inv['expenses']) ?></td>
        <td class="num"><?= money($inv['paid']) ?></td>
        <td class="num"><?= money($inv['returned']) ?></td>
        <td class="num" style="font-weight:800;color:<?= $settled ? '#0a4d29' : '#8f1d13' ?>"><?= money(max(0, (float)$inv['remaining'])) ?></td>
        <td class="no-print" style="white-space:nowrap">
          <?php if ($settled): ?>
            <button class="btn btn-outline btn-sm" type="button" disabled title="<?= e(__('Settled')) ?>">+ <?= __('Add Expense') ?></button>
          <?php else: ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('salesmen/expenses', $expenseParams) . '#hubExpenseForm') ?>">+ <?= __('Add Expense') ?></a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$invoices): ?><tr><td colspan="11" class="muted"><?= __('No invoices found.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<?php if (!empty($selectedSm)): ?>
<div class="panel mt">
  <h2 style="margin-top:0"><?= __('Add Expense for') ?> <?= e($selectedSm['name']) ?></h2>
  <form method="post" enctype="multipart/form-data" class="simple-form" style="max-width:980px" id="hubExpenseForm">
    <?= csrf_field() ?>
    <input type="hidden" name="salesman_id" value="<?= (int)$selectedSm['id'] ?>">
    <div class="big-fields">
      <div class="span-4">
        <label><?= __('Select Goods Issue Invoice *') ?></label>
        <select class="f" name="salesman_issue_id" id="hubInvId" required>
          <option value=""><?= __('— select eligible invoice —') ?></option>
          <?php foreach ($eligibleInvoices as $inv): ?>
            <option value="<?= (int)$inv['id'] ?>"
              data-orig="<?= e(number_format((float)$inv['amount'], 2, '.', '')) ?>"
              data-exp="<?= e(number_format((float)$inv['expenses'], 2, '.', '')) ?>"
              data-paid="<?= e(number_format((float)$inv['paid'], 2, '.', '')) ?>"
              data-ret="<?= e(number_format((float)$inv['returned'], 2, '.', '')) ?>"
              data-rem="<?= e(number_format((float)$inv['remaining'], 2, '.', '')) ?>"
              data-invoice-no="<?= e($inv['invoice_no']) ?>"
              data-products="<?= e(implode(', ', $inv['products'])) ?>"
              data-qty="<?= e(implode(', ', $inv['quantities'])) ?>"
              <?= (int)($preselectIssueId ?? 0) === (int)$inv['id'] ? 'selected' : '' ?>>
              <?= e($inv['invoice_no'] . ' — ' . date_display($inv['date']) . ' — Original: Rs ' . number_format((float)$inv['amount'], 2) . ' — Remaining: Rs ' . number_format((float)$inv['remaining'], 2)) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (empty($eligibleInvoices)): ?><p class="help" style="color:#8f1d13;margin-top:4px"><?= __('No eligible Goods Issue Invoices with an outstanding balance found for this salesman.') ?></p><?php endif; ?>
      </div>
      <div class="span-4" id="hubInvSummary" style="display:none;background:#f8fafc;border:1px solid #d0d7de;border-radius:8px;padding:10px 12px;font-size:12.5px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px">
          <div><span class="muted"><?= __('Invoice Number') ?>:</span><br><strong id="hubInvNo"></strong></div>
          <div><span class="muted"><?= __('Products Issued') ?>:</span><br><strong id="hubProducts"></strong></div>
          <div><span class="muted"><?= __('Product Quantities') ?>:</span><br><strong id="hubQty"></strong></div>
          <div><span class="muted"><?= __('Original Invoice') ?>:</span><br><strong id="hubOrig">Rs 0.00</strong></div>
          <div><span class="muted"><?= __('Approved Expenses') ?>:</span><br><strong id="hubExp">Rs 0.00</strong></div>
          <div><span class="muted"><?= __('Payments Allocated') ?>:</span><br><strong id="hubPaid">Rs 0.00</strong></div>
          <div><span class="muted"><?= __('Return Credits') ?>:</span><br><strong id="hubRet">Rs 0.00</strong></div>
          <div><span class="muted"><?= __('Current Outstanding') ?>:</span><br><strong id="hubRem" style="color:#8f1d13">Rs 0.00</strong></div>
          <div><span class="muted"><?= __('New Expense') ?>:</span><br><strong id="hubNew">Rs 0.00</strong></div>
          <div><span class="muted"><?= __('After This Expense') ?>:</span><br><strong id="hubAfter" style="color:#0a4d29">Rs 0.00</strong></div>
        </div>
        <div id="hubWarn" style="color:#8f1d13;font-weight:700;margin-top:6px;display:none"></div>
      </div>
      <div class="big-field"><label><?= __('Expense Date') ?></label><input class="f" name="date" type="date" value="<?= e(today()) ?>" required></div>
      <div class="big-field"><label><?= __('Category *') ?></label><select class="f" name="expense_type" required>
        <option value="food"><?= __('Food & Meals') ?></option>
        <option value="vehicle"><?= __('Vehicle Petrol / Diesel') ?></option>
        <option value="challan"><?= __('Vehicle Challan / Traffic Fine') ?></option>
        <option value="maintenance"><?= __('Vehicle Maintenance') ?></option>
        <option value="transport"><?= __('Transport') ?></option>
        <option value="other"><?= __('Other Expenses') ?></option>
      </select></div>
      <div class="big-field"><label><?= __('Amount (Rs) *') ?></label><input class="f" name="amount" id="hubAmount" type="number" step="0.01" min="0.01" required placeholder="500"></div>
      <div class="big-field"><label><?= __('Paid By') ?></label><select class="f" name="paid_from" id="hubPaidFrom" required>
        <option value="company"><?= __('Company pays (cash / bank)') ?></option>
        <option value="collection"><?= __('Salesman pays from collection') ?></option>
      </select></div>
      <div class="big-field" id="hubAccountWrap"><label><?= __('Company Payment Source') ?></label><select class="f" name="account_id" id="hubAccountId" required>
        <option value=""><?= __('— select —') ?></option>
        <?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?> (<?= strtoupper(e($a['type'])) ?>)</option><?php endforeach; ?>
      </select></div>
      <div class="big-field" id="hubPaymentTypeWrap"><label><?= __('Payment') ?></label><select class="f" name="payment_type"><option value="cash"><?= __('Cash') ?></option><option value="bank"><?= __('Bank') ?></option></select></div>
      <div class="span-4"><label><?= __('Expense Description *') ?></label><input class="f" name="description" required placeholder="<?= e(__('e.g. diesel for Rickshaw LEA-1234')) ?>"></div>
      <div class="span-4"><label><?= __('Receipt / Proof (optional)') ?></label><input class="f" type="file" name="receipt" accept="image/*,application/pdf"></div>
      <div class="span-4"><label><?= __('Notes') ?></label><input class="f" name="notes" placeholder="<?= e(__('optional')) ?>"></div>
    </div>
    <button class="btn btn-primary btn-xl mt" type="submit" id="hubSubmitBtn" <?= empty($eligibleInvoices) ? 'disabled' : '' ?>><?= __('Save Expense') ?></button>
  </form>
</div>
<?php endif; ?>

<div class="panel mt">
  <h2 style="margin-top:0"><?= __('Expense History') ?></h2>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Date') ?></th>
      <th><?= __('Salesman') ?></th>
      <th><?= __('Invoice Number') ?></th>
      <th><?= __('Category') ?></th>
      <th><?= __('Description') ?></th>
      <th><?= __('Paid By') ?></th>
      <th class="num"><?= __('Amount') ?></th>
      <th><?= __('Proof') ?></th>
      <th><?= __('Status') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($expenses as $e):
      $catMap = ['food'=>__('Food & Meals'),'vehicle'=>__('Vehicle Petrol / Diesel'),'challan'=>__('Vehicle Challan / Traffic Fine'),'maintenance'=>__('Vehicle Maintenance'),'transport'=>__('Transport'),'diesel'=>__('Vehicle Petrol / Diesel'),'hotel'=>__('Food & Meals'),'repair'=>__('Vehicle Maintenance')];
      $catDisplay = $catMap[$e['expense_type']] ?? __('Other Expenses');
      $fromCollection = (($e['paid_from'] ?? 'company') === 'collection');
    ?>
    <tr>
      <td><?= date_display($e['date']) ?></td>
      <td><?= e(($e['salesman_code'] ?? '') . ' — ' . ($e['salesman_name'] ?? '')) ?></td>
      <td class="mono">
        <?php if (!empty($e['salesman_issue_id']) && !empty($e['issue_no'])): ?>
          <a href="<?= e(url('salesmen/' . (int)$e['salesman_id'] . '/issues/' . (int)$e['salesman_issue_id'] . '/view')) ?>"><?= e($e['sales_invoice_no'] ?: $e['issue_no']) ?></a>
          <?php if (!empty($e['sales_invoice_no'])): ?><div class="muted" style="font-size:11px"><?= e($e['issue_no']) ?></div><?php endif; ?>
        <?php else: ?>—<?php endif; ?>
      </td>
      <td><?= e($catDisplay) ?></td>
      <td><?= e($e['description']) ?></td>
      <td><span class="badge <?= $fromCollection ? 'amber' : 'gray' ?>"><?= $fromCollection ? e(__('Salesman')) : e(__('Company')) ?></span></td>
      <td class="num"><?= money($e['amount']) ?></td>
      <td><?= !empty($e['attachment']) ? '📎' : '—' ?></td>
      <td><span class="badge <?= $e['status'] === 'posted' ? 'green' : ($e['status'] === 'pending' ? 'amber' : 'gray') ?>"><?= e(strtoupper($e['status'])) ?></span></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$expenses): ?><tr><td colspan="9" class="muted"><?= __('No expenses found.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<script>
(function () {
  var paidFrom = document.getElementById('hubPaidFrom'), accountId = document.getElementById('hubAccountId');
  var accountWrap = document.getElementById('hubAccountWrap'), paymentTypeWrap = document.getElementById('hubPaymentTypeWrap');
  function syncPaid() { if (!paidFrom) return; var c = paidFrom.value === 'collection'; if (accountId) { accountId.disabled = c; accountId.required = !c; } if (accountWrap) accountWrap.style.display = c ? 'none' : ''; if (paymentTypeWrap) paymentTypeWrap.style.display = c ? 'none' : ''; }
  if (paidFrom) paidFrom.addEventListener('change', syncPaid); syncPaid();

  var invSel = document.getElementById('hubInvId'), amtIn = document.getElementById('hubAmount');
  var box = document.getElementById('hubInvSummary'), warn = document.getElementById('hubWarn'), btn = document.getElementById('hubSubmitBtn');
  function setText(id, value) { var el = document.getElementById(id); if (el) el.textContent = value || ''; }
  function syncInv() {
    if (!invSel) return;
    var opt = invSel.selectedOptions[0];
    if (!opt || !opt.value) { if (box) box.style.display = 'none'; return; }
    var orig = parseFloat(opt.getAttribute('data-orig') || '0') || 0,
        exp = parseFloat(opt.getAttribute('data-exp') || '0') || 0,
        paid = parseFloat(opt.getAttribute('data-paid') || '0') || 0,
        ret = parseFloat(opt.getAttribute('data-ret') || '0') || 0,
        rem = parseFloat(opt.getAttribute('data-rem') || '0') || 0;
    var newE = Math.max(0, parseFloat(amtIn ? amtIn.value : '0') || 0),
        after = Math.round((rem - newE) * 100) / 100;
    setText('hubInvNo', opt.getAttribute('data-invoice-no'));
    setText('hubProducts', opt.getAttribute('data-products'));
    setText('hubQty', opt.getAttribute('data-qty'));
    setText('hubOrig', 'Rs ' + orig.toFixed(2));
    setText('hubExp', 'Rs ' + exp.toFixed(2));
    setText('hubPaid', 'Rs ' + paid.toFixed(2));
    setText('hubRet', 'Rs ' + ret.toFixed(2));
    setText('hubRem', 'Rs ' + rem.toFixed(2));
    setText('hubNew', 'Rs ' + newE.toFixed(2));
    setText('hubAfter', 'Rs ' + Math.max(0, after).toFixed(2));
    if (box) box.style.display = '';
    var over = newE > rem + 0.009;
    if (warn) { warn.style.display = over ? '' : 'none'; warn.textContent = over ? '<?= __("Expense exceeds outstanding balance.") ?>' : ''; }
    if (btn) btn.disabled = over;
  }
  if (invSel) invSel.addEventListener('change', syncInv);
  if (amtIn) amtIn.addEventListener('input', syncInv);
  syncInv();
})();
</script>
