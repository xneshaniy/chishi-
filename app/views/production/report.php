<?php
$title = __('Production Report');
$canEditRun = is_owner_or_admin();
$canDeleteRun = is_owner_or_admin();
?>
<form method="get" class="toolbar no-print">
  <input type="hidden" name="r" value="production/report">
  <select class="f" name="mode" id="modeSel" style="min-width:130px">
    <option value="range" <?= $mode === 'range' ? 'selected' : '' ?>><?= __('Date range') ?></option>
    <option value="day" <?= $mode === 'day' ? 'selected' : '' ?>><?= __('Single day') ?></option>
    <option value="month" <?= $mode === 'month' ? 'selected' : '' ?>><?= __('Monthly') ?></option>
  </select>
  <span id="modeRange" style="display:<?= $mode === 'range' ? 'inline-flex' : 'none' ?>;gap:6px;align-items:center">
    <input type="date" class="f" name="from" value="<?= e($from) ?>"> <span class="muted">→</span> <input type="date" class="f" name="to" value="<?= e($to) ?>">
  </span>
  <span id="modeDay" style="display:<?= $mode === 'day' ? 'inline-flex' : 'none' ?>;gap:6px;align-items:center"><input type="date" class="f" name="date" value="<?= e($date) ?>"></span>
  <span id="modeMonth" style="display:<?= $mode === 'month' ? 'inline-flex' : 'none' ?>;gap:6px;align-items:center"><input type="month" class="f" name="month" value="<?= e($month) ?>"></span>
  <select class="f" name="product_id" style="min-width:220px"><option value=""><?= __('All products') ?></option><?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$productId === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['sku'] . ' — ' . $p['name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-primary" type="submit"><?= __('Apply') ?></button>
  <button class="btn btn-dark no-print" type="button" onclick="window.print()">🖨 <?= __('Print') ?></button>
</form>

<div class="print-area">

<div class="panel" style="margin-bottom:14px">
  <!-- Print header with company logo + date range -->
  <div class="print-only" style="margin-bottom:12px">
    <?= partial('partials/doc_head', ['docTitle' => __('PRODUCTION REPORT'), 'docNo' => date_display($from) . ' → ' . date_display($to), 'docDate' => date_display(today())]) ?>
  </div>
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
    <div>
      <h2 style="margin:0"><?= __('Production Report') ?></h2>
      <div class="muted" style="font-size:12px;margin-top:2px">
        <?= __('From') ?>: <strong><?= date_display($from) ?></strong> → <?= __('To') ?>: <strong><?= date_display($to) ?></strong>
        &nbsp;·&nbsp; <?= count($byProduct) ?> <?= __('products') ?>
        &nbsp;·&nbsp; <?= count($rows) ?> <?= __('entries') ?>
      </div>
    </div>
    <!-- Grand Total: visible on screen AND on print -->
    <div class="stat-chip" style="min-width:190px">
      <div class="sc-lbl"><?= __('Grand Total Produced (Packets)') ?></div>
      <div class="sc-val"><?= number_format((float)$grandTotal, 0) ?></div>
      <div class="sc-sub"><?= date_display($from) ?> → <?= date_display($to) ?></div>
    </div>
  </div>
</div>

<div class="panel" style="margin-bottom:14px">
  <h2><?= __('Per-Product Totals') ?> <span class="muted" style="font-size:11px;font-weight:400">(<?= count($byProduct) ?> <?= __('products') ?> · <?= date_display($from) ?> → <?= date_display($to) ?>)</span></h2>
  <?php if (!$byProduct): ?>
    <p class="muted"><?= __('No production records in this range.') ?></p>
  <?php else: ?>
    <div class="table-wrap"><table class="tbl">
      <thead><tr>
        <th>#</th>
        <th><?= __('Product Name') ?></th>
        <th><?= __('Date Range') ?></th>
        <th class="num"><?= __('Entries') ?></th>
        <th class="num"><?= __('Total Produced (Packets)') ?></th>
      </tr></thead>
      <tbody>
        <?php $i = 1; foreach ($byProduct as $p): ?>
        <tr>
          <td><?= $i++ ?></td>
          <td><strong><?= e($p['name']) ?></strong> <span class="mono muted">(<?= e($p['sku']) ?>)</span></td>
          <td><?= date_display($from) ?> → <?= date_display($to) ?></td>
          <td class="num"><?= (int)$p['entries'] ?></td>
          <td class="num" style="font-weight:700"><?= number_format((float)$p['qty'], 0) ?> <?= e(($p['kind'] ?? '') === 'finished' ? __('Packets') : ($p['unit_short'] ?? '')) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="font-weight:800;background:#f7f7f7">
          <th colspan="3"><?= __('Grand Total') ?></th>
          <th class="num"><?= count($rows) ?></th>
          <th class="num"><?= number_format((float)$grandTotal, 0) ?> <?= __('Packets') ?></th>
        </tr>
      </tfoot>
    </table></div>
  <?php endif; ?>
</div>

<div class="panel">
  <h2><?= __('Line Detail') ?></h2>
  <?php if (!$rows): ?>
    <p class="muted"><?= __('No production records in this range.') ?></p>
  <?php else: ?>
    <div class="table-wrap"><table class="tbl">
      <thead><tr>
        <th><?= __('Date') ?></th>
        <th><?= __('Product') ?></th>
        <th class="num"><?= __('Qty (Packets)') ?></th>
        <th><?= __('Batch') ?></th>
        <th><?= __('Reference') ?></th>
        <th><?= __('Recorded By') ?></th>
        <th class="no-print"><?= __('Actions') ?></th>
      </tr></thead>
      <tbody>
        <?php $ri = 0; foreach ($rows as $r): $ri++; ?>
        <tr>
          <td><?= date_display($r['row_date']) ?></td>
          <td><span class="mono"><?= e($r['sku']) ?></span> — <?= e($r['name']) ?></td>
          <td class="num"><?= number_format((float)$r['qty'], 0) ?> <?= e(($r['kind'] ?? '') === 'finished' ? __('Packets') : ($r['unit_short'] ?? '')) ?></td>
          <td><?= e($r['batch_no'] ?: '—') ?></td>
          <td class="mono"><?= e($r['run_no']) ?></td>
          <td><?= e($r['recorded_by'] ?: '—') ?></td>
          <td class="no-print" style="white-space:nowrap">
            <?php if (($r['source'] ?? '') === 'run' && (int)($r['run_id'] ?? 0) > 0): ?>
              <?php if ($canEditRun): ?>
              <a class="btn btn-outline btn-sm" href="<?= e(url('production/runs/' . (int)$r['run_id'] . '/edit')) ?>">✎ <?= __('Edit') ?></a>
              <?php endif; ?>
              <?php if ($canDeleteRun): ?>
              <button type="button" class="btn btn-danger btn-sm" onclick="document.getElementById('rprdlg<?= $ri ?>').showModal()">🗑 <?= __('Delete') ?></button>
              <dialog id="rprdlg<?= $ri ?>" style="border-radius:10px;border:1px solid #fca5a5;padding:20px;min-width:320px">
                <form method="post" action="<?= e(url('production/runs/' . (int)$r['run_id'] . '/reverse')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int)$r['run_id'] ?>">
                  <p style="font-weight:700;margin:0 0 8px">⚠️ <?= __('Reverse this production entry?') ?></p>
                  <p style="font-size:13px;color:#64748b;margin:0 0 12px">
                    <code><?= e($r['run_no']) ?></code> — <?= e($r['row_date']) ?> — <?= number_format((float)$r['qty'], 3) ?> <?= __('Packets') ?>
                  </p>
                  <p class="muted" style="font-size:11.5px;margin:0 0 12px"><?= __('Finished goods and raw material stock will be restored.') ?></p>
                  <label class="f"><?= __('Reason (required)') ?></label>
                  <input class="f" name="reason" required placeholder="<?= e(__('Enter reason…')) ?>" style="margin-bottom:14px">
                  <div style="display:flex;gap:8px;justify-content:flex-end">
                    <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()"><?= __('Back') ?></button>
                    <button type="submit" class="btn btn-danger">🗑 <?= __('Delete') ?></button>
                  </div>
                </form>
              </dialog>
              <?php endif; ?>
            <?php else: ?><span class="muted">—</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>

</div><!-- end .print-area -->

<style>
@media print {
  /* Keep table structure intact on print */
  .table-wrap { overflow: visible !important; }
  table.tbl { width: 100%; border-collapse: collapse; font-size: 11px; }
  table.tbl th, table.tbl td { border: 1px solid #ccc; padding: 4px 6px; }
  table.tbl tfoot tr { font-weight: 800; background: #f0f0f0 !important; -webkit-print-color-adjust: exact; }
  /* Grand total chip on print */
  .stat-chip { border: 1px solid #ccc; padding: 6px 12px; border-radius: 4px; display: inline-block; }
  .sc-lbl { font-size: 10px; color: #555; }
  .sc-val { font-size: 18px; font-weight: 800; }
  .sc-sub { font-size: 10px; color: #777; }
}
</style>

<script>
(function () {
  var sel = document.getElementById('modeSel');
  var ranges = { range: document.getElementById('modeRange'), day: document.getElementById('modeDay'), month: document.getElementById('modeMonth') };
  function sync() { var v = sel.value; for (var k in ranges) ranges[k].style.display = (k === v ? 'inline-flex' : 'none'); }
  sel.addEventListener('change', sync);
})();
</script>
