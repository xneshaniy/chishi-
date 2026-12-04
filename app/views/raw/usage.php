<?php
$title = __('Daily RM Usage');

// totals for today
$todayKg    = 0.0;
$todayCount = 0;
foreach ($entries as $e) {
    if ($e['status'] === 'posted') { $todayKg += (float)$e['qty_kg']; }
    $todayCount++;
}

// current-month total (from DB via controller — fallback if not passed)
$monthKg = 0.0;
if (function_exists('db_val')) {
    $monthKg = (float)db_val("SELECT COALESCE(SUM(qty_kg),0) FROM rm_daily_usage WHERE status='posted' AND usage_date >= ? AND usage_date <= ?", [date('Y-m-01'), date('Y-m-t')]);
}

// monthly date-range summary (last 30 days)
$summaryFrom = date('Y-m-01');
$summaryTo   = today();
$usageMat    = intv(inp('usage_mat'));
$preProduct  = intv(inp('product_id')); // preselect when opened from a report row's Edit action
$canCancel   = is_owner_or_admin();
$summaryFrom = inp('summary_from', $summaryFrom);
$summaryTo   = inp('summary_to',   $summaryTo);

$rptWhere  = ["rdu.usage_date BETWEEN ? AND ?", "rdu.status = 'posted'"]; $rptParams = [$summaryFrom, $summaryTo];
if ($usageMat > 0) { $rptWhere[] = "rdu.product_id = ?"; $rptParams[] = $usageMat; }
$summary = db_all("SELECT rdu.usage_date, rdu.product_id, p.name AS product_name, p.sku,
                           COALESCE(SUM(rdu.qty_kg),0) AS total_kg,
                           COUNT(*) AS entries
                    FROM rm_daily_usage rdu
                    JOIN products p ON p.id = rdu.product_id
                    WHERE " . implode(' AND ', $rptWhere) . "
                    GROUP BY rdu.usage_date, rdu.product_id
                    ORDER BY rdu.usage_date DESC, total_kg DESC", $rptParams);
$rptTotalKg = array_sum(array_column($summary, 'total_kg'));
?>

<!-- ═══════════ PAGE HERO ═══════════ -->
<div class="simple-hero no-print" style="padding:14px 20px 0;margin-bottom:0">
  <div class="greet">
    <span style="font-size:22px;font-weight:800">📋 <?= __('Daily RM Usage') ?></span><br>
    <small><?= __('Add daily raw material usage — stock is deducted automatically') ?></small>
  </div>
  <div class="no-print" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <a class="btn btn-outline" href="<?= e(url('inventory/raw-usage/report', ['from'=>date('Y-m-01'), 'to'=>today()])) ?>">📊 <?= __('Full Report') ?></a>
    <a class="btn btn-outline" href="<?= e(url('purchase/raw', ['tab'=>'purchases'])) ?>">📦 <?= __('Purchases') ?></a>
    <button class="btn btn-outline no-print" onclick="window.print()">🖨 <?= __('Print') ?></button>
  </div>
</div>

<!-- ═══════════ CONSISTENT RAW-MATERIAL TABS ═══════════ -->
<nav class="tabs-bar no-print" aria-label="<?= e(__('Raw Material tabs')) ?>">
  <a href="<?= e(url('purchase/raw', ['tab'=>'purchases'])) ?>">📦 <?= __('Purchases') ?></a>
  <a href="<?= e(url('purchase/raw-suppliers')) ?>">👥 <?= __('Suppliers & Products') ?></a>
  <a class="on" href="<?= e(url('inventory/raw-usage')) ?>">📋 <?= __('Daily RM Usage') ?></a>
  <a href="<?= e(url('warehouse')) ?>">🏬 <?= __('Warehouse') ?> →</a>
</nav>

<!-- ═══════════ SUMMARY CHIPS ═══════════ -->
<div class="stat-strip no-print" style="margin:14px 0 0">
  <div class="stat-chip" style="border-color:#a5f3fc">
    <div class="sc-lbl">📅 <?= e($date) ?> <?= __('total usage') ?></div>
    <div class="sc-val" style="color:#0e7490"><?= number_format($todayKg, 2) ?> <span class="muted" style="font-size:12px">KG</span></div>
    <div class="sc-sub"><?= $todayCount ?> <?= __('entries') ?></div>
  </div>
  <div class="stat-chip" style="border-color:#bbf7d0">
    <div class="sc-lbl">📆 <?= __('Month total') ?></div>
    <div class="sc-val" style="color:#166534"><?= number_format($monthKg, 2) ?> <span class="muted" style="font-size:12px">KG</span></div>
    <div class="sc-sub"><?= date('F Y') ?></div>
  </div>
  <div class="stat-chip" style="border-color:#fde68a">
    <div class="sc-lbl">🏭 <?= __('Total materials') ?></div>
    <div class="sc-val" style="color:#92400e"><?= count($products) ?></div>
    <div class="sc-sub"><?= __('Raw / Packaging') ?></div>
  </div>
</div>

<!-- ═══════════ DATE PICKER TOOLBAR ═══════════ -->
<form method="get" class="toolbar no-print" style="margin-top:12px">
  <input type="hidden" name="r" value="inventory/raw-usage">
  <label class="muted"><?= __('Date') ?></label>
  <input type="date" name="date" value="<?= e($date) ?>" class="f" onchange="this.form.submit()">
  <button class="btn btn-primary" type="submit"><?= __('View') ?> →</button>
  <a class="btn btn-outline" href="<?= e(url('inventory/raw-usage')) ?>"><?= __('Today') ?></a>
</form>

<!-- ═══════════ MAIN GRID: FORM + ENTRIES ═══════════ -->
<div class="split-2" style="align-items:start;margin-top:4px">

  <!-- ───── ADD ENTRY FORM ───── -->
  <?php if (Auth::can('rm.usage')): ?>
  <style>
  /* Scoped styles for the Add Usage Entry card */
  .usage-entry-card{position:sticky;top:70px;padding:0;overflow:hidden;border-color:#bae6fd}
  .usage-entry-head{padding:14px 18px;background:linear-gradient(135deg,var(--brand-dark),var(--brand-light));color:#fff}
  .usage-entry-head h2{margin:0;border:0;padding:0;font-size:15px;color:#fff}
  .usage-entry-head p{margin:4px 0 0;font-size:11.5px;color:#cfe6d4}
  .usage-entry-body{padding:16px 18px}
  .usage-sec-title{font-size:10.5px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:var(--muted);margin:14px 0 8px;display:flex;align-items:center;gap:6px}
  .usage-sec-title:first-child{margin-top:0}
  .qty-convert{display:grid;grid-template-columns:1fr 26px 1fr;gap:8px;align-items:end}
  .qty-convert .eq{display:flex;align-items:center;justify-content:center;height:38px;font-weight:800;color:var(--brand);font-size:15px}
  .qty-hint{font-size:10.5px;color:var(--muted);margin-top:6px}
  .balance-preview{margin-top:16px;background:linear-gradient(135deg,#fffbeb,#fff7ed);border:1px solid #fcd9a4;border-radius:10px;padding:11px 14px;display:none}
  .balance-preview .bp-label{font-size:10.5px;font-weight:800;color:#92400e;letter-spacing:.04em;text-transform:uppercase}
  .balance-preview .bp-row{display:flex;align-items:center;gap:10px;margin-top:6px;flex-wrap:wrap}
  .balance-preview .bp-cur{font-size:13px;color:var(--muted);font-variant-numeric:tabular-nums}
  .balance-preview .bp-arrow{font-size:16px;color:#d3a03c;font-weight:800}
  .balance-preview .bp-after{font-size:19px;font-weight:800;color:#0e7490;font-variant-numeric:tabular-nums}
  .balance-preview.over .bp-after{color:var(--red)}
  .balance-preview.over{border-color:#fca5a5;background:linear-gradient(135deg,#fef2f2,#fff1f2)}
  .usage-save{margin-top:16px;font-size:14px;padding:11px}
  .usage-foot{font-size:10.5px;color:var(--muted);margin:9px 0 0;text-align:center}
  @media (max-width:900px){.usage-entry-card{position:static}}
  </style>
  <div class="panel usage-entry-card">
    <div class="usage-entry-head">
      <h2>➕ <?= __('Add Usage Entry') ?></h2>
      <p><?= __('Add daily raw material usage — stock is deducted automatically') ?></p>
    </div>
    <form method="post" action="<?= e(url('inventory/raw-usage')) ?>" id="usageForm" class="usage-entry-body">
      <?= csrf_field() ?>
      <input type="hidden" name="date" value="<?= e($date) ?>">

      <div class="usage-sec-title">🏭 <?= __('Raw Material') ?></div>
      <select name="product_id" id="productId" class="f" required>
        <option value="">— <?= __('Select') ?> —</option>
        <?php foreach ($products as $prd): ?>
        <option value="<?= (int)$prd['id'] ?>" <?= (int)$prd['id'] === $preProduct ? 'selected' : '' ?>><?= e($prd['name']) ?> (<?= e($prd['sku']) ?>)</option>
        <?php endforeach; ?>
      </select>

      <div class="usage-sec-title">⚖️ <?= __('Quantity (KG)') ?></div>
      <div class="qty-convert">
        <div>
          <label class="f"><?= __('Bags (1 Bag = 60 KG)') ?></label>
          <input type="number" id="qtyBags" min="0" step="0.001" placeholder="0.000" class="f" autocomplete="off">
        </div>
        <div class="eq">=</div>
        <div>
          <label class="f"><?= __('Quantity (KG)') ?> <span class="req">*</span></label>
          <input type="number" name="qty_kg" id="qtyKg" min="0.001" step="0.001"
                 placeholder="<?= e(__('e.g. 250.000')) ?>" class="f" required autocomplete="off">
        </div>
      </div>
      <div class="qty-hint">1 Bag = 60 KG · <?= __('Bags and KG fields stay in sync') ?></div>

      <div class="usage-sec-title">🏬 <?= __('Warehouse') ?></div>
      <select name="warehouse_id" id="warehouseId" class="f" required>
        <option value="">— <?= __('Select') ?> —</option>
        <?php foreach ($warehouses as $wh): ?>
        <option value="<?= (int)$wh['id'] ?>"
                data-bal="<?= number_format((float)($wh['balance'] ?? 0), 3) ?>"
                <?= (int)$wh['id'] === (int)$defaultWh ? 'selected' : '' ?>>
          <?= e($wh['name']) ?>
          <?php if ($wh['balance'] !== null): ?>
            — <?= number_format((float)$wh['balance'], 3) ?> KG
          <?php endif; ?>
        </option>
        <?php endforeach; ?>
      </select>

      <div class="usage-sec-title">📝 <?= __('Note') ?></div>
      <input type="text" name="note" class="f" placeholder="<?= e(__('Production note… (optional)')) ?>">

      <!-- Live balance preview -->
      <div id="balanceChip" class="balance-preview">
        <div class="bp-label">📦 <?= __('Stock → after this entry') ?></div>
        <div class="bp-row">
          <span class="bp-cur" id="balanceBefore">—</span>
          <span class="bp-arrow">→</span>
          <span class="bp-after" id="balancePreview">—</span>
        </div>
      </div>

      <button class="btn btn-primary usage-save" type="submit" style="width:100%">
        💾 <?= __('Save (stock will be deducted)') ?>
      </button>
      <p class="usage-foot">
        <?= __('Adding the same material again on the same day will update the entry') ?>
      </p>
    </form>
  </div>
  <?php endif; ?>

  <!-- ───── TODAY'S ENTRIES TABLE ───── -->
  <div>
    <div class="panel" style="padding:0;overflow:hidden">
      <div style="padding:14px 16px;background:#f8fafc;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <h3 style="margin:0;font-size:15px;font-weight:700">
          📋 <?= sprintf(__('%s usage entries'), '<strong>' . e($date) . '</strong>') ?>
        </h3>
        <?php if ($todayCount > 0): ?>
        <span class="badge green"><?= number_format($todayKg, 2) ?> KG <?= __('Total') ?></span>
        <?php endif; ?>
      </div>

      <?php if (empty($entries)): ?>
      <div style="padding:36px;text-align:center;color:#94a3b8">
        <div style="font-size:36px;margin-bottom:8px">📭</div>
        <?= __('No entries for this date.') ?>
      </div>
      <?php else: ?>
      <div style="overflow-x:auto">
        <table class="tbl" style="margin:0">
          <thead>
            <tr>
              <th>#</th>
              <th><?= __('Raw Material') ?></th>
              <th style="text-align:right"><?= __('KG') ?></th>
              <th><?= __('Warehouse') ?></th>
              <th><?= __('Note') ?></th>
              <th><?= __('Recorded By') ?></th>
              <th><?= __('Status') ?></th>
              <?php if (is_owner_or_admin()): ?><th class="no-print"><?= __('Cancel') ?></th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($entries as $ent): ?>
            <?php $cancelled = $ent['status'] !== 'posted'; ?>
            <tr style="<?= $cancelled ? 'opacity:.55;' : '' ?>">
              <td style="color:#94a3b8"><?= (int)$ent['id'] ?></td>
              <td>
                <strong><?= e($ent['product_name']) ?></strong>
                <div style="font-size:11px;color:#94a3b8"><?= e($ent['sku']) ?></div>
              </td>
              <td style="text-align:right;font-weight:700;font-size:15px;color:<?= $cancelled ? '#94a3b8' : '#0e7490' ?>">
                <?php if ($cancelled): ?>
                  <s><?= number_format((float)$ent['qty_kg'], 3) ?></s>
                <?php else: ?>
                  <?= number_format((float)$ent['qty_kg'], 3) ?>
                <?php endif; ?>
              </td>
              <td style="font-size:12px;color:#64748b"><?= e($ent['warehouse_name'] ?? '—') ?></td>
              <td style="color:#64748b;font-size:13px"><?= e($ent['note'] ?? '—') ?></td>
              <td style="font-size:12px"><?= e($ent['recorded_by_username'] ?? '—') ?></td>
              <td>
                <?php if ($cancelled): ?>
                  <span class="badge red">✕ <?= __('Cancelled') ?></span>
                  <?php if (!empty($ent['cancel_reason'])): ?>
                  <div style="font-size:10px;color:#94a3b8"><?= e($ent['cancel_reason']) ?></div>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge green">✓ <?= __('Posted') ?></span>
                <?php endif; ?>
              </td>
              <?php if (is_owner_or_admin()): ?>
              <td class="no-print">
                <?php if (!$cancelled): ?>
                <button type="button" class="btn btn-danger btn-sm"
                  onclick="document.getElementById('cdlg<?= (int)$ent['id'] ?>').showModal()">🗑</button>
                <dialog id="cdlg<?= (int)$ent['id'] ?>" style="border-radius:10px;border:1px solid #fca5a5;padding:20px;min-width:310px">
                  <form method="post" action="<?= e(url('inventory/raw-usage/cancel')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$ent['id'] ?>">
                    <p style="font-weight:700;margin:0 0 8px">⚠️ <?= __('Cancel this entry?') ?></p>
                    <p style="font-size:13px;color:#64748b;margin:0 0 10px">
                      <strong><?= e($ent['product_name']) ?></strong> — <?= number_format((float)$ent['qty_kg'],3) ?> KG
                    </p>
                    <label class="f"><?= __('Reason (required)') ?></label>
                    <input type="text" name="reason" class="f" required placeholder="<?= e(__('Enter reason…')) ?>">
                    <div style="display:flex;gap:8px;justify-content:flex-end">
                      <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()"><?= __('Back') ?></button>
                      <button type="submit" class="btn btn-danger">🗑 <?= __('Cancel Entry') ?></button>
                    </div>
                  </form>
                </dialog>
                <?php else: ?>—<?php endif; ?>
              </td>
              <?php endif; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr style="background:#f1f5f9;font-weight:700">
              <td colspan="2"><?= __('Total') ?></td>
              <td style="text-align:right;color:#0e7490"><?= number_format($todayKg, 3) ?> KG</td>
              <td colspan="<?= is_owner_or_admin() ? 5 : 4 ?>"></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

</div><!-- /main grid -->

<!-- ═══════════ DATE-RANGE SUMMARY REPORT ═══════════ -->
<div class="panel no-print" style="margin-top:20px;padding:0;overflow:hidden">
  <div style="padding:14px 16px;background:#f8fafc;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
    <h3 style="margin:0;font-size:15px;font-weight:700">📊 <?= __('Date-Range Report') ?></h3>
    <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="hidden" name="r" value="inventory/raw-usage">
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <label class="muted" style="font-size:12px"><?= __('From') ?></label>
      <input type="date" name="summary_from" value="<?= e($summaryFrom) ?>" class="f" style="width:145px">
      <label class="muted" style="font-size:12px"><?= __('To') ?></label>
      <input type="date" name="summary_to"   value="<?= e($summaryTo) ?>"   class="f" style="width:145px">
      <select name="usage_mat" class="f" style="width:175px">
        <option value="">— <?= __('All materials') ?> —</option>
        <?php foreach ($products as $prd): ?>
        <option value="<?= (int)$prd['id'] ?>" <?= (int)$usageMat===(int)$prd['id'] ? 'selected' : '' ?>><?= e($prd['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-primary btn-sm">📊 <?= __('Report') ?></button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('inventory/raw-usage', ['date'=>$date])) ?>"><?= __('Reset') ?></a>
    </form>
  </div>

  <?php if (!empty($summary)): ?>
  <!-- summary totals row -->
  <div style="display:flex;gap:12px;padding:10px 16px;background:#fafafa;border-bottom:1px solid var(--line);flex-wrap:wrap">
    <div style="font-size:13px"><span class="muted"><?= __('Total KG:') ?></span> <strong style="color:#0e7490"><?= number_format($rptTotalKg,2) ?> KG</strong></div>
    <div style="font-size:13px"><span class="muted"><?= __('Materials:') ?></span> <strong><?= count(array_unique(array_column($summary,'sku'))) ?></strong></div>
    <div style="font-size:13px"><span class="muted"><?= __('Days:') ?></span> <strong><?= count(array_unique(array_column($summary,'usage_date'))) ?></strong></div>
  </div>
  <div style="overflow-x:auto">
    <table class="tbl" style="margin:0">
      <thead>
        <tr>
          <th><?= __('Date') ?></th>
          <th><?= __('Raw Material') ?></th>
          <th><?= __('SKU') ?></th>
          <th style="text-align:right"><?= __('Total KG') ?></th>
          <th style="text-align:right"><?= __('entries') ?></th>
          <th class="no-print"><?= __('Actions') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php $prevDt=''; $ri = 0; foreach ($summary as $sr): $ri++; ?>
        <tr>
          <td>
            <?php if ($sr['usage_date'] !== $prevDt): ?>
              <a href="<?= e(url('inventory/raw-usage', ['date'=>$sr['usage_date']])) ?>" style="font-weight:700;color:#0e7490"><?= e($sr['usage_date']) ?></a>
              <?php $prevDt = $sr['usage_date']; ?>
            <?php else: ?><span style="color:transparent">—</span><?php endif; ?>
          </td>
          <td><?= e($sr['product_name']) ?></td>
          <td><code style="font-size:11px"><?= e($sr['sku']) ?></code></td>
          <td style="text-align:right;font-weight:700;color:#0e7490"><?= number_format((float)$sr['total_kg'],3) ?></td>
          <td style="text-align:right;color:#64748b"><?= (int)$sr['entries'] ?></td>
          <td class="no-print" style="white-space:nowrap">
            <a class="btn btn-outline btn-sm" href="<?= e(url('inventory/raw-usage', ['date'=>$sr['usage_date'], 'product_id'=>(int)$sr['product_id']])) ?>">✎ <?= __('Edit') ?></a>
            <?php if ($canCancel): ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="document.getElementById('rgdlg<?= $ri ?>').showModal()">🗑 <?= __('Delete') ?></button>
            <dialog id="rgdlg<?= $ri ?>" style="border-radius:10px;border:1px solid #fca5a5;padding:20px;min-width:320px">
              <form method="post" action="<?= e(url('inventory/raw-usage/cancel-group')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="date" value="<?= e($sr['usage_date']) ?>">
                <input type="hidden" name="product_id" value="<?= (int)$sr['product_id'] ?>">
                <p style="font-weight:700;margin:0 0 8px">⚠️ <?= __('Delete this report row?') ?></p>
                <p style="font-size:13px;color:#64748b;margin:0 0 12px">
                  <strong><?= e($sr['product_name']) ?></strong> — <?= e($sr['usage_date']) ?> —
                  <?= number_format((float)$sr['total_kg'],3) ?> KG (<?= (int)$sr['entries'] ?> <?= __('entries') ?>)
                </p>
                <label class="f"><?= __('Reason (required)') ?></label>
                <input class="f" name="reason" required placeholder="<?= e(__('Enter reason…')) ?>" style="margin-bottom:14px">
                <div style="display:flex;gap:8px;justify-content:flex-end">
                  <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()"><?= __('Back') ?></button>
                  <button type="submit" class="btn btn-danger">🗑 <?= __('Delete') ?></button>
                </div>
              </form>
            </dialog>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="background:#f1f5f9;font-weight:700">
          <td colspan="3"><?= __('Grand Total') ?></td>
          <td style="text-align:right;color:#0e7490"><?= number_format($rptTotalKg,3) ?></td>
          <td style="text-align:right"><?= array_sum(array_column($summary,'entries')) ?></td>
          <td class="no-print"></td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php else: ?>
  <div style="padding:28px;text-align:center;color:#94a3b8"><?= __('No data in this range.') ?></div>
  <?php endif; ?>
</div>

<!-- ═══════════ JS: bags ↔ KG sync + live balance preview ═══════════ -->
<script>
(function () {
  /* Bags (60 KG each) <-> KG two-way sync */
  var bags = document.getElementById('qtyBags');
  var kg = document.getElementById('qtyKg');
  if (bags && kg) {
    bags.addEventListener('input', function () {
      var v = parseFloat(this.value) || 0;
      kg.value = v > 0 ? (v * 60).toFixed(3) : '';
      kg.dispatchEvent(new Event('input', { bubbles: true }));
    });
    kg.addEventListener('input', function (e) {
      if (e.isTrusted) {
        var v = parseFloat(this.value) || 0;
        bags.value = v > 0 ? (v / 60).toFixed(3) : '';
      }
    });
  }

  var balances = {};
  document.querySelectorAll('#warehouseId option[data-bal]').forEach(function(o){
    balances[o.value] = parseFloat(o.getAttribute('data-bal')) || 0;
  });
  var wh = document.getElementById('warehouseId');
  var qty = document.getElementById('qtyKg');
  var chip = document.getElementById('balanceChip');
  var before = document.getElementById('balanceBefore');
  var preview = document.getElementById('balancePreview');
  if (!wh || !qty || !chip) return;
  function refresh() {
    var bal = balances[wh.value];
    var used = parseFloat(qty.value) || 0;
    if (isNaN(bal) || wh.value === '') { chip.style.display='none'; return; }
    chip.style.display='block';
    var remaining = bal - used;
    before.textContent = bal.toFixed(3) + ' KG';
    preview.textContent = remaining.toFixed(3) + ' KG';
    chip.classList.toggle('over', remaining < 0);
  }
  wh.addEventListener('change', refresh);
  qty.addEventListener('input', refresh);
  refresh();
})();
</script>
