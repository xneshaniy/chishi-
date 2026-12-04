<?php
/**
 * Payment History for one salary record.
 * Shows all payment transactions (installments) for this salary.
 */
$imgPhoto = fn($path) => !empty($path) ? photo_data_uri($path) : null;
$photo = $imgPhoto($p['photo_path'] ?? null);
$net   = (float)$p['net_pay'];
$paid  = (float)$p['amount_paid'];
$rem   = round(max(0, $net - $paid), 2);
$fullyPaid = $rem <= 0.005;
$period = date_display($p['period_start']) . ' → ' . date_display($p['period_end']);
$freqLabel = ($p['salary_frequency'] ?? $p['salary_type'] ?? 'monthly') === 'weekly' ? __('Weekly') : __('Monthly');

?>
<div class="simple-hero no-print" style="padding:14px 18px">
  <div class="greet" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <div style="text-align:center;min-width:100px">
      <?php if ($photo): ?>
        <img src="<?= e($photo) ?>" alt="<?= e($p['employee']) ?>" style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:1px solid var(--line)">
      <?php else: ?>
        <div style="width:80px;height:80px;border-radius:50%;background:#eef3ec;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;color:#0e5a34;border:1px solid var(--line)">
          <?= e(mb_strtoupper(mb_substr($p['employee'], 0, 1))) ?>
        </div>
      <?php endif; ?>
      <div style="margin-top:6px"><span class="badge gray"><?= e(strtoupper($freqLabel)) ?></span></div>
    </div>
    <div style="flex:1">
      <span style="font-size:20px;font-weight:800"><?= e($p['employee']) ?></span><br>
      <small><?= e($p['code']) ?> · <?= __('Salary Period') ?>: <strong><?= e($period) ?></strong></small>
    </div>
    <div class="btn-group" style="flex-wrap:wrap;gap:6px;justify-content:flex-end">
      <a class="btn btn-outline btn-sm" href="<?= e(url('salary-payments')) ?>"><?= __('← Back to Payment Records') ?></a>
    </div>
  </div>
</div>

<!-- Summary chips -->
<div class="stat-strip" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:14px">
  <div class="stat-chip"><div class="sc-lbl"><?= __('Net Payable') ?></div><div class="sc-val"><?= money($net) ?></div><div class="sc-sub"><?= __('total salary') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Total Paid') ?></div><div class="sc-val" style="color:#1d6530"><?= money($paid) ?></div><div class="sc-sub"><?= __('all installments') ?></div></div>
  <div class="stat-chip" style="border-color:<?= $fullyPaid ? '#1d6530' : '#f2b8b5' ?>">
    <div class="sc-lbl"><?= __('Remaining') ?></div>
    <div class="sc-val" style="color:<?= $fullyPaid ? '#1d6530' : '#8f1d13' ?>"><?= money($rem) ?></div>
    <div class="sc-sub"><?= $fullyPaid ? __('fully settled') : __('still payable') ?></div>
  </div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Payment Status') ?></div><div class="sc-val"><span class="badge <?= $fullyPaid ? 'green' : 'amber' ?>"><?= $fullyPaid ? __('PAID') : __('PARTIAL') ?></span></div><div class="sc-sub"><?= __('current status') ?></div></div>
</div>

<!-- Payment history table -->
<div class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
    <h2 style="margin:0"><?= __('Payment History') ?></h2>
    <span class="badge gray"><?= count($payments) ?> <?= __('transaction(s)') ?></span>
  </div>

  <?php if (empty($payments)): ?>
    <div class="table-wrap" style="margin-top:10px"><p class="muted"><?= __('No payment transactions recorded yet for this salary.') ?></p></div>
  <?php else: ?>
  <div class="table-wrap" style="margin-top:10px">
  <table class="tbl">
  <thead>
  <tr>
    <th><?= __('Date') ?></th>
    <th class="num"><?= __('Amount Paid') ?></th>
    <th><?= __('Method') ?></th>
    <th><?= __('Account') ?></th>
    <th><?= __('Reference') ?></th>
    <th><?= __('Recorded By') ?></th>
    <th><?= __('Remarks') ?></th>
    <th style="width:100px"><?= __('Status') ?></th>
  </tr>
  </thead>
  <tbody>
  <?php foreach ($payments as $pm): ?>
  <tr>
    <td><?= date_display($pm['date']) ?></td>
    <td class="num"><strong><?= money((float)$pm['amount']) ?></strong></td>
    <td><span class="badge gray" style="font-size:11px"><?= e(strtoupper($pm['account_type'] ?? $pm['payment_method'] ?? 'cash')) ?></span></td>
    <td><?= e($pm['account'] ?: '—') ?></td>
    <td class="mono">#<?= (int)$pm['id'] ?></td>
    <td><?= e($pm['recorded_by'] ?: __('System')) ?></td>
    <td><?= e($pm['notes'] ?: '—') ?></td>
    <td>
      <span class="badge <?= $pm['status'] === 'paid' ? 'green' : ($pm['status'] === 'pending' ? 'amber' : 'red') ?>">
        <?= e(strtoupper($pm['status'] ?? 'unknown')) ?>
      </span>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  </table>
  </div>
  <?php endif; ?>

  <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--line)">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
      <div>
        <strong><?= __('Summary:') ?></strong><br>
        <span class="muted"><?= __('Net Payable:') ?> <?= money($net) ?> · <?= __('Total Paid:') ?> <?= money($paid) ?> · <?= __('Remaining:') ?> <?= money($rem) ?></span>
      </div>
      <?php if (!$fullyPaid): ?>
        <a class="btn btn-primary btn-sm" href="<?= e(url('salary-payments')) ?>"><?= __('Record Another Payment') ?></a>
      <?php endif; ?>
    </div>
  </div>
</div>
