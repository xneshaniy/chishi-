<?php $title = __('Create Customer Invoice'); ?>
<?php
  $customerData = array_map(static function ($c) {
      return [
          'id' => (int)$c['id'],
          'code' => (string)($c['code'] ?? ''),
          'name' => (string)$c['name'],
          'phone' => (string)($c['phone'] ?? ''),
          'address' => (string)($c['address'] ?? ''),
          'area' => (string)($c['area'] ?? ''),
          'city' => (string)($c['city'] ?? ''),
          'salesman_id' => (int)($c['salesman_id'] ?? 0),
      ];
  }, $customers);
  $productData = array_map(static function ($p) {
      return [
          'id' => (int)$p['id'],
          'sku' => (string)$p['sku'],
          'name' => (string)$p['name'],
          'rate' => (float)($p['issue_rate'] ?? 0) > 0 ? (float)$p['issue_rate'] : (float)($p['sale_price'] ?? 0),
          'stock' => (float)($p['stock'] ?? 0),
      ];
  }, $products);
  $stockBySalesmanData = array_map(static function ($map) {
      $out = [];
      foreach ((array)$map as $pid => $qty) $out[(int)$pid] = (float)$qty;
      return $out;
  }, $stockBySalesman ?? []);
  $mainWarehouseStockData = [];
  foreach ((array)($mainWarehouseStock ?? []) as $pid => $qty) $mainWarehouseStockData[(int)$pid] = (float)$qty;
  $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'customers']); ?>

<form method="post" class="panel" id="customerInvoiceForm"><?= csrf_field() ?><?= idempotency_input() ?>
  <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
    <div>
      <h2 style="margin:0"><?= __('Create Customer Invoice') ?></h2>
      <p class="help" style="margin:4px 0 0"><?= __('Product issue to customer — stock out, invoice number, salesman and customer history are saved together.') ?></p>
    </div>
    <a class="btn btn-outline" href="<?= e(url('customers/invoices')) ?>"><?= __('Back to Invoices') ?></a>
  </div>

  <h3 style="font-size:13px;margin:16px 0 6px"><?= __('Customer / Shop') ?></h3>
  <div class="form-grid">
    <div style="grid-column:span 2">
      <label class="f"><?= __('Select Existing Customer') ?></label>
      <input class="f" id="customerFilter" placeholder="<?= e(__('Type to search customer…')) ?>" autocomplete="off" style="margin-bottom:6px">
      <select class="f" name="customer_id" id="customerSelect">
        <option value=""><?= __('— add new customer —') ?></option>
        <?php foreach ($customerData as $c): ?>
          <option value="<?= (int)$c['id'] ?>" data-code="<?= e($c['code']) ?>" data-phone="<?= e($c['phone']) ?>" data-address="<?= e($c['address']) ?>" data-area="<?= e($c['area']) ?>" data-city="<?= e($c['city']) ?>" data-salesman="<?= (int)$c['salesman_id'] ?>" <?= (int)$preselectCustomer === (int)$c['id'] ? 'selected' : '' ?>>
            <?= e(($c['code'] ? $c['code'] . ' — ' : '') . $c['name'] . ($c['phone'] ? ' · ' . $c['phone'] : '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="help" id="customerDetails" style="margin-top:6px"></div>
    </div>
    <div style="grid-column:span 2">
      <button class="btn btn-outline btn-sm" type="button" id="addNewCustomer">+ <?= __('Add New Customer') ?></button>
      <span class="muted" style="font-size:11px;margin-left:6px"><?= __('Customer ID') ?>: <strong class="mono"><?= e($nextCustomerCode) ?></strong> <?= __('auto-generated on save') ?></span>
    </div>
    <div><label class="f"><?= __('Customer Name') ?></label><input class="f new-cust" name="new_customer_name" id="newCustomerName" placeholder="<?= e(__('Shop / customer name')) ?>"></div>
    <div><label class="f"><?= __('Contact Number') ?></label><input class="f new-cust" name="new_customer_phone" id="newCustomerPhone" placeholder="<?= e(__('Phone number')) ?>"></div>
    <div style="grid-column:span 2"><label class="f"><?= __('Address') ?></label><input class="f new-cust" name="new_customer_address" id="newCustomerAddress" placeholder="<?= e(__('Customer address')) ?>"></div>
  </div>

  <h3 style="font-size:13px;margin:16px 0 6px"><?= __('Invoice Details') ?></h3>
  <div class="form-grid">
    <div>
      <label class="f"><?= __('Salesman Information') ?></label>
      <?php if (is_salesman_only()): ?>
        <input type="hidden" name="salesman_id" value="<?= (int)($mySalesman['id'] ?? 0) ?>">
        <div class="f" style="background:#f3f4f6;display:flex;align-items:center;font-weight:700"><?= e($mySalesman ? $mySalesman['code'] . ' — ' . $mySalesman['name'] : '—') ?></div>
      <?php else: ?>
        <input class="f" id="salesmanFilter" placeholder="<?= e(__('Type to search salesman…')) ?>" autocomplete="off" style="margin-bottom:6px">
        <select class="f" name="salesman_id" id="salesmanSelect" required>
          <option value=""><?= __('— Select Salesman —') ?></option>
          <?php foreach ($salesmen as $s): ?>
            <option value="<?= (int)$s['id'] ?>" data-hay="<?= e(strtolower($s['code'] . ' ' . $s['name'] . ' ' . ($s['area'] ?? ''))) ?>" <?= (int)$preselectSalesman === (int)$s['id'] ? 'selected' : '' ?>>
              <?= e($s['code'] . ' — ' . $s['name']) ?><?= !empty($s['area']) ? ' — ' . e($s['area']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <span class="muted" style="font-size:11px"><?= __('Salesman taking / delivering the products. Saved with this invoice.') ?></span>
    </div>
    <div><label class="f"><?= __('Invoice Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
  </div>

  <h3 style="font-size:13px;margin:16px 0 6px"><?= __('Products Issued') ?></h3>
  <div class="table-wrap"><table class="tbl"><thead><tr>
    <th><?= __('Product') ?></th>
    <th class="num"><?= __('Qty (Packets)') ?></th>
    <th class="num"><?= __('Issue Rate') ?></th>
    <th class="num"><?= __('Amount') ?></th>
    <th></th>
  </tr></thead><tbody id="itemsBody">
    <tr>
      <td><select class="f product-sel" name="items[product_id][0]" required><option value=""><?= __('— select product —') ?></option></select></td>
      <td><input class="f num qty-in" style="width:100px" type="number" step="0.001" min="0.001" name="items[qty][0]" value="1" required></td>
      <td><input class="f num rate-in" style="width:110px" type="number" step="0.01" min="0" name="items[rate][0]" value="0.00" readonly></td>
      <td class="line-total num">0.00</td>
      <td></td>
    </tr>
  </tbody></table></div>
  <button class="btn btn-outline btn-sm mt" type="button" id="addLine"><?= __('+ Add Line') ?></button>
  <div id="stockHint" class="stock-hint"></div>

  <div style="text-align:right;margin-top:10px" class="mono">
    <?= __('TOTAL:') ?><strong><?= __('Rs') ?><span id="grandTotal">0.00</span></strong>
  </div>
  <div class="btn-group mt">
    <button class="btn btn-primary" type="submit"><?= __('Save Invoice') ?></button>
    <a class="btn btn-outline" href="<?= e(url('customers/invoices')) ?>"><?= __('Cancel') ?></a>
  </div>
</form>

<style>
.stock-hint {margin:8px 0;font-size:12px;min-height:1em;color:#8f1d13;font-weight:600}
.stock-hint.ok {color:#0a4d29}
.rate-in {background:#f5f5f5}
</style>
<script>
(function(){
  function esc2(s){ var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
  var customers = <?= json_encode($customerData, $jsonFlags) ?>;
  var products = <?= json_encode($productData, $jsonFlags) ?>;
  var stockBySalesman = <?= json_encode($stockBySalesmanData, $jsonFlags) ?>;
  var mainWarehouseStock = <?= json_encode($mainWarehouseStockData, $jsonFlags) ?>;
  var customerSel = document.getElementById('customerSelect');
  var salesmanSel = document.getElementById('salesmanSelect');
  var detailBox = document.getElementById('customerDetails');
  var newFields = Array.prototype.slice.call(document.querySelectorAll('.new-cust'));

  function setNewMode(on){
    newFields.forEach(function(el){ el.disabled = !on; });
    if (on) {
      if (customerSel) customerSel.value = '';
      if (detailBox) detailBox.textContent = '<?= e(__('New customer will be saved with this invoice. Customer ID is generated automatically.')) ?>';
    } else {
      showDetails();
    }
  }
  function showDetails(){
    var c = customers.find(function(x){ return String(x.id) === String(customerSel && customerSel.value); });
    if (!detailBox) return;
    if (!c) {
      detailBox.textContent = customerSel && customerSel.value ? '' : '<?= e(__('New customer will be saved with this invoice. Customer ID is generated automatically.')) ?>';
      return;
    }
    var parts = [];
    if (c.code) parts.push(c.code);
    if (c.phone) parts.push(c.phone);
    if (c.address) parts.push(c.address);
    if (c.area) parts.push(c.area);
    if (c.city) parts.push(c.city);
    detailBox.textContent = parts.length ? parts.join(' · ') : '';
    if (salesmanSel && c.salesman_id > 0) { salesmanSel.value = String(c.salesman_id); syncSalesmanStock(); }
  }
  document.getElementById('addNewCustomer').addEventListener('click', function(){ setNewMode(true); document.getElementById('newCustomerName').focus(); });
  if (customerSel) {
    customerSel.addEventListener('change', function(){ setNewMode(false); });
    var f = document.getElementById('customerFilter');
    if (f) f.addEventListener('input', function(){
      var q = this.value.trim().toLowerCase();
      customerSel.querySelectorAll('option').forEach(function(o){
        var hay = (o.textContent || '').toLowerCase();
        var show = !q || o.value === '' || hay.indexOf(q) !== -1;
        o.style.display = show ? '' : 'none';
        o.hidden = !show;
      });
    });
  }
  if (salesmanSel) {
    var sf = document.getElementById('salesmanFilter');
    if (sf) sf.addEventListener('input', function(){
      var q = this.value.trim().toLowerCase();
      salesmanSel.querySelectorAll('option[data-hay]').forEach(function(o){
        var show = !q || o.getAttribute('data-hay').indexOf(q) !== -1;
        o.style.display = show ? '' : 'none';
        o.hidden = !show;
      });
    });
    salesmanSel.addEventListener('change', function(){ syncSalesmanStock(); });
  }
  setNewMode(!(customerSel && customerSel.value));

  var tbody = document.getElementById('itemsBody');
  function productOptions(){
    var html = '<option value="">— select product —</option>';
    products.forEach(function(p){
      html += '<option value="' + p.id + '" data-rate="' + p.rate + '" data-stock="' + p.stock + '">' + esc2(p.sku) + ' — ' + esc2(p.name) + ' · ' + esc2(p.stock) + ' Packets</option>';
    });
    return html;
  }
  function bindRow(tr){
    var sel = tr.querySelector('.product-sel');
    if (sel && sel.options.length <= 1) sel.innerHTML = productOptions();
    var remove = tr.querySelector('[data-remove]');
    if (remove) remove.addEventListener('click', function(){
      if (tbody.querySelectorAll('tr').length > 1) { tr.remove(); recalc(); }
    });
  }
  var rowKey = 1;
  document.getElementById('addLine').addEventListener('click', function(){
    var k = rowKey++;
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td><select class="f product-sel" name="items[product_id][' + k + ']" required>' + productOptions() + '</select></td>' +
      '<td><input class="f num qty-in" style="width:100px" type="number" step="0.001" min="0.001" name="items[qty][' + k + ']" value="1" required></td>' +
      '<td><input class="f num rate-in" style="width:110px" type="number" step="0.01" min="0" name="items[rate][' + k + ']" value="0.00" readonly></td>' +
      '<td class="line-total num">0.00</td>' +
      '<td><button type="button" class="btn btn-danger btn-sm" data-remove>✕</button></td>';
    tbody.appendChild(tr);
    bindRow(tr);
    recalc();
  });

  function recalc(){
    var subtotal = 0, worst = '';
    tbody.querySelectorAll('tr').forEach(function(tr){
      var sel = tr.querySelector('.product-sel');
      var rateInput = tr.querySelector('.rate-in');
      if (sel && sel.selectedOptions[0] && sel.value) {
        rateInput.value = Number(sel.selectedOptions[0].getAttribute('data-rate') || 0).toFixed(2);
      }
      var qty = parseFloat(tr.querySelector('.qty-in').value || 0) || 0;
      var rate = parseFloat(rateInput.value || 0) || 0;
      tr.querySelector('.line-total').textContent = (qty * rate).toFixed(2);
      subtotal += qty * rate;
      if (sel && sel.value) {
        var p = products.find(function(x){ return String(x.id) === sel.value; });
        if (p && qty > (Number(p.stock) || 0) + 1e-9) {
          worst = 'Insufficient stock for ' + p.sku + ' — available ' + p.stock + ' Packets';
        }
      }
    });
    document.getElementById('grandTotal').textContent = subtotal.toFixed(2);
    var hint = document.getElementById('stockHint');
    hint.textContent = worst;
    hint.className = 'stock-hint' + (worst ? '' : ' ok');
  }
  function syncSalesmanStock(){
    var hiddenSalesman = document.querySelector('input[name="salesman_id"]');
    var sid = salesmanSel ? salesmanSel.value : (hiddenSalesman ? hiddenSalesman.value : '');
    var map = (sid && stockBySalesman[sid]) ? stockBySalesman[sid] : mainWarehouseStock;
    products.forEach(function(p){ p.stock = Number(map[p.id] || 0); });
    tbody.querySelectorAll('.product-sel').forEach(function(sel){
      var current = sel.value;
      sel.innerHTML = productOptions();
      if (current) sel.value = current;
    });
    recalc();
  }
  tbody.addEventListener('input', recalc);
  tbody.addEventListener('change', recalc);
  tbody.querySelectorAll('tr').forEach(bindRow);
  syncSalesmanStock();
})();
</script>
