<?php $title = __('New Sales Return'); ?>
<?php if (!$invoice): ?>
<form method="get" class="panel"><input type="hidden" name="r" value="sales/returns/new">
<h2><?= __('Select the Invoice to Return Against') ?></h2>
<select class="f" name="invoice_id" onchange="this.form.submit()">
  <option value=""><?= __('— choose posted invoice —') ?></option>
  <?php foreach ($invoices as $i): ?>
    <option value="<?= e($i['ref_id']) ?>">
      <?= e($i['invoice_no'] . ' — ' . date_display($i['date']) . ' — ' . $i['party_name'] . ' — Rs ' . number_format((float)$i['total'], 2) . ' [' . $i['src_label'] . ']') ?>
    </option>
  <?php endforeach; ?>
</select>
</form>
<?php else: ?>
<form method="post" class="panel" id="salesReturnForm">
  <?= csrf_field() ?>
  <input type="hidden" name="invoice_id" value="<?= e($invoice['ref_value']) ?>">
  <h2><?= __('Return Against') ?> <?= e($invoice['invoice_no']) ?> — <?= e($invoice['customer']) ?> <span class="muted" style="font-size:12px">(<?= date_display($invoice['date']) ?>)</span></h2>
  <div class="form-grid">
    <div><label class="f"><?= __('Return Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
    <div style="grid-column:span 2"><label class="f"><?= __('Reason') ?></label><input class="f" name="reason" required placeholder="<?= e(__('e.g. unsold stock, damaged cigarettes, short-dated stock')) ?>"></div>
  </div>
  <h3 style="font-size:13px;margin:14px 0 6px"><?= __('Enter quantity to return per line (max = issued/sold − already returned)') ?></h3>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Product') ?></th>
      <th class="num"><?= __('Issued / Sold (Packets)') ?></th>
      <th class="num"><?= __('Already Returned (Packets)') ?></th>
      <th class="num"><?= __('Remaining Returnable') ?></th>
      <th class="num"><?= __('Original Issue Rate') ?></th>
      <?php if (!empty($invoice['is_salesman_issue'])): ?><th><?= __('Condition') ?></th><?php endif; ?>
      <th class="num"><?= __('Return Qty (Packets)') ?></th>
      <th class="num"><?= __('Return Value (Rs)') ?></th>
    </tr></thead>
    <tbody>
      <?php foreach ($items as $it):
        $issued = (float)$it['qty'];
        $returned = (float)$it['returned_qty'];
        $max = max(0.0, round($issued - $returned, 3));
        $rate = round((float)($it['issue_rate'] ?? 0), 2);
      ?>
      <tr class="ret-row" data-rate="<?= e(number_format($rate, 2, '.', '')) ?>" data-max="<?= e(number_format($max, 3, '.', '')) ?>">
        <td><?= e($it['sku'] . ' — ' . $it['name']) ?></td>
        <td class="num"><?= qty($issued) ?></td>
        <td class="num"><?= qty($returned) ?></td>
        <td class="num" style="font-weight:700"><?= qty($max) ?></td>
        <td class="num"><?= money($rate) ?></td>
        <?php if (!empty($invoice['is_salesman_issue'])): ?>
        <td>
          <select class="f ret-cond" name="items[return_condition][<?= (int)$it['product_id'] ?>]" style="width:120px" <?= $max <= 0 ? 'disabled' : '' ?>>
            <option value="good"><?= __('Accepted') ?></option>
            <option value="damaged"><?= __('Damaged') ?></option>
          </select>
        </td>
        <?php endif; ?>
        <td class="num">
          <input type="hidden" name="items[product_id][<?= (int)$it['product_id'] ?>]" value="<?= (int)$it['product_id'] ?>">
          <input class="f num ret-qty" style="width:100px" type="number" step="0.001" min="0" max="<?= e($max) ?>" name="items[qty][<?= (int)$it['product_id'] ?>]" value="0" <?= $max <= 0 ? 'disabled' : '' ?>>
        </td>
        <td class="num ret-val" style="font-weight:700">0.00</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr style="font-weight:800;background:#f7f7f7">
        <td colspan="<?= !empty($invoice['is_salesman_issue']) ? 6 : 5 ?>"><?= __('TOTAL RETURN VALUE') ?></td>
        <td class="num" id="retTotQty">0.000</td>
        <td class="num" id="retTotVal">Rs 0.00</td>
      </tr>
    </tfoot>
  </table></div>
  <div class="btn-group mt">
    <button class="btn btn-primary" type="submit"><?= __('Post Sales Return') ?></button>
    <a class="btn btn-outline" href="<?= e(url('sales/returns/new')) ?>"><?= __('Change Invoice') ?></a>
    <a class="btn btn-outline" href="<?= e(url('sales/invoices')) ?>"><?= __('Cancel') ?></a>
  </div>
</form>
<script>
(function () {
  function syncRet() {
    var totQ = 0, totV = 0;
    document.querySelectorAll('.ret-row').forEach(function (tr) {
      var qIn = tr.querySelector('.ret-qty');
      var cSel = tr.querySelector('.ret-cond');
      var vCell = tr.querySelector('.ret-val');
      var rate = parseFloat(tr.getAttribute('data-rate') || '0') || 0;
      var q = Math.max(0, parseFloat(qIn ? qIn.value : '0') || 0);
      var isDamaged = cSel && cSel.value === 'damaged';
      var val = isDamaged ? 0 : Math.round(q * rate * 100) / 100;
      if (vCell) vCell.textContent = val.toFixed(2);
      totQ += q;
      totV += val;
    });
    var tq = document.getElementById('retTotQty');
    var tv = document.getElementById('retTotVal');
    if (tq) tq.textContent = totQ.toFixed(3);
    if (tv) tv.textContent = 'Rs ' + totV.toFixed(2);
  }
  document.querySelectorAll('.ret-qty, .ret-cond').forEach(function (el) {
    el.addEventListener('input', syncRet);
    el.addEventListener('change', syncRet);
  });
  syncRet();
})();
</script>
<?php endif; ?>
