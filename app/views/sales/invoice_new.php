<?php
$title = __('New Sales Invoice');
$preselectSalesman = (int)($preselectSalesman ?? (is_salesman_only() ? (int)($mySalesman['id'] ?? 0) : (int)inp('salesman_id')));
$invoiceNumber = (string)($invoiceNumber ?? '');
?>
<section class="panel invoice-shell" aria-labelledby="invoiceTitle">
  <div class="invoice-header">
    <div>
      <div class="invoice-kicker"><?= __('Goods Issue') ?></div>
      <h2 id="invoiceTitle" style="margin:0"><?= __('New Sales Invoice') ?></h2>
      <p class="help" style="margin:4px 0 0"><?= __('Issue products to a salesman. No immediate payment is required.') ?></p>
    </div>
    <span class="badge green"><?= __('Salesman invoice') ?></span>
  </div>

  <form method="post" class="invoice-form" id="invoiceForm">
    <?= csrf_field() ?><?= idempotency_input() ?>

    <div class="invoice-grid invoice-meta">
      <div class="field salesman-field">
        <label class="f" for="<?= is_salesman_only() ? 'salesmanSelect' : 'salesmanFilter' ?>"><?= __('Salesman Name') ?></label>
        <?php if (is_salesman_only()): ?>
          <input type="hidden" name="salesman_id" id="salesmanSelect" value="<?= (int)($mySalesman['id'] ?? 0) ?>" required>
          <div class="f salesman-readonly"><strong><?= e($mySalesman ? $mySalesman['name'] : '') ?></strong><?php if (!empty($mySalesman['code'])): ?><span class="muted"> · <?= e($mySalesman['code']) ?></span><?php endif; ?></div>
          <?php if (!empty($mySalesman['area']) || !empty($mySalesman['phone'])): ?><span class="field-hint"><?= e(trim(($mySalesman['area'] ?? '') . ' ' . ($mySalesman['phone'] ?? ''))) ?></span><?php endif; ?>
        <?php else: ?>
          <div class="salesman-picker">
            <input class="f salesman-search" id="salesmanFilter" type="search" placeholder="<?= e(__('Type salesman name to search…')) ?>" autocomplete="off" aria-label="<?= e(__('Salesman Name')) ?>">
            <select class="f salesman-select" name="salesman_id" id="salesmanSelect" required>
              <option value=""><?= __('— select salesman —') ?></option>
              <?php foreach ($salesmen as $s):
                $hay = strtolower($s['code'] . ' ' . $s['name'] . ' ' . ($s['area'] ?? '') . ' ' . ($s['phone'] ?? ''));
              ?>
                <option value="<?= (int)$s['id'] ?>"
                  data-hay="<?= e($hay) ?>"
                  data-name="<?= e($s['name']) ?>"
                  data-code="<?= e($s['code']) ?>"
                  data-area="<?= e($s['area'] ?? '') ?>"
                  data-phone="<?= e($s['phone'] ?? '') ?>"
                  data-warehouse="<?= (int)($s['warehouse_id'] ?? 0) ?>"
                  <?= $preselectSalesman === (int)$s['id'] ? 'selected' : '' ?>>
                  <?= e($s['name']) ?><?= !empty($s['code']) ? ' · ' . e($s['code']) : '' ?><?= !empty($s['area']) ? ' · ' . e($s['area']) : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <span class="field-hint"><?= __('Search by salesman name, code, area or phone.') ?></span>
        <?php endif; ?>
      </div>

      <div class="field">
        <label class="f" for="invoiceNumber"><?= __('Invoice Number') ?></label>
        <input class="f" id="invoiceNumber" name="invoice_no" type="text" value="<?= e($invoiceNumber) ?>" readonly>
        <span class="field-hint"><?= __('Auto-generated invoice number.') ?></span>
      </div>

      <div class="field">
        <label class="f" for="invoiceDate"><?= __('Invoice Date') ?></label>
        <input class="f" id="invoiceDate" name="date" type="date" value="<?= e(today()) ?>" required>
      </div>
    </div>

    <div id="salesmanDetails" class="salesman-details" style="display:none" aria-live="polite">
      <strong id="smName"></strong>
      <span id="smCode"></span><span id="smArea"></span><span id="smPhone"></span>
    </div>

    <div class="invoice-products">
      <div class="invoice-section-title"><?= __('Products') ?></div>
      <div class="table-wrap">
        <table class="tbl invoice-table">
          <thead><tr>
            <th><?= __('Product') ?></th>
            <th class="num"><?= __('Product Quantity') ?></th>
            <th class="num"><?= __('Product Price') ?></th>
            <th class="num"><?= __('Total Amount') ?></th>
            <th class="no-print"></th>
          </tr></thead>
          <tbody id="itemsBody">
            <tr>
              <td><select class="f" name="items[product_id][0]" required><option value=""><?= __('— select product —') ?></option></select></td>
              <td class="num"><input class="f num qty-in" style="width:100%;max-width:120px" type="number" step="0.001" min="0.001" name="items[qty][0]" value="1" required></td>
              <td class="num"><input class="f num rate-in" style="width:100%;max-width:130px" type="number" step="0.01" min="0" name="items[price][0]" value="0.00" required></td>
              <td class="line-total num">0.00</td>
              <td><button type="button" class="btn btn-danger btn-sm" data-remove aria-label="<?= e(__('Remove')) ?>">✕</button></td>
            </tr>
          </tbody>
        </table>
      </div>
      <button class="btn btn-outline btn-sm mt" type="button" id="addLine"><?= __('+ Add Line') ?></button>
      <div id="stockHint" class="stock-hint" role="status"></div>
    </div>

    <div class="invoice-total" aria-live="polite">
      <span class="muted"><?= __('Total Goods Issued Amount') ?></span>
      <strong><?= __('Rs') ?> <span id="grandTotal">0.00</span></strong>
    </div>

    <div class="invoice-actions">
      <button class="btn btn-primary" type="submit" id="postBtn"><?= __('Post Goods Issue') ?></button>
      <a class="btn btn-outline" href="<?= e(url('sales/invoices')) ?>"><?= __('Cancel') ?></a>
    </div>
  </form>
</section>

<style>
.invoice-shell { max-width: 1080px; margin: 0 auto; padding: 18px; }
.invoice-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 1px solid var(--line,#d8dee3); padding-bottom: 12px; margin-bottom: 16px; }
.invoice-kicker { font-size: 12px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: #0a4d29; }
.invoice-grid { display: grid; grid-template-columns: repeat(12, 1fr); gap: 12px; }
.invoice-meta .field { grid-column: span 4; }
.salesman-field { grid-column: span 6 !important; }
.salesman-picker { display: grid; gap: 6px; }
.salesman-search { border-color: #86b89c; background: #f8fffa; }
.salesman-select { width: 100%; }
.salesman-readonly { background: #f3f4f6; font-weight: 700; }
.salesman-details { display: flex; flex-wrap: wrap; gap: 10px; padding: 10px 12px; margin: 10px 0 14px; border: 1px solid #cfe8d5; background: #f4fbf6; border-radius: 8px; font-size: 12.5px; }
.field-hint { display: block; color: #6b7280; font-size: 11.5px; margin-top: 4px; }
.invoice-section-title { font-size: 13px; font-weight: 800; margin: 16px 0 8px; }
.invoice-table { width: 100%; }
.invoice-table td, .invoice-table th { vertical-align: middle; }
.invoice-table .f { min-width: 100px; }
.stock-hint { margin: 8px 0; font-size: 12px; min-height: 1em; color: #8f1d13; font-weight: 600; }
.stock-hint.ok { color: #0a4d29; }
.invoice-total { display: flex; justify-content: flex-end; align-items: center; gap: 16px; margin: 16px 0; padding: 12px 14px; border: 1px solid #cfe8d5; background: #f4fbf6; border-radius: 8px; font-size: 15px; }
.invoice-total strong { font-size: 20px; color: #0a4d29; }
.invoice-actions { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
@media (max-width: 900px) {
  .invoice-meta .field, .salesman-field { grid-column: span 12 !important; }
}
@media (max-width: 640px) {
  .invoice-shell { padding: 12px; }
  .invoice-header { flex-direction: column; }
  .invoice-table { font-size: 12px; }
  .invoice-table td, .invoice-table th { padding: 6px; }
  .invoice-total { justify-content: space-between; }
}
</style>

<script>
var erpProducts = <?= $products ?>;
(function(){
  function esc2(s){ var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
  function setText(id, value){ var el = document.getElementById(id); if (el) el.textContent = value || ''; }
  function buildOptions(){
    var html = '<option value="">— select product —</option>';
    erpProducts.forEach(function(p){
      var stockTxt = (p.stock !== undefined && p.stock !== null) ? ' · Stock: ' + p.stock + ' Packets' : '';
      html += '<option value="' + p.id + '" data-price="' + p.sale_price + '" data-issue-rate="' + (p.issue_rate || 0) + '" data-stock="' + (p.stock || 0) + '">' + esc2(p.sku) + ' — ' + esc2(p.name) + stockTxt + '</option>';
    });
    return html;
  }
  var tbody = document.getElementById('itemsBody');
  var salesmanSel = document.getElementById('salesmanSelect');
  var salesmanFilter = document.getElementById('salesmanFilter');
  var rowKey = 1;
  function rateFor(opt){
    if (!opt) return 0;
    return opt.getAttribute('data-issue-rate') || opt.getAttribute('data-price') || '0';
  }
  function syncRates(){
    tbody.querySelectorAll('tr').forEach(function(tr){
      var sel = tr.querySelector('select[name*="[product_id]"]');
      var rateInput = tr.querySelector('.rate-in');
      if (sel && rateInput && sel.selectedOptions[0]) rateInput.value = Number(rateFor(sel.selectedOptions[0])).toFixed(2);
    });
    recalc();
  }
  function bindRow(tr){
    tr.querySelector('[data-remove]')?.addEventListener('click', function(){
      if (tbody.querySelectorAll('tr').length > 1) { tr.remove(); recalc(); }
    });
  }
  tbody.querySelectorAll('select[name*="[product_id]"]').forEach(function(sel){
    if (sel.options.length <= 1) sel.innerHTML = buildOptions();
  });
  function addLine(){
    var k = rowKey++;
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td><select class="f" name="items[product_id][' + k + ']" required>' + buildOptions() + '</select></td>' +
      '<td class="num"><input class="f num qty-in" style="width:100%;max-width:120px" type="number" step="0.001" min="0.001" name="items[qty][' + k + ']" value="1" required></td>' +
      '<td class="num"><input class="f num rate-in" style="width:100%;max-width:130px" type="number" step="0.01" min="0" name="items[price][' + k + ']" value="0.00" required></td>' +
      '<td class="line-total num">0.00</td>' +
      '<td><button type="button" class="btn btn-danger btn-sm" data-remove aria-label="Remove">✕</button></td>';
    tbody.appendChild(tr);
    bindRow(tr);
    recalc();
  }
  document.getElementById('addLine').addEventListener('click', addLine);
  function recalc(){
    var total = 0, paidSum = 0;
    tbody.querySelectorAll('tr').forEach(function(tr){
      var qty = parseFloat(tr.querySelector('.qty-in')?.value || 0) || 0;
      var rate = parseFloat(tr.querySelector('.rate-in')?.value || 0) || 0;
      var lineTotal = Math.round(qty * rate * 100) / 100;
      tr.querySelector('.line-total').textContent = lineTotal.toFixed(2);
      total += lineTotal; paidSum += qty;
    });
    document.getElementById('grandTotal').textContent = total.toFixed(2);
    awaitStockCheck();
  }
  function awaitStockCheck(){
    var worst = null;
    tbody.querySelectorAll('tr').forEach(function(tr){
      var sel = tr.querySelector('select[name*="[product_id]"]');
      if (!sel || !sel.value) return;
      var p = erpProducts.find(function(x){ return String(x.id) === sel.value; });
      if (!p) return;
      var qty = parseFloat(tr.querySelector('.qty-in')?.value || 0) || 0;
      if (qty > (Number(p.stock) || 0) + 1e-9) worst = 'Insufficient stock for ' + p.sku + ' — available ' + p.stock + ' Packets, requested ' + qty.toFixed(3) + ' Packets';
    });
    var hint = document.getElementById('stockHint');
    if (hint) { hint.textContent = worst || ''; hint.className = 'stock-hint' + (worst ? '' : ' ok'); }
    var postBtn = document.getElementById('postBtn');
    if (postBtn) postBtn.disabled = !!worst;
  }
  function syncSalesman(){
    if (!salesmanSel || salesmanSel.tagName !== 'SELECT') return;
    var opt = salesmanSel.selectedOptions[0];
    var box = document.getElementById('salesmanDetails');
    if (!salesmanSel.value || !opt) { if (box) box.style.display = 'none'; return; }
    setText('smName', opt.getAttribute('data-name') || opt.textContent.trim());
    setText('smCode', opt.getAttribute('data-code') ? '· ' + opt.getAttribute('data-code') : '');
    setText('smArea', opt.getAttribute('data-area') ? '· ' + opt.getAttribute('data-area') : '');
    setText('smPhone', opt.getAttribute('data-phone') ? '· ' + opt.getAttribute('data-phone') : '');
    if (box) box.style.display = '';
  }
  function filterSalesmen(){
    if (!salesmanFilter || !salesmanSel) return;
    var q = salesmanFilter.value.trim().toLowerCase();
    var opts = salesmanSel.querySelectorAll('option[data-hay]');
    var shown = 0;
    opts.forEach(function(o){
      var show = !q || (o.getAttribute('data-hay') || '').indexOf(q) !== -1;
      o.style.display = show ? '' : 'none'; o.hidden = !show;
      if (show) shown++;
    });
    if (salesmanSel.value) {
      var cur = salesmanSel.selectedOptions[0];
      if (cur && cur.hidden) salesmanSel.value = '';
    }
    syncSalesman();
  }
  tbody.addEventListener('input', recalc);
  tbody.addEventListener('change', function(e){
    if (e.target.matches('select[name*="[product_id]"]')) {
      var opt = e.target.selectedOptions[0];
      var rateInput = e.target.closest('tr').querySelector('.rate-in');
      if (rateInput && opt) rateInput.value = Number(rateFor(opt)).toFixed(2);
    }
    recalc();
  });
  if (salesmanSel) salesmanSel.addEventListener('change', function(){ syncSalesman(); syncRates(); });
  if (salesmanFilter) salesmanFilter.addEventListener('input', filterSalesmen);
  tbody.querySelectorAll('tr').forEach(bindRow);
  syncRates();
  syncSalesman();
})();
</script>
