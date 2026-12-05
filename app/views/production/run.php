<?php
$title = __('Daily Production Entry');

$entryDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($entryDate ?? '')) ? (string)$entryDate : today();
$dayRuns = $dayRuns ?? [];
$dayRunItems = $dayRunItems ?? [];
$dayRmTotals = $dayRmTotals ?? [];
$monthPackets = (float)($monthPackets ?? 0);

$dayPackets = 0.0;
$dayRmKg = 0.0;
foreach ($dayRuns as $dr) {
    $dayPackets += (float)$dr['packets'];
    $dayRmKg += (float)($dayRmTotals[(int)$dr['id']] ?? 0);
}

$canEditRun = is_owner_or_admin();
$reportPackets = 0.0;
$reportRm = 0.0;
foreach ($runs as $run) {
    $reportPackets += (float)$run['packets'];
    $reportRm += (float)($rmTotals[(int)$run['id']] ?? 0);
}
?>
<?php partial('partials/approval_notice', ['noticeKey' => 'Manager daily work approval notice']); ?>
<style>
/* Scoped styles — Daily Production Entry */
.prod-entry-form{padding:0;overflow:hidden}
.prod-entry-sticky{position:sticky;top:70px}
.prod-entry-card{padding:0;overflow:hidden;border-color:#bbf7d0}
.prod-subtabs{display:flex;gap:6px;flex-wrap:wrap;margin:12px 0 0;padding:6px;border:1px solid var(--line);border-radius:10px;background:#fff}
.prod-subtabs a{padding:7px 12px;border-radius:7px;color:var(--muted);font-size:12px;font-weight:700}
.prod-subtabs a.on{background:var(--brand);color:#fff}
.prod-entry-head{padding:14px 18px;background:linear-gradient(135deg,var(--brand-dark),var(--brand-light));color:#fff}
.prod-entry-head h2{margin:0;border:0;padding:0;font-size:15px;color:#fff}
.prod-entry-head p{margin:4px 0 0;font-size:11.5px;color:#cfe6d4}
.prod-entry-body{padding:16px 18px}
.prod-sec-title{font-size:10.5px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:var(--muted);margin:14px 0 8px;display:flex;align-items:center;gap:6px}
.prod-sec-title:first-child{margin-top:0}
.prod-sec{border:1px solid var(--line);border-radius:12px;padding:16px;margin-top:16px;background:#fff}
.prod-sec.blue{border-color:#bae6fd;background:#f8fcff}
.prod-sec.green{border-color:#bbf7d0;background:#f8fdf9}
.prod-sec-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.prod-sec-head h3{margin:0;font-size:15px;font-weight:800}
.prod-sec-head small{font-size:11.5px;color:var(--muted)}
.prod-num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:7px;background:var(--brand);color:#fff;font-size:12px;margin-right:8px}
.prod-bom{background:#fff;border:1px solid #86efac;border-radius:10px;padding:12px;margin-top:12px}
.prod-bom-title{font-size:12px;font-weight:800;color:#166534;margin-bottom:6px}
.prod-total{display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:13px}
.prod-total strong{font-size:19px;color:#0369a1}
.prod-savebar{margin-top:16px;padding-top:14px;border-top:1px solid var(--line);display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.prod-details summary{font-size:13px;font-weight:700;color:#166534;cursor:pointer}
.prod-chk{display:flex;align-items:center;gap:6px;font-weight:700;cursor:pointer;color:#166534;font-size:12px}
.prod-entry-foot{font-size:10.5px;color:var(--muted);margin:9px 0 0;text-align:center}
@media(max-width:900px){.prod-entry-sticky{position:static}.prod-entry-body{padding:14px}.prod-savebar .btn{flex:1}}
</style>

<!-- ═══════════ PAGE HERO ═══════════ -->
<div class="simple-hero no-print" style="padding:14px 20px 0;margin-bottom:0">
  <div class="greet">
    <span style="font-size:22px;font-weight:800">🎯 <?= __('Daily Production Entry') ?></span><br>
    <small><?= __('Finished goods will be added to stock and raw materials deducted via BOM') ?></small>
  </div>
  <div class="no-print" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <a class="btn btn-outline" href="<?= e(url('production/report')) ?>">📊 <?= __('Full Report') ?></a>
    <a class="btn btn-outline" href="<?= e(url('inventory/raw-usage')) ?>">📋 <?= __('Daily RM Usage') ?></a>
    <button class="btn btn-outline no-print" onclick="window.print()">🖨 <?= __('Print') ?></button>
  </div>
</div>

<!-- ═══════════ CONSISTENT PRODUCTION TABS ═══════════ -->
<nav class="tabs-bar no-print" aria-label="<?= e(__('Production tabs')) ?>">
  <a href="<?= e(url('production')) ?>">🏭 <?= __('Production') ?></a>
  <a class="on" href="<?= e(url('production/run')) ?>">🎯 <?= __('Daily Production Entry') ?></a>
  <a href="<?= e(url('production/report')) ?>">📊 <?= __('Production Report') ?></a>
  <a href="<?= e(url('production/orders')) ?>">📋 <?= __('Production Orders') ?></a>
  <a href="<?= e(url('production/boms')) ?>">🧾 <?= __('Bills of Materials') ?></a>
</nav>

<!-- ═══════════ DAILY PRODUCTION SUB-TABS ═══════════ -->
<nav class="prod-subtabs no-print" aria-label="<?= e(__('Production tabs')) ?>">
  <a class="on" href="#daily-production-entry">🎯 <?= __('Daily Production Entry') ?></a>
  <a href="#daily-production">📋 <?= __('Daily Production') ?></a>
  <a href="<?= e(url('production/report')) ?>">📊 <?= __('Production Report') ?></a>
</nav>

<!-- ═══════════ SUMMARY CHIPS ═══════════ -->
<div class="stat-strip no-print" style="margin:14px 0 0">
  <div class="stat-chip" style="border-color:#a5f3fc">
    <div class="sc-lbl">📅 <?= e($entryDate) ?> <?= __('total production') ?></div>
    <div class="sc-val" style="color:#0e7490"><?= number_format($dayPackets, 3) ?> <span class="muted" style="font-size:12px"><?= __('Packets') ?></span></div>
    <div class="sc-sub"><?= count($dayRuns) ?> <?= __('entries') ?></div>
  </div>
  <div class="stat-chip" style="border-color:#bbf7d0">
    <div class="sc-lbl">📆 <?= __('Month total') ?></div>
    <div class="sc-val" style="color:#166534"><?= number_format($monthPackets, 3) ?> <span class="muted" style="font-size:12px"><?= __('Packets') ?></span></div>
    <div class="sc-sub"><?= date('F Y') ?></div>
  </div>
  <div class="stat-chip" style="border-color:#fde68a">
    <div class="sc-lbl">📦 <?= __('Finished products') ?></div>
    <div class="sc-val" style="color:#92400e"><?= count($products) ?></div>
    <div class="sc-sub"><?= __('finished goods in catalog') ?></div>
  </div>
  <div class="stat-chip" style="border-color:#bae6fd">
    <div class="sc-lbl">🌾 <?= __('RM consumed') ?></div>
    <div class="sc-val" style="color:#0369a1"><?= number_format($dayRmKg, 3) ?> <span class="muted" style="font-size:12px">KG</span></div>
    <div class="sc-sub"><?= __('via BOM + manual') ?></div>
  </div>
</div>

<!-- ═══════════ DATE PICKER TOOLBAR ═══════════ -->
<form method="get" class="toolbar no-print" style="margin-top:12px">
  <input type="hidden" name="r" value="production/run">
  <label class="muted"><?= __('Date') ?></label>
  <input type="date" name="date" value="<?= e($entryDate) ?>" class="form-control" onchange="this.form.submit()">
  <button class="btn btn-primary" type="submit"><?= __('View') ?> →</button>
  <a class="btn btn-outline" href="<?= e(url('production/run')) ?>"><?= __('Today') ?></a>
</form>

<!-- ═══════════ MAIN GRID: ENTRY FORM + SELECTED-DATE ENTRIES ═══════════ -->
<div class="split-2" style="align-items:start;margin-top:4px">

  <!-- ───── ADD PRODUCTION ENTRY FORM ───── -->
  <section class="prod-entry-sticky" id="daily-production-entry">
  <div class="panel prod-entry-form prod-entry-card">
    <div class="prod-entry-head">
      <h2>➕ <?= __('Add Production Entry') ?></h2>
      <p><?= __('Add daily production run — finished stock is added and raw materials are deducted') ?></p>
    </div>
    <form method="post" action="<?= e(url('production/run')) ?>" id="runForm" class="prod-entry-body">
      <?= csrf_field() ?>
      <input type="hidden" name="idem_key" value="<?= e(bin2hex(random_bytes(12))) ?>">

      <div class="prod-sec-title">📅 <?= __('Production Date') ?> <span class="req">*</span></div>
      <div class="form-grid" style="align-items:start;grid-template-columns:1fr">
        <input class="f" type="date" name="date" value="<?= e($entryDate) ?>" required>
      </div>

      <div class="prod-sec-title">📝 <?= __('Notes (optional)') ?></div>
      <input class="f" name="notes" placeholder="<?= e(__('e.g. morning shift, machine 1, batch')) ?>">

      <!-- Section 1: Finished Goods to Produce -->
      <div class="prod-sec blue">
        <div class="prod-sec-head">
          <h3>📦 <span class="prod-num">1</span><?= __('Finished Goods to Produce') ?></h3>
          <small><?= __('Enter produced quantity in packets / cartons') ?></small>
        </div>
        <div class="table-wrap" style="margin:0">
          <table class="data-table" id="itemsTable" style="margin:0;background:#fff">
            <thead>
              <tr>
                <th style="width:36%"><?= __('Finished Product') ?> <span class="req">*</span></th>
                <th style="width:130px;text-align:right"><?= __('Quantity (Packets)') ?> <span class="req">*</span></th>
                <th style="width:140px"><?= __('Batch Number') ?></th>
                <th><?= __('Line Note') ?></th>
                <th style="width:50px"></th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        <div class="prod-total" style="justify-content:space-between;margin-top:12px">
          <button class="btn btn-primary" type="button" id="addRow">+ <?= __('Add Product Line') ?></button>
          <div>
            <?= __('Total produced:') ?> <strong id="runTotal">0</strong> <?= __('Packets') ?>
            <span id="runBundles" class="muted" style="font-weight:600">(0 <?= __('Bundles') ?>)</span>
          </div>
        </div>
      </div>

      <!-- Section 2: Raw Material Auto-Deduct via BOM -->
      <div class="prod-sec green">
        <div class="prod-sec-head">
          <div>
            <h3>⚡ <span class="prod-num">2</span><?= __('Raw Material Consumption / Auto-Deduct') ?></h3>
            <small><?= __('Stock of consumed raw materials will be deducted automatically') ?></small>
          </div>
          <label class="prod-chk">
            <input type="checkbox" name="auto_deduct_bom" id="autoDeductBom" value="1" checked onchange="toggleBomView()">
            <?= __('Auto-Deduct from stock via BOM') ?>
          </label>
        </div>

        <!-- Live BOM Calculation Preview -->
        <div class="prod-bom" id="bomPreviewWrap">
          <div class="prod-bom-title">📋 <?= __('Calculated Raw Material Requirement:') ?></div>
          <div id="bomLinesSummary" style="font-size:13px;color:#334155">
            <span class="muted"><?= __('Select product and quantity above to calculate raw material consumption.') ?></span>
          </div>
        </div>

        <!-- Optional: Manual extra RM lines -->
        <details id="manualRmDetails" class="prod-details">
          <summary>➕ <?= __('Click here to add extra or manual raw materials') ?></summary>
          <div class="table-wrap" style="margin-top:10px">
            <table class="data-table" id="rmTable" style="margin:0;background:#fff">
              <thead>
                <tr>
                  <th style="width:36%"><?= __('Raw Material') ?></th>
                  <th style="width:130px;text-align:right"><?= __('Quantity (KG)') ?></th>
                  <th><?= __('Warehouse') ?></th>
                  <th><?= __('Note') ?></th>
                  <th style="width:50px"></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <button class="btn btn-outline btn-sm mt" type="button" id="addRmRow" style="margin-top:8px">+ <?= __('Add Extra Raw Material') ?></button>
        </details>
      </div>

      <!-- Save Bar -->
      <div class="prod-savebar">
        <button class="btn btn-primary btn-xl" type="submit" style="font-size:14px;padding:11px 20px">
          💾 <?= __('Save Production & Deduct RM') ?>
        </button>
        <a class="btn btn-outline" href="<?= e(url('production/run')) ?>"><?= __('Cancel') ?></a>
      </div>
      <p class="prod-entry-foot"><?= __('Finished goods and raw material stock will be restored.') ?></p>
    </form>
  </div>
  </section>

  <!-- ───── SELECTED DATE PRODUCTION ENTRIES TABLE ───── -->
  <section id="daily-production">
  <div>
    <div class="panel" style="padding:0;overflow:hidden">
      <div style="padding:14px 16px;background:#f8fafc;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <h3 style="margin:0;font-size:15px;font-weight:700">
          📋 <?= sprintf(__('%s production entries'), '<strong>' . e($entryDate) . '</strong>') ?>
        </h3>
        <?php if ($dayRuns): ?>
        <span class="badge green"><?= number_format($dayPackets, 3) ?> <?= __('Packets') ?> <?= __('Total') ?></span>
        <?php endif; ?>
      </div>

      <?php if (!$dayRuns): ?>
      <div style="padding:36px;text-align:center;color:#94a3b8">
        <div style="font-size:36px;margin-bottom:8px">📭</div>
        <?= __('No entries for this date.') ?>
      </div>
      <?php else: ?>
      <div style="overflow-x:auto">
        <table class="data-table" style="margin:0">
          <thead>
            <tr>
              <th>#</th>
              <th><?= __('Run No') ?></th>
              <th><?= __('Finished Product') ?></th>
              <th style="text-align:right"><?= __('Packets') ?></th>
              <th style="text-align:right"><?= __('Raw Material (KG)') ?></th>
              <th><?= __('Batch Number') ?></th>
              <th><?= __('Recorded By') ?></th>
              <th><?= __('Status') ?></th>
              <th class="no-print"><?= __('Actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php $di = 0; foreach ($dayRuns as $dr): $di++; $dLines = $dayRunItems[(int)$dr['id']] ?? []; ?>
            <tr>
              <td style="color:#94a3b8"><?= (int)$dr['id'] ?></td>
              <td><code style="font-size:11px"><?= e($dr['run_no']) ?></code></td>
              <td>
                <?php if ($dLines): ?>
                  <?php foreach ($dLines as $dl): ?>
                  <div style="font-size:12px"><strong><?= e($dl['product_name']) ?></strong> <span class="muted">(<?= number_format((float)$dl['qty'], 3) ?>)</span></div>
                  <?php endforeach; ?>
                <?php else: ?><span class="muted">—</span><?php endif; ?>
              </td>
              <td style="text-align:right;font-weight:700;font-size:14px;color:#0369a1"><?= number_format((float)$dr['packets'], 3) ?></td>
              <td style="text-align:right;color:#166534;font-weight:600"><?= number_format((float)($dayRmTotals[(int)$dr['id']] ?? 0), 3) ?></td>
              <td style="font-size:12px"><?= e($dLines[0]['batch_no'] ?? '—') ?></td>
              <td style="font-size:12px"><?= e($dr['recorded_by'] ?? '—') ?></td>
              <td><span class="badge green">✓ <?= __('Posted') ?></span></td>
              <td class="no-print" style="white-space:nowrap">
                <?php if ($canEditRun): ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('production/runs/' . (int)$dr['id'] . '/edit')) ?>">✎ <?= __('Edit') ?></a>
                <button type="button" class="btn btn-danger btn-sm" onclick="document.getElementById('dayprdlg<?= $di ?>').showModal()">🗑 <?= __('Delete') ?></button>
                <dialog id="dayprdlg<?= $di ?>" style="border-radius:10px;border:1px solid #fca5a5;padding:20px;min-width:320px">
                  <form method="post" action="<?= e(url('production/runs/' . (int)$dr['id'] . '/reverse')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$dr['id'] ?>">
                    <p style="font-weight:700;margin:0 0 8px">⚠️ <?= __('Reverse this production entry?') ?></p>
                    <p style="font-size:13px;color:#64748b;margin:0 0 12px">
                      <code><?= e($dr['run_no']) ?></code> — <?= e($dr['date']) ?> — <?= number_format((float)$dr['packets'], 3) ?> <?= __('Packets') ?>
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
                <?php else: ?><span class="muted">—</span><?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr style="background:#f1f5f9;font-weight:700">
              <td colspan="3"><?= __('Total') ?></td>
              <td style="text-align:right;color:#0369a1"><?= number_format($dayPackets, 3) ?></td>
              <td style="text-align:right;color:#166534"><?= number_format($dayRmKg, 3) ?></td>
              <td colspan="4"></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
  </section>
</div><!-- /main grid -->

<!-- ═══════════ DAILY PRODUCTION REPORT ═══════════ -->
<div class="panel no-print" style="margin-top:20px;padding:0;overflow:hidden">
  <div style="padding:14px 16px;background:#f8fafc;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
    <h3 style="margin:0;font-size:15px;font-weight:700">📊 <?= __('Date-Range Report') ?></h3>
    <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="hidden" name="r" value="production/run">
      <input type="hidden" name="date" value="<?= e($entryDate) ?>">
      <label class="muted" style="font-size:12px"><?= __('From') ?></label>
      <input type="date" name="report_from" value="<?= e($reportFrom) ?>" class="form-control" style="width:145px">
      <label class="muted" style="font-size:12px"><?= __('To') ?></label>
      <input type="date" name="report_to" value="<?= e($reportTo) ?>" class="form-control" style="width:145px">
      <button type="submit" class="btn btn-primary btn-sm">📊 <?= __('Report') ?></button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('production/run', ['date' => $entryDate])) ?>"><?= __('Reset') ?></a>
    </form>
  </div>

  <div style="display:flex;gap:16px;padding:10px 16px;background:#fafafa;border-bottom:1px solid var(--line);flex-wrap:wrap">
    <div style="font-size:13px"><span class="muted"><?= __('Total Packets') ?>:</span> <strong style="color:#0369a1"><?= number_format($reportPackets, 3) ?></strong></div>
    <div style="font-size:13px"><span class="muted"><?= __('Total RM (KG)') ?>:</span> <strong style="color:#166534"><?= number_format($reportRm, 3) ?></strong></div>
    <div style="font-size:13px"><span class="muted"><?= __('Entries') ?>:</span> <strong><?= count($runs) ?></strong></div>
  </div>

  <?php if (!$runs): ?>
  <div style="padding:28px;text-align:center;color:#94a3b8"><?= __('No production entries in this range.') ?></div>
  <?php else: ?>
  <div style="overflow-x:auto">
    <table class="data-table" style="margin:0">
      <thead>
        <tr>
          <th><?= __('Date') ?></th>
          <th><?= __('Run No') ?></th>
          <th><?= __('Finished Product') ?></th>
          <th style="text-align:right"><?= __('Packets') ?></th>
          <th style="text-align:right"><?= __('Raw Material (KG)') ?></th>
          <th><?= __('Batch Number') ?></th>
          <th><?= __('Recorded By') ?></th>
          <th><?= __('Status') ?></th>
          <th class="no-print"><?= __('Actions') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php $ri = 0; foreach ($runs as $run): $ri++; $lines = $runItems[(int)$run['id']] ?? []; ?>
        <tr>
          <td>
            <a href="<?= e(url('production/run', ['date' => $run['date']])) ?>" style="font-weight:700;color:#0369a1"><?= e($run['date']) ?></a>
          </td>
          <td><code style="font-size:11px"><?= e($run['run_no']) ?></code></td>
          <td>
            <?php if ($lines): ?>
              <?php foreach ($lines as $line): ?>
              <div style="font-size:12px"><strong><?= e($line['product_name']) ?></strong> <span class="muted">(<?= number_format((float)$line['qty'], 3) ?>)</span></div>
              <?php endforeach; ?>
            <?php else: ?><span class="muted">—</span><?php endif; ?>
          </td>
          <td style="text-align:right;font-weight:700;color:#0369a1"><?= number_format((float)$run['packets'], 3) ?></td>
          <td style="text-align:right;color:#166534;font-weight:600"><?= number_format((float)($rmTotals[(int)$run['id']] ?? 0), 3) ?></td>
          <td style="font-size:12px"><?= e($lines[0]['batch_no'] ?? '—') ?></td>
          <td style="font-size:12px"><?= e($run['recorded_by'] ?? '—') ?></td>
          <td><span class="badge green">✓ <?= __('Posted') ?></span></td>
          <td class="no-print" style="white-space:nowrap">
            <?php if ($canEditRun): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('production/runs/' . (int)$run['id'] . '/edit')) ?>">✎ <?= __('Edit') ?></a>
            <button type="button" class="btn btn-danger btn-sm" onclick="document.getElementById('prdlg<?= $ri ?>').showModal()">🗑 <?= __('Delete') ?></button>
            <dialog id="prdlg<?= $ri ?>" style="border-radius:10px;border:1px solid #fca5a5;padding:20px;min-width:320px">
              <form method="post" action="<?= e(url('production/runs/' . (int)$run['id'] . '/reverse')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$run['id'] ?>">
                <p style="font-weight:700;margin:0 0 8px">⚠️ <?= __('Reverse this production entry?') ?></p>
                <p style="font-size:13px;color:#64748b;margin:0 0 12px">
                  <code><?= e($run['run_no']) ?></code> — <?= e($run['date']) ?> — <?= number_format((float)$run['packets'], 3) ?> <?= __('Packets') ?>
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
            <?php else: ?><span class="muted">—</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="background:#f1f5f9;font-weight:700">
          <td colspan="3"><?= __('Grand Total') ?></td>
          <td style="text-align:right;color:#0369a1"><?= number_format($reportPackets, 3) ?></td>
          <td style="text-align:right;color:#166534"><?= number_format($reportRm, 3) ?></td>
          <td colspan="4"></td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>

<script>
var products = <?= json_encode(array_map(fn($p) => ['id' => (int)$p['id'], 'label' => $p['sku'] . ' — ' . $p['name'], 'unit' => ($p['unit_short'] ?? ''), 'pack' => ($p['pack_size'] ?? '')], $products), JSON_UNESCAPED_SLASHES) ?>;
var rawMaterials = <?= json_encode(array_map(fn($m) => ['id' => (int)$m['id'], 'label' => $m['sku'] . ' — ' . $m['name']], $rawMaterials), JSON_UNESCAPED_SLASHES) ?>;
var warehouses = <?= json_encode(array_map(fn($w) => ['id' => (int)$w['id'], 'name' => $w['name']], $warehouses), JSON_UNESCAPED_SLASHES) ?>;
var defaultWh = <?= (int)$defaultWh ?>;
var boms = <?= json_encode($boms, JSON_UNESCAPED_SLASHES) ?>;
var perBundle = <?= (float)UnitConverter::packetsPerBundle() ?>;
var L = {
  selectProduct: <?= json_encode(__('— Select Product —')) ?>,
  selectRaw: <?= json_encode(__('— Select Raw Material —')) ?>,
  bundles: <?= json_encode(__('Bundles')) ?>,
  deducted: <?= json_encode(__('deducted')) ?>,
  selectForBom: <?= json_encode(__('Select product and quantity above to calculate raw material consumption.')) ?>,
  searchUrl: <?= json_encode(url('api/products/search')) ?>,
  noProductFound: <?= json_encode(__('No matching finished product found.')) ?>
};

function addRow() {
  var tr = document.createElement('tr');
  var opts = products.map(function (p) { return '<option value="' + p.id + '" data-pack="' + (p.pack || '') + '">' + p.label + '</option>'; }).join('');
  tr.innerHTML = '<td><select class="f prod-select" name="items[product_id][]" required data-fg-autocomplete="1" data-search-url="' + L.searchUrl + '" data-placeholder="' + L.selectProduct + '" data-empty-text="' + L.noProductFound + '"><option value="">' + L.selectProduct + '</option>' + opts + '</select></td>'
    + '<td><input class="f qty-in" style="text-align:right;font-weight:800" type="number" step="0.001" min="0.001" name="items[qty][]" required value="0"><div class="muted row-bundle" style="font-size:11px;margin-top:2px;text-align:right">= 0 ' + L.bundles + '</div></td>'
    + '<td><input class="f" name="items[batch_no][]" placeholder="<?= e(__('e.g. B-' . date('Ymd'))) ?>"></td>'
    + '<td><input class="f" name="items[line_notes][]" placeholder="<?= e(__('optional note')) ?>"></td>'
    + '<td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest(\'tr\').remove();recalc()">✕</button></td>';
  document.querySelector('#itemsTable tbody').appendChild(tr);
  if (window.initFgProductAutocomplete) {
    window.initFgProductAutocomplete(tr.querySelector('.prod-select'));
  }
  recalc();
}

function addRmRow() {
  var tr = document.createElement('tr');
  var opts = rawMaterials.map(function (m) { return '<option value="' + m.id + '">' + m.label + '</option>'; }).join('');
  var whOpts = warehouses.map(function (w) { return '<option value="' + w.id + '"' + (w.id === defaultWh ? ' selected' : '') + '>' + w.name + '</option>'; }).join('');
  tr.innerHTML = '<td><select class="f" name="rm_items[product_id][]" required><option value="">' + L.selectRaw + '</option>' + opts + '</select></td>'
    + '<td><input class="f" style="text-align:right;font-weight:700" type="number" step="0.001" min="0.001" name="rm_items[qty_kg][]" required placeholder="0.000"></td>'
    + '<td><select class="f" name="rm_items[warehouse_id][]">' + whOpts + '</select></td>'
    + '<td><input class="f" name="rm_items[note][]" placeholder="<?= e(__('Note')) ?>"></td>'
    + '<td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest(\'tr\').remove()">✕</button></td>';
  document.querySelector('#rmTable tbody').appendChild(tr);
}

function recalc() {
  var total = 0;
  var rmSummary = {};

  document.querySelectorAll('#itemsTable tbody tr').forEach(function (tr) {
    var sel = tr.querySelector('.prod-select');
    var el = tr.querySelector('.qty-in');
    if (!el || !sel) return;
    var q = parseFloat(el.value || '0') || 0;
    var pid = parseInt(sel.value || '0') || 0;
    total += q;
    var hint = tr.querySelector('.row-bundle');
    if (hint) hint.textContent = '= ' + (perBundle > 0 ? (q / perBundle).toFixed(2) : '0') + ' ' + L.bundles;

    // Calculate BOM requirement
    if (pid > 0 && q > 0) {
      boms.forEach(function (b) {
        if (parseInt(b.product_id) === pid) {
          var outQ = parseFloat(b.output_qty) || 1;
          var ratio = q / outQ;
          var matId = b.material_id;
          var need = (parseFloat(b.line_qty) || 0) * ratio;
          if (!rmSummary[matId]) {
            rmSummary[matId] = { name: b.material_name, sku: b.material_sku, qty: 0 };
          }
          rmSummary[matId].qty += need;
        }
      });
    }
  });

  document.getElementById('runTotal').textContent = total.toLocaleString(undefined, {maximumFractionDigits: 3});
  document.getElementById('runBundles').textContent = '(' + (perBundle > 0 ? (total / perBundle).toFixed(2) : '0') + ' ' + L.bundles + ')';

  // Render BOM preview
  var wrap = document.getElementById('bomLinesSummary');
  var keys = Object.keys(rmSummary);
  if (keys.length === 0) {
    wrap.innerHTML = '<span class="muted">' + L.selectForBom + '</span>';
  } else {
    var html = '<ul style="margin:4px 0 0;padding-left:18px;line-height:1.8">';
    keys.forEach(function (k) {
      var item = rmSummary[k];
      html += '<li><strong>' + item.name + '</strong> (' + item.sku + '): <span style="color:#166534;font-weight:800;font-size:14px">' + item.qty.toFixed(3) + ' KG</span> ' + L.deducted + '</li>';
    });
    html += '</ul>';
    wrap.innerHTML = html;
  }
}

function toggleBomView() {
  var chk = document.getElementById('autoDeductBom');
  var box = document.getElementById('bomPreviewWrap');
  if (box) box.style.display = chk.checked ? 'block' : 'none';
}

document.getElementById('addRow').addEventListener('click', addRow);
document.getElementById('addRmRow').addEventListener('click', addRmRow);
document.querySelector('#itemsTable tbody').addEventListener('input', recalc);
document.querySelector('#itemsTable tbody').addEventListener('change', recalc);
addRow();
</script>
