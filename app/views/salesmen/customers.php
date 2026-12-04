<?php
$title = __('Customers / Deliveries') . ' — ' . $sm['name'];
$t = $summary['totals'] ?? [];
partial('partials/sm_tabs', ['sm' => $sm, 'tab' => 'customers']);
?>

<div class="section-hero" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
  <div>
    <h1><?= e($sm['name']) ?> — <?= __('Customers / Shop Deliveries') ?></h1>
    <p><?= __('Customer-wise deliveries, collections (Stage A), and remittance summary (Stage B).') ?></p>
  </div>
  <div class="btn-group">
    <?php if (Auth::can('salesmen.settle')): ?>
      <a class="btn btn-primary" href="<?= e(url('salesmen/' . (int)$sm['id'] . '/deliveries/new')) ?>">+ <?= __('Record Delivery') ?></a>
      <a class="btn btn-outline" href="<?= e(url('salesmen/' . (int)$sm['id'] . '/collections')) ?>"><?= __('Record Collection') ?></a>
      <a class="btn btn-outline" href="<?= e(url('salesmen/' . (int)$sm['id'] . '/remit')) ?>"><?= __('Remit to Company') ?></a>
    <?php endif; ?>
  </div>
</div>

<div class="stats" style="margin-bottom:14px">
  <div class="stat"><span><?= __('Delivered (Packets)') ?></span><strong><?= qty($t['delivered_packets'] ?? 0) ?> Pkt</strong></div>
  <div class="stat"><span><?= __('Total Delivery Value') ?></span><strong><?= money($t['delivered_value'] ?? 0) ?></strong></div>
  <div class="stat"><span><?= __('Collected (Stage A)') ?></span><strong style="color:var(--green)"><?= money($t['total_collected'] ?? 0) ?></strong>
    <small class="muted">Cash: <?= money($t['cash_collected'] ?? 0, false) ?> · Bank: <?= money($t['bank_collected'] ?? 0, false) ?></small>
  </div>
  <div class="stat"><span><?= __('Submitted to Company (Stage B)') ?></span><strong><?= money($t['total_submitted'] ?? 0) ?></strong></div>
  <div class="stat"><span><?= __('Held by Salesman') ?></span><strong style="color:var(--amber)"><?= money($t['held_total'] ?? 0) ?></strong>
    <small class="muted">Cash: <?= money($t['held_cash'] ?? 0, false) ?> · Bank: <?= money($t['held_bank'] ?? 0, false) ?></small>
  </div>
  <div class="stat"><span><?= __('Customer Outstanding') ?></span><strong style="color:var(--red)"><?= money($t['customer_outstanding'] ?? 0) ?></strong></div>
</div>

<div class="panel" style="margin-bottom:14px">
  <h3><?= __('Assigned Customers & Shop-Wise Summary') ?></h3>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Customer / Shop') ?></th>
      <th><?= __('Area / Phone') ?></th>
      <th><?= __('Products Delivered (Packets)') ?></th>
      <th class="num"><?= __('Delivered Value') ?></th>
      <th class="num"><?= __('Collected') ?></th>
      <th class="num"><?= __('Remaining Due') ?></th>
      <th><?= __('Last Delivery') ?></th>
      <th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($summary['customers'] ?? [] as $row):
      $c = $row['customer'];
      $prods = implode(', ', array_map(fn($p) => $p['name'] . ' (' . qty($p['qty']) . ' Pkt)', $row['products'] ?? []));
    ?>
      <tr>
        <td><a href="<?= e(url('customers/' . (int)$c['id'] . '/ledger')) ?>"><strong><?= e($c['name']) ?></strong></a> <span class="mono muted" style="font-size:12px">(<?= e($c['code']) ?>)</span></td>
        <td><?= e(trim(($c['area'] ?? '') . ($c['phone'] ? ' · ' . $c['phone'] : ''), ' ·') ?: '—') ?></td>
        <td><?= e($prods ?: '—') ?></td>
        <td class="num"><?= money($row['delivered_value'], false) ?></td>
        <td class="num" style="color:var(--green)"><?= money($row['collected_amount'], false) ?></td>
        <td class="num" style="font-weight:700;color:<?= $row['remaining_due'] > 0.01 ? 'var(--red)' : 'var(--green)' ?>"><?= money($row['remaining_due'], false) ?></td>
        <td><?= e($row['last_delivery_date'] ?: '—') ?></td>
        <td><a class="btn btn-outline btn-sm" href="<?= e(url('customers/' . (int)$c['id'] . '/ledger')) ?>"><?= __('Ledger') ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($summary['customers'])): ?><tr><td colspan="8" class="muted"><?= __('No customers assigned or delivered yet.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<div class="panel" style="margin-bottom:14px">
  <h3><?= __('Customer Delivery History') ?></h3>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Date') ?></th>
      <th><?= __('Delivery No') ?></th>
      <th><?= __('Customer / Shop') ?></th>
      <th><?= __('Products (Packets)') ?></th>
      <th class="num"><?= __('Total') ?></th>
      <th class="num"><?= __('Received') ?></th>
      <th class="num"><?= __('Remaining') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($summary['delivery_history'] ?? [] as $d):
      $itemsStr = implode(', ', array_map(fn($it) => $it['product_name'] . ' × ' . qty($it['qty']) . ' @ ' . money($it['rate'], false), $d['items'] ?? []));
      $rem = round((float)$d['total_amount'] - (float)$d['amount_received'], 2);
    ?>
      <tr>
        <td><?= e($d['date']) ?></td>
        <td class="mono"><?= e($d['delivery_no']) ?></td>
        <td><a href="<?= e(url('customers/' . (int)$d['customer_id'] . '/ledger')) ?>"><?= e($d['customer_name']) ?></a></td>
        <td><?= e($itemsStr ?: '—') ?></td>
        <td class="num"><?= money($d['total_amount'], false) ?></td>
        <td class="num" style="color:var(--green)"><?= money($d['amount_received'], false) ?></td>
        <td class="num" style="color:<?= $rem > 0.01 ? 'var(--red)' : 'var(--green)' ?>"><?= money($rem, false) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($summary['delivery_history'])): ?><tr><td colspan="7" class="muted"><?= __('No deliveries recorded yet.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<div class="panel">
  <h3><?= __('Customer-Wise Collection Details') ?></h3>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Date') ?></th>
      <th><?= __('Receipt') ?></th>
      <th><?= __('Customer / Shop') ?></th>
      <th><?= __('Delivery Ref') ?></th>
      <th><?= __('Method') ?></th>
      <th class="num"><?= __('Amount') ?></th>
      <th class="num"><?= __('Remitted') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($summary['collection_list'] ?? [] as $col): ?>
      <tr>
        <td><?= e($col['date']) ?></td>
        <td class="mono"><?= e($col['collection_no']) ?></td>
        <td><?= e($col['customer_name'] ?? '—') ?></td>
        <td class="mono"><?= e($col['delivery_no'] ?? ($col['reference'] ?: '—')) ?></td>
        <td><?= e(strtoupper($col['payment_method'] ?? ($col['bank_amount'] > 0 ? 'bank' : 'cash'))) ?><?= $col['account_name'] ? ' · ' . e($col['account_name']) : '' ?></td>
        <td class="num"><strong><?= money($col['amount'], false) ?></strong></td>
        <td class="num"><?= money($col['remitted_amount'] ?? 0, false) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($summary['collection_list'])): ?><tr><td colspan="7" class="muted"><?= __('No collections recorded yet.') ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
