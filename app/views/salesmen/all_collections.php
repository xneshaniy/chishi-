<?php
$title = __('Salesman-Wise Collection / Payments');
if (!empty($print)):
?>
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title><?= e($title) ?></title>
<style>
  body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 20px; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
  th { background: #f3f4f6; }
  .num { text-align: right; }
  @media print { .no-print { display: none; } }
</style></head><body>
<div class="no-print" style="margin-bottom:10px"><button onclick="window.print()">🖨️ <?= __('Print') ?></button></div>
<h2>JUSTI NUMBER ONE ERP — <?= __('Salesman-Wise Collection Report') ?></h2>
<?php else: ?>
<?php partial('partials/salesmen_section_tabs', ['secTab' => 'collections']); ?>
<div class="section-hero" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
  <div>
    <h1><?= __('Salesman-Wise Collection / Payments') ?></h1>
    <p><?= __('Stage A: Customer collections held by salesmen. Submit to company Cash/Bank via each salesman\'s Remit tab (Stage B).') ?></p>
  </div>
  <a class="btn btn-outline" target="_blank" href="<?= e(url('salesmen/collections', array_filter($filters) + ['print' => 1])) ?>">🖨️ <?= __('Print Report') ?></a>
</div>

<?php if (!empty($smHoldings)): ?>
<div class="panel" style="margin-bottom:14px">
  <h3><?= __('Salesman Collection Holdings Summary (Stage A vs Stage B)') ?></h3>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Salesman') ?></th>
      <th class="num"><?= __('Collected') ?></th>
      <th class="num"><?= __('Submitted to Company') ?></th>
      <th class="num"><?= __('Held Cash') ?></th>
      <th class="num"><?= __('Held Bank') ?></th>
      <th class="num"><?= __('Total Held') ?></th>
      <th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($smHoldings as $sh): $smRow = $sh['salesman']; ?>
      <tr>
        <td><a href="<?= e(url('salesmen/' . (int)$smRow['id'] . '/customers')) ?>"><strong><?= e($smRow['name']) ?></strong></a></td>
        <td class="num"><?= money($sh['total_collected'], false) ?></td>
        <td class="num" style="color:var(--green)"><?= money($sh['total_remitted'], false) ?></td>
        <td class="num"><?= money($sh['held_cash'], false) ?></td>
        <td class="num"><?= money($sh['held_bank'], false) ?></td>
        <td class="num" style="font-weight:700;color:<?= $sh['held_total'] > 0.01 ? 'var(--red)' : 'var(--green)' ?>"><?= money($sh['held_total'], false) ?></td>
        <td><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$smRow['id'] . '/remit')) ?>"><?= __('Remit to Company') ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<?php if (Auth::can('salesmen.settle')): ?>
<form method="post" class="panel" style="margin-bottom:14px">
  <?= csrf_field() ?>
  <input type="hidden" name="idem_key" value="<?= e($idemKey) ?>">
  <h3><?= __('Record Customer Collection (Stage A)') ?></h3>
  <div class="form-grid">
    <div>
      <label class="f"><?= __('Collection Date *') ?></label>
      <input class="f" type="date" name="date" value="<?= e(today()) ?>" required>
    </div>
    <div>
      <label class="f"><?= __('Salesman *') ?></label>
      <select class="f" name="salesman_id" required>
        <option value=""><?= __('— Select Salesman —') ?></option>
        <?php foreach ($salesmen as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= (int)($filters['salesman_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Customer / Shop *') ?></label>
      <select class="f" name="customer_id" required>
        <option value=""><?= __('— Select Customer / Shop —') ?></option>
        <?php foreach ($customers as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Delivery Reference (optional)') ?></label>
      <select class="f" name="delivery_id">
        <option value=""><?= __('— None / On Account —') ?></option>
        <?php foreach ($deliveries as $dl): ?>
          <option value="<?= (int)$dl['id'] ?>"><?= e($dl['delivery_no']) ?> — <?= e($dl['customer_name']) ?> (Rem: Rs <?= money((float)$dl['total_amount'] - (float)$dl['amount_received'], false) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Amount Received (Rs) *') ?></label>
      <input class="f" type="number" step="0.01" min="0.01" name="amount" required>
    </div>
    <div>
      <label class="f"><?= __('Payment Method *') ?></label>
      <select class="f" name="payment_method" id="allColMethod">
        <option value="cash"><?= __('Cash') ?></option>
        <option value="bank"><?= __('Bank') ?></option>
      </select>
    </div>
    <div id="allColBankWrap" style="display:none">
      <label class="f"><?= __('Bank Account') ?></label>
      <select class="f" name="account_id">
        <option value=""><?= __('— Select Bank Account —') ?></option>
        <?php foreach ($bankAccounts as $ba): ?>
          <option value="<?= (int)$ba['id'] ?>"><?= e($ba['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Reference / Transaction No') ?></label>
      <input class="f" name="reference">
    </div>
    <div>
      <label class="f"><?= __('Notes') ?></label>
      <input class="f" name="notes">
    </div>
  </div>
  <div class="btn-group mt"><button class="btn btn-primary" type="submit"><?= __('Record Collection') ?></button></div>
</form>
<script>
document.getElementById('allColMethod').addEventListener('change', function(){
  document.getElementById('allColBankWrap').style.display = this.value === 'bank' ? '' : 'none';
});
</script>
<?php endif; ?>

<form method="get" class="toolbar" style="flex-wrap:wrap;gap:8px;margin-bottom:12px">
  <input type="hidden" name="r" value="salesmen/collections">
  <select class="f" name="salesman_id">
    <option value=""><?= __('All Salesmen') ?></option>
    <?php foreach ($salesmen as $s): ?>
      <option value="<?= (int)$s['id'] ?>" <?= (int)($filters['salesman_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="f" name="customer_id">
    <option value=""><?= __('All Customers') ?></option>
    <?php foreach ($customers as $c): ?>
      <option value="<?= (int)$c['id'] ?>" <?= (int)($filters['customer_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" class="f" name="from" value="<?= e($filters['from'] ?? '') ?>">
  <input type="date" class="f" name="to" value="<?= e($filters['to'] ?? '') ?>">
  <select class="f" name="payment_method">
    <option value=""><?= __('All Methods') ?></option>
    <option value="cash" <?= ($filters['payment_method'] ?? '') === 'cash' ? 'selected' : '' ?>><?= __('Cash') ?></option>
    <option value="bank" <?= ($filters['payment_method'] ?? '') === 'bank' ? 'selected' : '' ?>><?= __('Bank') ?></option>
  </select>
  <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('salesmen/collections')) ?>"><?= __('Reset') ?></a>
</form>
<?php endif; ?>

<div class="panel"><div class="table-wrap"><table class="tbl">
<thead><tr>
  <th><?= __('Collection Date') ?></th>
  <th><?= __('Salesman') ?></th>
  <th><?= __('Customer / Shop') ?></th>
  <th><?= __('Delivery / Ref') ?></th>
  <th class="num"><?= __('Amount Received') ?></th>
  <th><?= __('Method') ?></th>
  <th><?= __('Bank Account') ?></th>
  <th><?= __('Reference') ?></th>
  <th><?= __('Notes') ?></th>
  <th><?= __('Entered By') ?></th>
</tr></thead>
<tbody>
<?php $tot = 0; foreach ($rows as $r): $tot += (float)$r['amount']; ?>
  <tr>
    <td><?= e($r['date']) ?></td>
    <td><?= e($r['salesman_name']) ?></td>
    <td><?= e($r['customer_name'] ?? '—') ?></td>
    <td class="mono"><?= e($r['delivery_no'] ?? '—') ?></td>
    <td class="num"><strong><?= money($r['amount'], false) ?></strong></td>
    <td><?= e(strtoupper($r['payment_method'] ?? ($r['bank_amount'] > 0 ? 'bank' : 'cash'))) ?></td>
    <td><?= e($r['account_name'] ?? '—') ?></td>
    <td><?= e($r['reference'] ?: '—') ?></td>
    <td><?= e($r['notes'] ?: '—') ?></td>
    <td><?= e($r['entered_by_name'] ?? '—') ?></td>
  </tr>
<?php endforeach; ?>
<?php if (empty($rows)): ?><tr><td colspan="10" class="muted"><?= __('No collections found.') ?></td></tr><?php endif; ?>
</tbody>
<tfoot><tr>
  <th colspan="4" class="num"><?= __('Total') ?></th>
  <th class="num"><?= money($tot, false) ?></th>
  <th colspan="5"></th>
</tr></tfoot>
</table></div></div>

<?php if (!empty($print)): ?></body></html><?php endif; ?>
