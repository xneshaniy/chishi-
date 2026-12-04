<?php $title = __('Expense Summary'); ?>
<form method="get" class="toolbar">
  <input type="hidden" name="r" value="reports/expense-summary">
  <select name="period">
    <option value="all" <?= $period==='all'?'selected':'' ?>><?= __('Custom range') ?></option>
    <option value="daily" <?= $period==='daily'?'selected':'' ?>><?= __('Daily expense report') ?></option>
    <option value="weekly" <?= $period==='weekly'?'selected':'' ?>><?= __('Weekly expense report') ?></option>
    <option value="monthly" <?= $period==='monthly'?'selected':'' ?>><?= __('Monthly expense report') ?></option>
    <option value="yearly" <?= $period==='yearly'?'selected':'' ?>><?= __('Yearly expense report') ?></option>
  </select>
  <input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>">
  <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('reports/expense-summary', ['from' => $from, 'to' => $to, 'period' => $period, 'export' => 'csv'])) ?>"><?= __('CSV') ?></a>
  <button class="btn btn-outline no-print" type="button" onclick="window.print()"><?= __('🖨 Print') ?></button>
</form>

<?php if (!empty($periodRows)): ?>
<div class="panel print-area" style="margin-bottom:12px">
  <h2><?= __('Period totals') ?></h2>
  <div class="table-wrap"><table class="tbl"><thead><tr><th><?= __('Period') ?></th><th class="num"><?= __('Vouchers') ?></th><th class="num"><?= __('Amount') ?></th></tr></thead>
  <tbody><?php foreach ($periodRows as $r): ?><tr><td><?= e($r['label']) ?></td><td class="num"><?= (int)$r['n'] ?></td><td class="num"><?= number_format($r['total'],2) ?></td></tr><?php endforeach; ?></tbody></table></div>
</div>
<?php endif; ?>

<div class="panel print-area"><h2><?= __('Category-wise expense report') ?> — <?= e(date_display($from)) ?> → <?= e(date_display($to)) ?></h2>
<div class="table-wrap"><table class="tbl"><thead><tr><th><?= __('Category') ?></th><th class="num"><?= __('Vouchers') ?></th><th class="num"><?= __('Amount') ?></th><th class="num"><?= __('% of Total') ?></th></tr></thead>
<tbody><?php foreach ($rows as $r): ?><tr><td><?= e($r['label']) ?></td><td class="num"><?= (int)$r['n'] ?></td><td class="num"><?= number_format($r['total'],2) ?></td><td class="num"><?= $sum > 0 ? number_format($r['total']/$sum*100,1) . '%' : '—' ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4" class="muted"><?= __('No posted expenses in range.') ?></td></tr><?php endif; ?></tbody>
<tfoot><tr><th><?= __('TOTAL') ?></th><th></th><th class="num"><?= number_format($sum,2) ?></th><th>100%</th></tr></tfoot></table></div></div>
