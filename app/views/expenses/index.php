<?php $title = __('Factory Expense Management'); ?>
<div class="expense-page">
  <div class="expense-hero">
    <div><h2><?= __('Factory Expense Management') ?></h2><p class="muted"><?= __('Category-based factory expenses, real totals and professional filtering.') ?></p></div>
    <div class="btn-group">
      <?php if (is_owner_or_admin()): ?><a class="btn btn-outline" href="<?= e(url('expenses/categories')) ?>"><?= __('Categories') ?></a><?php endif; ?>
      <a class="btn btn-outline" href="<?= e(url('reports/expense-summary')) ?>"><?= __('Expense Reports') ?></a>
      <?php if (Auth::can('expenses.create')): ?><a class="btn btn-primary" href="<?= e(url('expenses/new')) ?>"><?= __('+ New Expense') ?></a><?php endif; ?>
    </div>
  </div>

  <div class="stat-strip expense-stats">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Expenses') ?></div><div class="sc-val"><?= money($postedTotal) ?></div><div class="sc-sub"><?= e(date_display($from)) ?> – <?= e(date_display($to)) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('This Month’s Expenses') ?></div><div class="sc-val"><?= money($monthTotal) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Today’s Expenses') ?></div><div class="sc-val"><?= money($todayTotal) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Factory Maintenance Total') ?></div><div class="sc-val"><?= money($factoryTotal) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Vehicle Repair Total') ?></div><div class="sc-val"><?= money($vehicleTotal) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Bonus & Gifts Total') ?></div><div class="sc-val"><?= money($bonusTotal) ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Utilities Total') ?></div><div class="sc-val"><?= money($utilitiesTotal) ?></div></div>
  </div>

  <div class="category-totals-panel">
    <h3><?= __('Each category total') ?></h3>
    <div class="category-totals">
      <?php foreach ($categoryTotals as $ct): ?>
        <a class="category-total <?= $cat === (int)$ct['id'] ? 'active' : '' ?>" href="<?= e(url('expenses', ['category_id' => (int)$ct['id'], 'from' => $from, 'to' => $to, 'status' => $status, 'q' => $q])) ?>">
          <span><?= e($ct['name']) ?></span><strong><?= money($ct['total']) ?></strong><small><?= (int)$ct['n'] ?> <?= __('records') ?></small>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($otherCategoryTotals): ?>
      <div class="muted" style="font-size:12px;margin-top:8px"><?= __('Other Category Totals') ?>: <?= count($otherCategoryTotals) ?></div>
    <?php endif; ?>
  </div>

  <nav class="tabs-bar expense-tabs" aria-label="<?= e(__('Expense categories')) ?>">
    <a href="<?= e(url('expenses', ['from' => $from, 'to' => $to, 'status' => $status, 'q' => $q])) ?>" class="<?= $cat === 0 ? 'on' : '' ?>"><?= __('All Expenses') ?></a>
    <?php foreach ($categories as $c): ?>
      <a href="<?= e(url('expenses', ['category_id' => (int)$c['id'], 'from' => $from, 'to' => $to, 'status' => $status, 'q' => $q])) ?>" class="<?= $cat === (int)$c['id'] ? 'on' : '' ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </nav>

  <form method="get" class="toolbar expense-filter">
    <input type="hidden" name="r" value="expenses">
    <input type="hidden" name="category_id" value="<?= (int)$cat ?>">
    <input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>">
    <input name="q" placeholder="<?= e(__('Search…')) ?>" value="<?= e($q) ?>">
    <select name="status"><option value=""><?= __('All') ?></option><?php foreach (['pending','posted','rejected','reversed'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= strtoupper($s) ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
    <a class="btn btn-outline" href="<?= e(url('expenses', ['from' => $from, 'to' => $to, 'q' => $q, 'category_id' => $cat, 'status' => $status, 'export' => 'csv'])) ?>"><?= __('CSV') ?></a>
  </form>

  <div class="alert alert-info"><?= __('Period expenses:') ?><strong><?= money($sum) ?></strong></div>
  <div class="panel"><div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('No.') ?></th><th><?= __('Date') ?></th><th><?= __('Category') ?></th><th><?= __('Payee') ?></th><th><?= __('Description') ?></th><th><?= __('Category details') ?></th><th><?= __('Via') ?></th><th class="num"><?= __('Amount') ?></th><th><?= __('Status') ?></th><th></th></tr></thead>
    <tbody><?php foreach ($p['rows'] as $x):
      $metadata = json_decode((string)($x['metadata'] ?? ''), true);
      $metaText = '';
      if (is_array($metadata)) { $parts=[]; foreach ($metadata as $k=>$v) { $parts[] = ucwords(str_replace(['_','-'],' ',$k)) . ': ' . $v; } $metaText = implode(' · ', $parts); }
    ?><tr>
      <td class="mono"><?= e($x['expense_no']) ?></td><td><?= date_display($x['date']) ?></td><td><?= e($x['category']) ?></td><td><?= e($x['payee'] ?? '—') ?></td><td style="max-width:260px"><?= e($x['description'] ?? '') ?></td><td style="max-width:280px;font-size:12px"><?= e($metaText ?: '—') ?></td>
      <td><span class="badge gray"><?= e(strtoupper($x['payment_type'])) ?></span></td><td class="num"><?= money($x['amount']) ?></td>
      <td><span class="badge <?= ['pending'=>'amber','posted'=>'green','rejected'=>'red','reversed'=>'red'][$x['status']] ?? 'gray' ?>"><?= e(strtoupper($x['status'])) ?></span></td>
      <td class="btn-group"><a class="btn btn-outline btn-sm" href="<?= e(url('expenses/' . (int)$x['id'])) ?>"><?= __('View/Print') ?></a>
      <?php if ($x['status'] === 'pending'): ?>
        <?php if (Auth::can('approvals.decide')): ?><form method="post" action="<?= e(url('expenses/' . (int)$x['id'] . '/post')) ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit"><?= __('Approve & Post') ?></button></form><?php else: ?><span class="badge amber"><?= __('Awaiting Admin approval') ?></span><?php endif; ?>
      <?php endif; ?>
      <?php if ($x['status'] === 'posted' && Auth::can('journal.reverse')): ?><form method="post" action="<?= e(url('expenses/' . (int)$x['id'] . '/reverse')) ?>" style="display:inline" data-confirm="<?= e(__('Reverse this expense?')) ?>"><?= csrf_field() ?><input type="hidden" name="reason" value="Expense reversal"><button class="btn btn-danger btn-sm" type="submit"><?= __('Reverse') ?></button></form><?php endif; ?>
      </td></tr>
    <?php endforeach; ?><?php if (!$p['rows']): ?><tr><td colspan="10" class="muted"><?= __('No expenses in range.') ?></td></tr><?php endif; ?></tbody></table></div>
    <?= pager_html($p, 'expenses', ['from' => $from, 'to' => $to, 'q' => $q, 'category_id' => $cat, 'status' => $status]) ?></div>
</div>

<style>
.expense-hero { display:flex; justify-content:space-between; gap:12px; align-items:flex-start; flex-wrap:wrap; margin-bottom:12px; }
.expense-stats { grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); margin-bottom:12px; }
.category-totals-panel { background:#fff; border:1px solid var(--line,#d8dee3); border-radius:10px; padding:12px; margin-bottom:12px; }
.category-totals-panel h3 { margin:0 0 8px; font-size:14px; }
.category-totals { display:grid; grid-template-columns:repeat(auto-fill,minmax(190px,1fr)); gap:8px; }
.category-total { display:flex; flex-direction:column; gap:3px; border:1px solid var(--line,#d8dee3); border-radius:8px; padding:8px; text-decoration:none; background:#fafafa; }
.category-total.active { border-color:#0e5a34; background:#f0f7f3; }
.category-total span { font-size:12px; font-weight:700; }
.category-total strong { font-size:15px; }
.category-total small { color:#6b7280; }
.expense-tabs { overflow-x:auto; }
.expense-filter { flex-wrap:wrap; }
</style>
