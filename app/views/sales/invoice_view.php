<?php $title = __('Invoice') . e($inv['invoice_no']); $co = cfg('app.company'); ?>
<div class="print-area">
<div class="panel" style="box-shadow:none;border:none">
  <div style="display:flex;justify-content:space-between;gap:20px;border-bottom:3px double var(--charcoal);padding-bottom:12px;margin-bottom:14px">
    <img src="<?= e(setting('logo_path', 'assets/img/ctc-logo.svg')) ?>" alt="<?= __('Logo') ?>" style="height:110px">
    <div style="text-align:right">
      <strong style="font-size:20px"><?= e(setting('company_name', $co)) ?></strong><br>
      <span class="muted"><?= e(setting('address')) ?></span><br>
      <?php if (setting('phone')): ?><span class="muted"><?= __('Phone:') ?><?= e(setting('phone')) ?></span><br><?php endif; ?>
      <?php if (setting('ntn') || setting('strn')): ?><span class="muted"><?= __('NTN:') ?><?= e(setting('ntn')) ?> <?= setting('strn') ? '· STRN: ' . e(setting('strn')) : '' ?></span><?php endif; ?>
    </div>
  </div>
  <div style="display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap">
    <div>
      <?php if (!empty($inv['customer_id'])): ?>
        <div class="help"><?= __('BILL TO') ?></div>
        <strong style="font-size:15px"><?= e($inv['customer']) ?></strong><br>
        <?= e($inv['customer_address'] ?? '') ?><?= $inv['area'] ? '<br>Area: ' . e($inv['area']) : '' ?><?= $inv['customer_phone'] ? '<br>Ph: ' . e($inv['customer_phone']) : '' ?><?= $inv['customer_ntn'] ? '<br>NTN: ' . e($inv['customer_ntn']) : '' ?>
      <?php else: ?>
        <div class="help"><?= __('ISSUED BY — SALESMAN') ?></div>
        <?php if (!empty($inv['salesman'])): ?>
          <strong style="font-size:15px"><?= e($inv['salesman']) ?></strong><br>
          <?= e($inv['salesman_code'] ?? '') ?><?= !empty($inv['salesman_area']) ? '<br>Area: ' . e($inv['salesman_area']) : '' ?><br>
          <?= __('Walk-in / counter sale') ?>
        <?php else: ?>
          <strong style="font-size:15px"><?= __('Walk-in / counter sale') ?></strong>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <div style="text-align:right">
      <div class="help"><?= __('INVOICE') ?></div>
      <strong class="mono" style="font-size:20px"><?= e($inv['invoice_no']) ?></strong><br><?= __('Date:') ?><?= date_display($inv['date']) ?><?= $inv['due_date'] ? '<br>' . __('Due:') . '<strong>' . date_display($inv['due_date']) . '</strong>' : '' ?><br><?= __('Type:') ?><?= strtoupper(e($inv['payment_type'])) ?><?php if (!empty($inv['bonus_scheme'])): ?><br><?= __('Bonus Scheme:') ?><strong><?= e($inv['bonus_scheme']) ?></strong><?php endif; ?><?= $inv['salesman'] ? '<br>Salesman: ' . e($inv['salesman']) : '' ?>
    </div>
  </div>
  <?php $paidQty = 0.0; $bonusQty = 0.0; foreach ($items as $it) { if ((int)$it['is_bonus'] === 1) $bonusQty += (float)$it['qty']; else $paidQty += (float)$it['qty']; } ?>
  <div class="table-wrap"><table class="tbl" style="margin-top:12px">
    <thead><tr><th>#</th><th><?= __('Description') ?></th><th class="num"><?= __('Qty (Packets)') ?></th><th class="num"><?= __('Rate') ?></th><th class="num"><?= __('Disc.') ?></th><th class="num"><?= __('Amount') ?></th></tr></thead>
    <tbody>
    <?php $i = 1; foreach ($items as $it): ?>
      <tr><td><?= $i++ ?></td><td><?= e($it['name']) ?><?= $it['is_bonus'] ? ' <span class="badge green">BONUS / FREE</span>' : '' ?><br><span class="muted mono" style="font-size:11px"><?= e($it['sku']) ?></span></td>
      <td class="num"><?= qty($it['qty']) ?> <?= __('Packets') ?></td><td class="num"><?= number_format($it['unit_price'], 2) ?></td><td class="num"><?= number_format($it['discount'], 2) ?></td><td class="num"><?= number_format($it['line_total'], 2) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr><th colspan="6" style="text-align:right"><?= __('Subtotal') ?></th><th class="num"><?= number_format($inv['subtotal'], 2) ?></th></tr>
      <?php if ($inv['discount'] > 0): ?><tr><th colspan="6" style="text-align:right"><?= __('Discount') ?></th><th class="num">− <?= number_format($inv['discount'], 2) ?></th></tr><?php endif; ?>
      <tr><th colspan="6" style="text-align:right"><?= __('Sales Tax') ?></th><th class="num"><?= number_format($inv['tax'], 2) ?></th></tr>
      <tr><th colspan="6" style="text-align:right;font-size:16px"><?= __('GRAND TOTAL') ?></th><th class="num" style="font-size:16px"><?= __('Rs') ?><?= number_format($inv['total'], 2) ?></th></tr>
    </tfoot>
  </table></div>
  <?php if ($bonusQty > 0): ?><p class="help" style="margin:6px 0 0"><?= __('Physical quantity') ?>: <strong><?= number_format($paidQty + $bonusQty, 3) ?></strong> <?= __('Packets') ?> (<?= __('paid') ?> <?= number_format($paidQty, 3) ?> + <?= __('bonus') ?> <?= number_format($bonusQty, 3) ?>)</p><?php endif; ?>
  <?php if ($inv['payment_type'] === 'credit'): ?>
  <div class="stat-strip" style="grid-template-columns:repeat(auto-fill,minmax(170px,1fr));margin-top:10px">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Collected So Far') ?></div><div class="sc-val"><?= money((float)($inv['paid_amount'] ?? 0)) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Remaining Balance') ?></div><div class="sc-val" style="color:<?= (float)($inv['balance_amount'] ?? 0) > 0 ? '#8f1d13' : '#1d6530' ?>"><?= money((float)($inv['balance_amount'] ?? 0)) ?></div></div>
  </div>
  <?php endif; ?>
  <p style="margin:12px 0 4px"><strong><?= __('Amount in words:') ?></strong> <?= e(amount_in_words((float)$inv['total'])) ?></p>
  <?php if (setting('terms')): ?><p class="help"><strong><?= __('Terms:') ?></strong> <?= e(setting('terms')) ?></p><?php endif; ?>
  <?php if (setting('bank_name')): ?><p class="help"><?= __('Payment by bank transfer:') ?><?= e(setting('bank_name')) ?> — <?= e(setting('bank_account_title')) ?> — <?= e(setting('bank_account_no')) ?></p><?php endif; ?>
  <?php if (setting('invoice_footer')): ?><p class="help" style="border-top:1px solid #ddd;padding-top:6px"><?= e(setting('invoice_footer')) ?></p><?php endif; ?>
      <?php if ($inv['status'] === 'pending'): ?><div class="alert alert-warn no-print"><strong><?= __('PENDING APPROVAL') ?></strong> — this invoice is not posted. Stock will not move and no journal will be created until Owner/Admin approves it in the Admin Console (discount below minimum or restricted bonus).</div><?php endif; ?>
  <?php if ($inv['authorized_by']): $authBy = db_val('SELECT full_name FROM users WHERE id = ?', [(int)$inv['authorized_by']]); ?><p class="help"><?= __('Bonus/discount authorised by:') ?><strong><?= e($authBy) ?></strong></p><?php endif; ?>
  <p class="help"><?= __('Status:') ?><?= e(strtoupper($inv['status'])) ?><?= $inv['status'] === 'reversed' ? ' — THIS INVOICE WAS REVERSED' : '' ?><?= $inv['status'] === 'pending' ? ' — AWAITING ADMIN APPROVAL' : '' ?><?= __('· Generated') ?><?= dt_display(now_local()) ?></p>
</div>
</div>

<?php if ($inv['payment_type'] === 'credit' && $inv['status'] === 'posted'): ?>
<section class="panel no-print" style="margin-top:10px" id="collect">
  <h3 style="font-size:13px;margin-top:0"><?= __('Collect Payment Against This Invoice') ?></h3>
  <?php if ((float)($inv['balance_amount'] ?? 0) <= 0.009): ?>
    <p class="muted"><?= __('Fully paid — no further collection needed.') ?></p>
  <?php elseif (!Auth::can('sales.create') && !Auth::can('salesmen.settle')): ?>
    <p class="muted"><?= __('Only authorized users can collect payments.') ?></p>
  <?php else: ?>
  <form method="post" action="<?= e(url('sales/invoices/' . (int)$inv['id'] . '/collect')) ?>" class="form-grid">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$inv['id'] ?>"><?= idempotency_input() ?>
    <input type="hidden" name="total_amount" id="collectTotal" value="0.00">
    <div><label class="f"><?= __('Collection Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
    <div><label class="f"><?= __('Collected By Salesman') ?></label><select class="f" name="collected_by_salesman_id" required>
      <?php foreach ($salesmen ?? [] as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === (int)($inv['salesman_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['code'] . ' — ' . $s['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div><label class="f"><?= __('Cash Amount') ?></label><input class="f" type="number" step="0.01" min="0" name="cash_amount" id="collectCash" value="0.00"></div>
    <div><label class="f"><?= __('Bank Amount') ?></label><input class="f" type="number" step="0.01" min="0" name="bank_amount" id="collectBank" value="0.00"></div>
    <div><label class="f"><?= __('Cash Account') ?></label><select class="f" name="cash_account_id"><?php foreach ($cashAccounts ?? [] as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="f"><?= __('Bank Account') ?></label><select class="f" name="bank_account_id"><option value=""><?= __('— not used —') ?></option><?php foreach ($bankAccounts ?? [] as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="f"><?= __('Bank Reference') ?></label><input class="f" name="bank_reference"></div>
    <div class="span-2"><label class="f"><?= __('Notes') ?></label><input class="f" name="notes"></div>
    <div class="span-2"><button class="btn btn-primary" type="submit"><?= __('Add Collection') ?></button></div>
    <div class="span-2"><p class="help" id="collectMsg"><?= __('Cash + Bank is calculated automatically. The same invoice balance is reduced, whichever salesman collects.') ?></p></div>
  </form>
  <?php endif; ?>
  <?php if ($payments): ?>
    <h3 style="font-size:13px;margin:14px 0 6px"><?= __('Collection History') ?></h3>
    <div class="table-wrap"><table class="tbl"><thead><tr><th><?= __('Date') ?></th><th><?= __('Receipt') ?></th><th><?= __('Collected By') ?></th><th class="num"><?= __('Cash') ?></th><th class="num"><?= __('Bank') ?></th><th class="num"><?= __('Total') ?></th></tr></thead><tbody>
      <?php foreach ($payments as $p): ?><tr><td><?= date_display($p['date']) ?></td><td class="mono"><?= e($p['receipt_no'] ?: ('SP-' . (int)$p['id'])) ?></td><td><?= e($p['collector'] ?: '—') ?></td><td class="num"><?= money((float)$p['cash_amount']) ?></td><td class="num"><?= money((float)$p['bank_amount']) ?></td><td class="num"><?= money((float)$p['total_amount']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if (is_owner_or_admin()): ?>
<section class="panel no-print" style="margin-top:10px">
  <h3 style="font-size:13px;margin-top:0"><?= __('Change Collection Salesman') ?></h3>
  <form method="post" action="<?= e(url('sales/invoices/' . (int)$inv['id'] . '/change-salesman')) ?>" class="form-grid">
    <?= csrf_field() ?>
    <div class="span-2"><label class="f"><?= __('New Salesman') ?></label><select class="f" name="salesman_id" required>
      <?php foreach ($salesmen ?? [] as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === (int)($inv['salesman_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['code'] . ' — ' . $s['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="span-2"><p class="help"><?= __('The invoice number, customer and outstanding balance stay the same. Only collection responsibility moves.') ?></p></div>
    <div class="span-2"><button class="btn btn-outline" type="submit"><?= __('Update Salesman') ?></button></div>
  </form>
</section>
<?php endif; ?>

<script>
(function(){
  var c = document.getElementById('collectCash'), b = document.getElementById('collectBank'), t = document.getElementById('collectTotal'), msg = document.getElementById('collectMsg');
  if (!c || !b || !t) return;
  function sync(){
    var cash = parseFloat(c.value || 0) || 0, bank = parseFloat(b.value || 0) || 0, sum = cash + bank;
    t.value = sum.toFixed(2);
    if (msg) msg.textContent = '<?= e(__('Total to collect')) ?>: Rs ' + sum.toFixed(2);
  }
  c.addEventListener('input', sync); b.addEventListener('input', sync); sync();
})();
</script>

<div class="btn-group no-print mt">
  <button class="btn btn-dark" onclick="window.print()"><?= __('🖨 Print / Save as PDF') ?></button>
  <a class="btn btn-outline" href="<?= e(url('sales/returns/new', ['invoice_id' => (int)$inv['id']])) ?>"><?= __('Create Return') ?></a>
  <?php if (Auth::can('journal.reverse') && $inv['status'] === 'posted'): ?>
  <form method="post" action="<?= e(url('sales/invoices/' . (int)$inv['id'] . '/reverse')) ?>" data-confirm="<?= e(__('Reverse this invoice? Stock will be restored and a reversal journal posted. This cannot be undone.')) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="reason" value="Customer return / correction — <?= e($inv['invoice_no']) ?>"><button class="btn btn-danger" type="submit"><?= __('Reverse Invoice') ?></button></form>
  <?php endif; ?>
  <a class="btn btn-outline" href="<?= e($backUrl ?? url('sales/invoices')) ?>"><?= __('Back to List') ?></a>
</div>
