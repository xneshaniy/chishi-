<?php $title = __('Expenses — ') . e($sm['name']); $tab = 'expense'; require __DIR__ . '/../partials/sm_tabs.php'; ?>
<div class="stat-strip" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:12px">
  <div class="stat-chip"><div class="sc-lbl"><?= __('Food & Meals') ?></div><div class="sc-val"><?= money($allTime['food'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['food'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Vehicle Petrol/Diesel') ?></div><div class="sc-val"><?= money($allTime['vehicle'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['vehicle'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Challan/Traffic Fine') ?></div><div class="sc-val"><?= money($allTime['challan'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['challan'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Vehicle Maintenance') ?></div><div class="sc-val"><?= money($allTime['maintenance'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['maintenance'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Transport') ?></div><div class="sc-val"><?= money($allTime['transport'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['transport'] ?? 0) ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Other Expenses') ?></div><div class="sc-val"><?= money($allTime['other'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['other'] ?? 0) ?></div></div>
  <div class="stat-chip" style="border-color:#bfe3cd"><div class="sc-lbl"><?= __('Total Expenses') ?></div><div class="sc-val" style="color:#0a4d29"><?= money($allTime['total'] ?? 0) ?></div><div class="sc-sub"><?= __('this month') ?>: <?= money($monthTime['total'] ?? 0) ?></div></div>
</div>

<form method="post" enctype="multipart/form-data" class="simple-form" style="max-width:980px" id="smExpenseForm"><?= csrf_field() ?><h2><?= __('Add Expense') ?></h2>
<p class="help"><?= __('Every expense must be linked to a specific Goods Issue Invoice. Approved expenses deduct only from the selected invoice\'s remaining payable balance.') ?></p>
<div class="big-fields">
  <div class="span-4">
    <label><?= __('Select Salesman Goods Issue Invoice *') ?></label>
    <select class="f" name="salesman_issue_id" id="expInvoiceId" required>
      <option value=""><?= __('— select eligible Goods Issue Invoice —') ?></option>
      <?php foreach ($eligibleInvoices ?? [] as $inv): ?>
        <option value="<?= (int)$inv['id'] ?>"
          data-orig="<?= e(number_format((float)$inv['amount'], 2, '.', '')) ?>"
          data-exp="<?= e(number_format((float)($inv['expenses'] ?? 0), 2, '.', '')) ?>"
          data-paid="<?= e(number_format((float)$inv['paid'], 2, '.', '')) ?>"
          data-ret="<?= e(number_format((float)$inv['returned'], 2, '.', '')) ?>"
          data-rem="<?= e(number_format((float)$inv['remaining'], 2, '.', '')) ?>">
          <?= e($inv['issue_no'] . ' — ' . date_display($inv['date']) . ' — Original: Rs ' . number_format((float)$inv['amount'], 2) . ' — Remaining: Rs ' . number_format((float)$inv['remaining'], 2)) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?php if (empty($eligibleInvoices)): ?>
      <p class="help" style="color:#8f1d13;margin-top:4px"><?= __('No eligible Goods Issue Invoices with an outstanding balance found for this salesman.') ?></p>
    <?php endif; ?>
  </div>

  <div class="span-4" id="expInvSummary" style="display:none;background:#f8fafc;border:1px solid #d0d7de;border-radius:8px;padding:10px 12px;font-size:12.5px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px">
      <div><span class="muted"><?= __('Original Invoice') ?>:</span><br><strong id="eiOrig">Rs 0.00</strong></div>
      <div><span class="muted"><?= __('Approved Expenses') ?>:</span><br><strong id="eiExp">Rs 0.00</strong></div>
      <div><span class="muted"><?= __('Payments Allocated') ?>:</span><br><strong id="eiPaid">Rs 0.00</strong></div>
      <div><span class="muted"><?= __('Return Credits') ?>:</span><br><strong id="eiRet">Rs 0.00</strong></div>
      <div><span class="muted"><?= __('Current Outstanding') ?>:</span><br><strong id="eiRem" style="color:#8f1d13">Rs 0.00</strong></div>
      <div><span class="muted"><?= __('New Expense') ?>:</span><br><strong id="eiNew">Rs 0.00</strong></div>
      <div><span class="muted"><?= __('After This Expense') ?>:</span><br><strong id="eiAfter" style="color:#0a4d29">Rs 0.00</strong></div>
    </div>
    <div id="eiWarn" style="color:#8f1d13;font-weight:700;margin-top:6px;display:none"></div>
  </div>

  <div class="big-field"><label><?= __('Date') ?></label><input class="f" name="date" type="date" value="<?= e(today()) ?>" required></div>
  <div class="big-field"><label><?= __('Category *') ?></label><select class="f" name="expense_type" required>
    <option value="food"><?= __('Food & Meals') ?></option>
    <option value="vehicle"><?= __('Vehicle Petrol/Diesel') ?></option>
    <option value="challan"><?= __('Vehicle Challan/Traffic Fine') ?></option>
    <option value="maintenance"><?= __('Vehicle Maintenance') ?></option>
    <option value="transport"><?= __('Transport') ?></option>
    <option value="other"><?= __('Other Expenses') ?></option>
  </select></div>
  <div class="big-field"><label><?= __('Amount (Rs) *') ?></label><input class="f" name="amount" id="expAmount" type="number" step="0.01" min="0.01" required placeholder="500"></div>
  <div class="big-field"><label><?= __('Paid By') ?></label><select class="f" name="paid_from" id="paidFrom" required>
    <option value="company"><?= __('Company pays (cash / bank)') ?></option>
    <option value="collection"><?= __('Salesman pays from collection') ?></option>
  </select></div>
  <div class="big-field" id="accountWrap"><label><?= __('Paid From') ?></label><select class="f" name="account_id" id="accountId" required><option value=""><?= __('— select —') ?></option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?> (<?= strtoupper(e($a['type'])) ?>)</option><?php endforeach; ?></select></div>
  <div class="big-field" id="paymentTypeWrap"><label><?= __('Payment') ?></label><select class="f" name="payment_type" id="paymentType"><option value="cash"><?= __('Cash') ?></option><option value="bank"><?= __('Bank') ?></option></select></div>
  <div class="span-4"><label><?= __('Description *') ?></label><input class="f" name="description" required placeholder="<?= e(__('e.g. diesel for Rickshaw LEA-1234')) ?>"></div>
  <div class="span-4"><label><?= __('Receipt Photo (optional)') ?></label><input class="f" type="file" name="receipt" accept="image/*,application/pdf"></div>
  <div class="span-4"><label><?= __('Notes') ?></label><input class="f" name="notes" placeholder="<?= e(__('optional')) ?>"></div>
</div>
<button class="btn btn-primary btn-xl mt" type="submit" id="expSubmitBtn" <?= empty($eligibleInvoices) ? 'disabled' : '' ?>><?= __('Save Expense') ?></button>
</form>

<div class="panel" style="margin-top:14px">
  <h2><?= __('Expense History') ?></h2>
  <div class="table-wrap"><table class="tbl"><thead><tr><th><?= __('Date') ?></th><th><?= __('Invoice No') ?></th><th><?= __('Category') ?></th><th><?= __('Description') ?></th><th><?= __('Paid By') ?></th><th class="num"><?= __('Amount') ?></th><th><?= __('Status') ?></th></tr></thead>
  <tbody><?php foreach ($expenses as $e): $catMap = ['food' => __('Food & Meals'), 'hotel' => __('Food & Meals'), 'vehicle' => __('Vehicle Petrol/Diesel'), 'diesel' => __('Vehicle Petrol/Diesel'), 'repair' => __('Vehicle Maintenance'), 'challan' => __('Challan/Traffic Fine'), 'maintenance' => __('Vehicle Maintenance'), 'transport' => __('Transport'), 'other' => __('Other Expenses')]; $catDisplay = $catMap[$e['expense_type']] ?? __('Other Expenses'); $fromCollection = (($e['paid_from'] ?? 'company') === 'collection'); ?><tr><td><?= date_display($e['date']) ?></td><td class="mono"><?php if (!empty($e['salesman_issue_id']) && !empty($e['issue_no'])): ?><a href="<?= e(url('salesmen/' . (int)$sm['id'] . '/issues/' . (int)$e['salesman_issue_id'] . '/view')) ?>"><?= e($e['issue_no']) ?></a><?php else: ?>—<?php endif; ?></td><td><?= e($catDisplay) ?></td><td><?= e($e['description']) ?></td><td><span class="badge <?= $fromCollection ? 'amber' : 'gray' ?>"><?= $fromCollection ? e(__('Collection')) : e(__('Company')) ?></span></td><td class="num"><?= money($e['amount']) ?></td><td><span class="badge <?= $e['status'] === 'posted' ? 'green' : ($e['status'] === 'pending' ? 'amber' : 'gray') ?>"><?= e(strtoupper($e['status'])) ?></span></td></tr><?php endforeach; ?><?php if (!$expenses): ?><tr><td colspan="7" class="muted"><?= __('No expenses yet.') ?></td></tr><?php endif; ?></tbody></table></div>
</div>

<script>
(function () {
  var paidFrom = document.getElementById('paidFrom'), accountId = document.getElementById('accountId');
  var accountWrap = document.getElementById('accountWrap'), paymentTypeWrap = document.getElementById('paymentTypeWrap');
  function syncPaid() {
    var collection = paidFrom.value === 'collection';
    if (accountId) accountId.disabled = collection;
    if (accountId) accountId.required = !collection;
    if (accountWrap) accountWrap.style.display = collection ? 'none' : '';
    if (paymentTypeWrap) paymentTypeWrap.style.display = collection ? 'none' : '';
  }
  paidFrom.addEventListener('change', syncPaid);
  syncPaid();

  var invSel = document.getElementById('expInvoiceId'), amtIn = document.getElementById('expAmount');
  var box = document.getElementById('expInvSummary'), warn = document.getElementById('eiWarn'), btn = document.getElementById('expSubmitBtn');
  function syncInv() {
    if (!invSel) return;
    var opt = invSel.selectedOptions[0];
    if (!opt || !opt.value) { if (box) box.style.display = 'none'; return; }
    var orig = parseFloat(opt.getAttribute('data-orig') || '0') || 0;
    var exp  = parseFloat(opt.getAttribute('data-exp')  || '0') || 0;
    var paid = parseFloat(opt.getAttribute('data-paid') || '0') || 0;
    var ret  = parseFloat(opt.getAttribute('data-ret')  || '0') || 0;
    var rem  = parseFloat(opt.getAttribute('data-rem')  || '0') || 0;
    var newE = Math.max(0, parseFloat(amtIn ? amtIn.value : '0') || 0);
    var after = Math.round((rem - newE) * 100) / 100;
    document.getElementById('eiOrig').textContent = 'Rs ' + orig.toFixed(2);
    document.getElementById('eiExp').textContent  = 'Rs ' + exp.toFixed(2);
    document.getElementById('eiPaid').textContent = 'Rs ' + paid.toFixed(2);
    document.getElementById('eiRet').textContent  = 'Rs ' + ret.toFixed(2);
    document.getElementById('eiRem').textContent  = 'Rs ' + rem.toFixed(2);
    document.getElementById('eiNew').textContent  = 'Rs ' + newE.toFixed(2);
    document.getElementById('eiAfter').textContent = 'Rs ' + Math.max(0, after).toFixed(2);
    if (box) box.style.display = '';
    var over = newE > rem + 0.009;
    if (warn) {
      warn.style.display = over ? '' : 'none';
      warn.textContent = over ? '<?= __('Expense amount exceeds current outstanding balance on this invoice.') ?>' : '';
    }
    if (btn) btn.disabled = over;
  }
  if (invSel) invSel.addEventListener('change', syncInv);
  if (amtIn) amtIn.addEventListener('input', syncInv);
  syncInv();
})();
</script>