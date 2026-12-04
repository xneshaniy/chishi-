<?php
$title = __('Record Customer Delivery') . ' — ' . $sm['name'];
partial('partials/sm_tabs', ['sm' => $sm, 'tab' => 'customers']);
?>

<form method="post" class="panel" id="deliveryForm">
  <?= csrf_field() ?>
  <input type="hidden" name="idem_key" value="<?= e($idemKey) ?>">
  <h2><?= __('Record Customer Goods Delivery') ?> — <?= e($sm['name']) ?></h2>
  <p class="help"><?= __('Primary stock unit is Packets. Delivering from van stock deducts from this salesman\'s van inventory once.') ?></p>

  <div class="form-grid">
    <div>
      <label class="f"><?= __('Customer / Shop *') ?></label>
      <select class="f" name="customer_id" required>
        <option value=""><?= __('— Select Customer / Shop —') ?></option>
        <?php foreach ($customers as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['code']) ?><?= $c['area'] ? ' · ' . e($c['area']) : '' ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Delivery Date *') ?></label>
      <input class="f" type="date" name="date" value="<?= e(today()) ?>" required>
    </div>
    <div>
      <label class="f"><?= __('Related Salesman Issue (optional)') ?></label>
      <select class="f" name="salesman_issue_id">
        <option value=""><?= __('— None / Direct Van Delivery —') ?></option>
        <?php foreach ($issues as $iss): ?>
          <option value="<?= (int)$iss['id'] ?>"><?= e($iss['issue_no']) ?> (<?= e($iss['date']) ?> · Rs <?= money($iss['total_payable'], false) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <label style="display:flex;align-items:center;gap:8px;margin:10px 0;font-size:13px">
    <input type="checkbox" name="already_deducted" value="1">
    <?= __('Stock already deducted (check ONLY if linking an already-invoiced delivery to avoid double deduction)') ?>
  </label>

  <h3 class="mt"><?= __('Products Delivered (Packets)') ?></h3>
  <table class="tbl" id="delItemsTbl">
    <thead><tr>
      <th><?= __('Product') ?></th>
      <th class="num"><?= __('Qty (Packets)') ?></th>
      <th class="num"><?= __('Rate / Packet (Rs)') ?></th>
      <th class="num"><?= __('Line Total (Rs)') ?></th>
      <th></th>
    </tr></thead>
    <tbody>
      <tr class="del-row">
        <td>
          <select class="f del-prod" name="product_id[]" required>
            <option value=""><?= __('— Select Product —') ?></option>
            <?php foreach ($products as $p): ?>
              <option value="<?= (int)$p['id'] ?>" data-rate="<?= (float)$p['sale_price'] ?>">
                <?= e($p['name']) ?> (<?= e($p['sku']) ?>) — Van: <?= qty($p['van_qty']) ?> Pkt
              </option>
            <?php endforeach; ?>
          </select>
        </td>
        <td><input class="f num del-qty" type="number" step="0.001" min="0.001" name="qty[]" required value="1"></td>
        <td><input class="f num del-rate" type="number" step="0.01" min="0" name="rate[]" required value="0.00"></td>
        <td class="num del-total">0.00</td>
        <td><button type="button" class="btn btn-outline btn-sm del-rem">✕</button></td>
      </tr>
    </tbody>
  </table>
  <div style="margin-top:8px;display:flex;justify-content:space-between;align-items:center">
    <button type="button" class="btn btn-outline btn-sm" id="addDelRow">+ <?= __('Add Product Row') ?></button>
    <strong><?= __('Grand Total') ?>: Rs <span id="delGrandTotal">0.00</span></strong>
  </div>

  <label class="f mt"><?= __('Notes') ?></label>
  <input class="f" name="notes" placeholder="<?= e(__('Optional delivery notes')) ?>">

  <div class="btn-group mt">
    <button class="btn btn-primary" type="submit"><?= __('Save Delivery') ?></button>
    <a class="btn btn-outline" href="<?= e(url('salesmen/' . (int)$sm['id'] . '/customers')) ?>"><?= __('Cancel') ?></a>
  </div>
</form>

<script>
(function(){
  const tbl = document.getElementById('delItemsTbl').querySelector('tbody');
  function recalc(){
    let grand = 0;
    tbl.querySelectorAll('.del-row').forEach(r => {
      const q = parseFloat(r.querySelector('.del-qty').value) || 0;
      const rate = parseFloat(r.querySelector('.del-rate').value) || 0;
      const t = q * rate;
      r.querySelector('.del-total').textContent = t.toFixed(2);
      grand += t;
    });
    document.getElementById('delGrandTotal').textContent = grand.toFixed(2);
  }
  tbl.addEventListener('change', e => {
    if (e.target.classList.contains('del-prod')) {
      const opt = e.target.options[e.target.selectedIndex];
      const rate = opt ? (opt.dataset.rate || '0') : '0';
      e.target.closest('tr').querySelector('.del-rate').value = parseFloat(rate).toFixed(2);
    }
    recalc();
  });
  tbl.addEventListener('input', recalc);
  tbl.addEventListener('click', e => {
    if (e.target.classList.contains('del-rem') && tbl.querySelectorAll('.del-row').length > 1) {
      e.target.closest('tr').remove();
      recalc();
    }
  });
  document.getElementById('addDelRow').addEventListener('click', () => {
    const clone = tbl.querySelector('.del-row').cloneNode(true);
    clone.querySelector('.del-prod').selectedIndex = 0;
    clone.querySelector('.del-qty').value = '1';
    clone.querySelector('.del-rate').value = '0.00';
    clone.querySelector('.del-total').textContent = '0.00';
    tbl.appendChild(clone);
    recalc();
  });
  recalc();
})();
</script>
