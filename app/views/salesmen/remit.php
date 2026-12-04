<?php
$title = __('Remit to Company') . ' — ' . $sm['name'];
partial('partials/sm_tabs', ['sm' => $sm, 'tab' => 'remit']);
?>

<div class="section-hero">
  <h1><?= e($sm['name']) ?> — <?= __('Stage B: Remit Customer Collections to Company') ?></h1>
  <p><?= __('Submit cash and bank collections held by the salesman to company Cash-in-Hand or Bank Account. Updates company Cash/Bank GL once.') ?></p>
</div>

<div class="stats" style="margin-bottom:14px">
  <div class="stat"><span><?= __('Total Collected (Stage A)') ?></span><strong><?= money($holdings['total_collected'] ?? 0) ?></strong></div>
  <div class="stat"><span><?= __('Total Remitted (Stage B)') ?></span><strong style="color:var(--green)"><?= money($holdings['total_remitted'] ?? 0) ?></strong></div>
  <div class="stat"><span><?= __('Held Cash (Unsubmitted)') ?></span><strong style="color:var(--amber)"><?= money($holdings['held_cash'] ?? 0) ?></strong></div>
  <div class="stat"><span><?= __('Held Bank (Unsubmitted)') ?></span><strong style="color:var(--amber)"><?= money($holdings['held_bank'] ?? 0) ?></strong></div>
  <div class="stat"><span><?= __('Total Held by Salesman') ?></span><strong style="color:var(--red)"><?= money($holdings['held_total'] ?? 0) ?></strong></div>
</div>

<?php if (Auth::can('salesmen.settle')): ?>
<form method="post" class="panel" style="margin-bottom:14px">
  <?= csrf_field() ?>
  <input type="hidden" name="idem_key" value="<?= e($idemKey) ?>">
  <h3><?= __('Submit Collected Money to Company') ?></h3>
  <div class="form-grid">
    <div>
      <label class="f"><?= __('Submission Date *') ?></label>
      <input class="f" type="date" name="date" value="<?= e(today()) ?>" required>
    </div>
    <div>
      <label class="f"><?= __('Cash Submitted (Rs)') ?></label>
      <input class="f" type="number" step="0.01" min="0" name="cash_amount" value="<?= e(number_format((float)($holdings['held_cash'] ?? 0), 2, '.', '')) ?>">
    </div>
    <div>
      <label class="f"><?= __('Cash-in-Hand Account') ?></label>
      <select class="f" name="cash_account_id">
        <?php foreach ($cashAccounts as $ca): ?>
          <option value="<?= (int)$ca['id'] ?>"><?= e($ca['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Bank Submitted (Rs)') ?></label>
      <input class="f" type="number" step="0.01" min="0" name="bank_amount" value="<?= e(number_format((float)($holdings['held_bank'] ?? 0), 2, '.', '')) ?>">
    </div>
    <div>
      <label class="f"><?= __('Bank Account') ?></label>
      <select class="f" name="bank_account_id">
        <option value=""><?= __('— Select Bank Account —') ?></option>
        <?php foreach ($bankAccounts as $ba): ?>
          <option value="<?= (int)$ba['id'] ?>"><?= e($ba['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="f"><?= __('Bank Reference / Slip No') ?></label>
      <input class="f" name="bank_reference">
    </div>
  </div>

  <?php if (!empty($unremitted)): ?>
  <h4 class="mt"><?= __('Link to Unremitted Customer Collections (optional — FIFO if unchecked)') ?></h4>
  <div class="table-wrap" style="max-height:200px;overflow:auto"><table class="tbl">
    <thead><tr><th></th><th><?= __('Date') ?></th><th><?= __('Collection No') ?></th><th><?= __('Customer') ?></th><th><?= __('Method') ?></th><th class="num"><?= __('Unremitted') ?></th></tr></thead>
    <tbody>
    <?php foreach ($unremitted as $u): $unrem = round((float)$u['amount'] - (float)($u['remitted_amount'] ?? 0), 2); ?>
      <tr>
        <td><input type="checkbox" name="collection_ids[]" value="<?= (int)$u['id'] ?>"></td>
        <td><?= e($u['date']) ?></td>
        <td class="mono"><?= e($u['collection_no']) ?></td>
        <td><?= e($u['customer_name'] ?? '—') ?></td>
        <td><?= e(strtoupper($u['payment_method'] ?? 'cash')) ?></td>
        <td class="num"><?= money($unrem, false) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <label class="f mt"><?= __('Notes') ?></label>
  <input class="f" name="notes" placeholder="<?= e(__('Optional remittance notes')) ?>">
  <div class="btn-group mt">
    <button class="btn btn-primary" type="submit"><?= __('Submit Remittance to Company') ?></button>
  </div>
</form>
<?php endif; ?>

<div class="panel">
  <h3><?= __('Remittance History (Stage B)') ?></h3>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Date') ?></th>
      <th><?= __('Receipt No') ?></th>
      <th class="num"><?= __('Cash') ?></th>
      <th class="num"><?= __('Bank') ?></th>
      <th class="num"><?= __('Total') ?></th>
      <th><?= __('Accounts') ?></th>
      <th><?= __('Received By') ?></th>
      <th><?= __('Notes') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($remittances as $r): ?>
      <tr>
        <td><?= e($r['date']) ?></td>
        <td class="mono"><?= e($r['receipt_no'] ?: ('SP-' . $r['id'])) ?></td>
        <td class="num"><?= money($r['cash_amount'], false) ?></td>
        <td class="num"><?= money($r['bank_amount'], false) ?></td>
        <td class="num"><strong><?= money($r['total_amount'], false) ?></strong></td>
        <td><?= e(trim(($r['cash_account_name'] ?? '') . ($r['bank_account_name'] ? ' / ' . $r['bank_account_name'] : ''), ' /') ?: '—') ?></td>
        <td><?= e($r['received_by_name'] ?? '—') ?></td>
        <td><?= e($r['notes'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($remittances)): ?><tr><td colspan="8" class="muted"><?= __('No remittances posted yet.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
