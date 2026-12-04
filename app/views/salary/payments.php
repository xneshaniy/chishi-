<?php
/**
 * Salary Payment Record — view, filter, and pay employee salaries.
 * Reuses existing payroll / payroll_payments / employee_advances tables and Owner Approval flow.
 * No new database tables; no duplicate salary module.
 */
$title = __('Salary Payment Record');
$imgPhoto = fn($path) => !empty($path) ? photo_data_uri($path) : null;

// Status label mapping
$statusLabel = [
    'paid'     => [__('Paid'), 'green'],
    'partial'  => [__('Partial'), 'amber'],
    'unpaid'   => [__('Unpaid'), 'red'],
    'reversed' => [__('Reversed'), 'red'],
];

?>
<div class="simple-hero no-print" style="padding:14px 18px">
  <div class="greet" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <div>
      <span style="font-size:22px;font-weight:800"><?= e($title) ?></span><br>
      <small><?= __('Period: ') ?><strong><?= e($periodLabel) ?></strong> · <?= __('Employees: ') ?><strong><?= (int)$employeeCount ?></strong></small>
    </div>
    <a class="btn btn-dark btn-sm" href="<?= e(url('salary-payments')) ?>"><?= __('Reset Filters') ?></a>
  </div>
</div>

<!-- ============ Dashboard Summary ============ -->
<div class="stat-strip" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:14px">
  <div class="stat-chip"><div class="sc-lbl"><?= __('Total Salary Generated') ?></div><div class="sc-val"><?= money($totalGenerated) ?></div><div class="sc-sub"><?= __('for selected period') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Total Paid') ?></div><div class="sc-val" style="color:#1d6530"><?= money($totalPaid) ?></div><div class="sc-sub"><?= __('approved payments') ?></div></div>
  <div class="stat-chip" style="border-color:#f2b8b5"><div class="sc-lbl"><?= __('Total Unpaid') ?></div><div class="sc-val" style="color:#8f1d13"><?= money($totalUnpaid) ?></div><div class="sc-sub"><?= __('no payment yet') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Total Partial') ?></div><div class="sc-val" style="color:#b36a00"><?= money($totalPartial) ?></div><div class="sc-sub"><?= __('partially paid') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Advance Outstanding') ?></div><div class="sc-val" style="color:#8a4b05"><?= money($totalAdvanceOutstanding) ?></div><div class="sc-sub"><?= __('carried forward') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Employees Paid') ?></div><div class="sc-val"><?= $paidCount ?></div><div class="sc-sub"><?= __('fully settled') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Employees Unpaid') ?></div><div class="sc-val" style="color:#8f1d13"><?= $unpaidCount ?></div><div class="sc-sub"><?= __('no payment yet') ?></div></div>
</div>

<!-- ============ Filter Toolbar ============ -->
<form method="get" class="toolbar" style="margin-bottom:12px;gap:8px;flex-wrap:wrap">
  <input type="hidden" name="r" value="salary-payments">

  <div style="display:flex;align-items:flex-end;gap:6px">
    <label class="muted"><?= __('Month') ?></label>
    <input type="month" class="f" name="month" value="<?= e($month ?? '') ?>" style="width:140px">
  </div>

  <div style="display:flex;align-items:flex-end;gap:6px">
    <label class="muted"><?= __('Year') ?></label>
    <input type="number" class="f" name="year" min="2000" max="2100" value="<?= e($year ?? '') ?>" style="width:100px">
  </div>

  <div style="display:flex;align-items:flex-end;gap:6px">
    <label class="muted"><?= __('Week From') ?></label>
    <input type="date" class="f" name="week_start" value="<?= e($weekStart ?? '') ?>" style="width:130px">
    <label class="muted" style="margin-left:2px"><?= __('to') ?></label>
    <input type="date" class="f" name="week_end" value="<?= e($weekEnd ?? '') ?>" style="width:130px">
  </div>

  <div style="display:flex;align-items:flex-end;gap:6px">
    <label class="muted"><?= __('Search Employee') ?></label>
    <input type="text" class="f" name="q" placeholder="<?= e(__('Name / ID…')) ?>" value="<?= e($search) ?>" style="min-width:170px">
  </div>

  <div style="display:flex;align-items:flex-end;gap:6px">
    <label class="muted"><?= __('Payment Status') ?></label>
    <select class="f" name="status" style="width:150px">
      <option value="all" <?= $status === 'all' ? 'selected' : '' ?>><?= __('All') ?></option>
      <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>><?= __('Paid') ?></option>
      <option value="unpaid" <?= $status === 'unpaid' ? 'selected' : '' ?>><?= __('Unpaid') ?></option>
      <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>><?= __('Partial') ?></option>
    </select>
  </div>

  <button class="btn btn-primary" type="submit"><?= __('Apply Filter') ?></button>
  <a class="btn btn-outline" href="<?= e(url('salary-payments')) ?>"><?= __('Reset') ?></a>
</form>

<!-- ============ Salary Records Table ============ -->
<div class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
    <h2 style="margin:0"><?= __('Salary Records') ?></h2>
    <span class="badge gray"><?= count($rows) ?> <?= __('record(s)') ?></span>
  </div>

  <?php if (empty($rows)): ?>
    <div class="table-wrap" style="margin-top:10px"><p class="muted"><?= __('No salary records found for the selected period and filters.') ?></p></div>
  <?php else: ?>
  <div class="table-wrap" style="margin-top:10px">
  <table class="tbl">
  <thead>
  <tr>
    <th style="width:44px"><?= __('Photo') ?></th>
    <th><?= __('Employee Name') ?></th>
    <th style="width:100px"><?= __('Employee ID') ?></th>
    <th style="width:150px"><?= __('Salary Period') ?></th>
    <th style="width:90px"><?= __('Type') ?></th>
    <th class="num" style="width:100px"><?= __('Gross Salary') ?></th>
    <th class="num" style="width:110px"><?= __('Prev. Advance') ?></th>
    <th class="num" style="width:110px"><?= __('Adv. Deducted') ?></th>
    <th class="num" style="width:110px"><?= __('Other Ded.') ?></th>
    <th class="num" style="width:100px"><?= __('Net Payable') ?></th>
    <th class="num" style="width:100px"><?= __('Paid') ?></th>
    <th class="num" style="width:100px"><?= __('Remaining') ?></th>
    <th class="num" style="width:110px"><?= __('Adv. Balance') ?></th>
    <th style="width:100px"><?= __('Payment Status') ?></th>
    <th style="width:130px"><?= __('Payment Action') ?></th>
  </tr>
  </thead>
  <tbody>
  <?php foreach ($rows as $r):
    $empId   = (int)$r['employee_id'];
    $net     = (float)$r['net_pay'];
    $paid    = (float)$r['amount_paid'];
    $rem     = round(max(0, $net - $paid), 2);
    $gross   = round((float)$r['basic'] + (float)$r['allowances'] + (float)$r['overtime'] + (float)$r['bonus'], 2);
    $advDed  = round((float)$r['advances_deducted'], 2);
    $loanDed = round((float)$r['loan_deduction'], 2);
    $othDed  = round((float)$r['other_deductions'], 2);
    $otherDed= round($loanDed + $othDed, 2);
    $period  = date_display($r['period_start']) . ' → ' . date_display($r['period_end']);
    $freqLabel = $r['salary_frequency'] === 'weekly' ? __('Weekly') : __('Monthly');
    $photo   = $imgPhoto($r['photo_path'] ?? null);
    $adv     = (float)($r['adv_outstanding'] ?? 0.0); // outstanding AFTER this payslip's deduction
    $advDedThisPeriod = (float)($r['adv_deducted_this_period'] ?? 0.0);
    $advBefore = round($adv + $advDedThisPeriod, 2);   // outstanding BEFORE this payslip
    $advRemaining = round($adv, 2);
    $statusInfo = $statusLabel[$r['disp_status']] ?? [__('Unknown'), 'gray'];
    $canPay = in_array($r['status'], ['draft', 'partial'], true) && $r['disp_status'] !== 'paid' && $rem > 0.005;
    $hasPending = (float)($pendingPay[(int)$r['id']] ?? 0) > 0;
  ?>
  <tr>
    <td style="width:44px">
      <?php if ($photo): ?>
        <img src="<?= e($photo) ?>" alt="<?= e($r['employee']) ?>" style="width:34px;height:34px;border-radius:50%;object-fit:cover;border:1px solid var(--line)">
      <?php else: ?>
        <div style="width:34px;height:34px;border-radius:50%;background:#eef3ec;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#0e5a34;border:1px solid var(--line)">
          <?= e(mb_strtoupper(mb_substr($r['employee'], 0, 1))) ?>
        </div>
      <?php endif; ?>
    </td>
    <td>
      <?= e($r['employee']) ?>
      <?php if ($r['join_date']): ?><br><span class="muted" style="font-size:11px"><?= __('Joined') ?> <?= date_display($r['join_date']) ?></span><?php endif; ?>
    </td>
    <td class="mono" style="width:100px"><?= e($r['code']) ?></td>
    <td style="width:150px"><?= e($period) ?></td>
    <td style="width:90px"><span class="badge gray" style="font-size:11px"><?= e($freqLabel) ?></span></td>
    <td class="num" style="width:100px"><?= money($gross, false) ?></td>
    <td class="num" style="width:110px"><?= money($advBefore, false) ?></td>
    <td class="num" style="width:110px"><?= $advDed > 0 ? money($advDed, false) : '—' ?></td>
    <td class="num" style="width:110px"><?= $otherDed > 0 ? money($otherDed, false) : '—' ?></td>
    <td class="num" style="width:100px"><strong><?= money($net) ?></strong></td>
    <td class="num" style="width:100px"><?= $paid > 0 ? money($paid, false) : '—' ?></td>
    <td class="num" style="width:100px"><strong><?= money($rem) ?></strong></td>
    <td class="num" style="width:110px"><?= money($advRemaining, false) ?></td>
    <td style="width:100px">
      <span class="badge <?= $statusInfo[1] ?>"><?= e($statusInfo[0]) ?></span>
      <?php if ($hasPending): ?><br><span class="muted" style="font-size:10px"><?= __('Awaiting approval') ?></span><?php endif; ?>
    </td>
    <td style="width:130px" class="btn-group">
      <?php if ($hasPending): ?>
        <span class="badge blue" style="font-size:10px;padding:4px 6px"><?= __('Awaiting Approval') ?></span>
      <?php elseif ($canPay): ?>
        <button class="btn btn-primary btn-sm" type="button" onclick="openPayModal(<?= (int)$r['id'] ?>, '<?= e(addslashes($r['employee'])) ?>', <?= round($rem, 2) ?>, <?= round($advRemaining, 2) ?>, '<?= e($r['period_start']) ?>', '<?= e($r['period_end']) ?>')">
          <?= __('Pay Now') ?>
        </button>
      <?php else: ?>
        <span class="badge gray" style="font-size:10px;padding:4px 6px"><?= __('Settled') ?></span>
      <?php endif; ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url('salary-payments/payment-history/' . (int)$r['id'])) ?>" title="<?= __('View Payment & Advance History') ?>">📜</a>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>

<!-- ============ Payment Confirmation Modal ============ -->
<div id="salaryPayModal" class="erp-modal-overlay no-print" hidden style="display:none;position:fixed;inset:0;background:rgba(10,20,13,.55);z-index:120;align-items:center;justify-content:center;padding:18px">
  <div class="panel" style="width:100%;max-width:480px;margin:auto;background:#fff;border-radius:14px;padding:22px;box-shadow:0 10px 30px rgba(0,0,0,.25);max-height:92vh;overflow-y:auto">
    <h3 style="margin-top:0"><?= __('Confirm Salary Payment') ?></h3>

    <div style="padding:12px;background:#f6faf7;border:1px solid var(--line);border-radius:8px;margin-bottom:16px;font-size:13px">
      <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:5px"><span class="muted"><?= __('Employee') ?></span><strong id="payEmpName" style="color:#0e5a34"></strong></div>
      <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:5px"><span class="muted"><?= __('Salary Period') ?></span><span id="payPeriod"></span></div>
      <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:5px"><span class="muted"><?= __('Remaining Payable') ?></span><strong id="payNetPay"></strong></div>
      <div style="display:flex;justify-content:space-between;gap:12px"><span class="muted"><?= __('Advance Outstanding') ?></span><strong id="payAdvOutstanding" style="color:#8a4b05"></strong></div>
    </div>

    <form id="salaryPayForm" method="post" action="<?= e(url('salary-payments/pay')) ?>" style="display:flex;flex-direction:column;gap:10px">
      <?= csrf_field() ?>
      <input type="hidden" name="payroll_id" id="payPayrollId">

      <div>
        <label class="f" style="font-weight:600;margin-bottom:4px"><?= __('Payment Amount (Rs)') ?></label>
        <input class="f" type="number" name="amount" id="payAmount" step="0.01" min="0.01" required style="width:100%;padding:8px;border:1px solid var(--line);border-radius:8px">
      </div>

      <div>
        <label class="f" style="font-weight:600;margin-bottom:4px"><?= __('Payment Date') ?></label>
        <input class="f" type="date" name="date" id="payDate" value="<?= e(today()) ?>" required style="width:100%;padding:8px;border:1px solid var(--line);border-radius:8px">
      </div>

      <div>
        <label class="f" style="font-weight:600;margin-bottom:4px"><?= __('Cash / Bank Account') ?></label>
        <select class="f" name="account_id" id="payAccount" required style="width:100%;padding:8px;border:1px solid var(--line);border-radius:8px">
          <?php foreach ($accounts as $a): ?>
            <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['type']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="f" style="font-weight:600;margin-bottom:4px"><?= __('Remarks / Description') ?></label>
        <input class="f" type="text" name="notes" id="payNotes" placeholder="<?= e(__('Optional payment remarks')) ?>" style="width:100%;padding:8px;border:1px solid var(--line);border-radius:8px">
      </div>

      <div class="btn-group" style="display:flex;gap:8px;justify-content:flex-end;margin-top:14px">
        <button type="button" class="btn btn-outline btn-sm" onclick="closePayModal()"><?= __('Cancel') ?></button>
        <button class="btn btn-primary btn-sm" type="submit"><?= __('Confirm Payment') ?></button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  function fmt(v) {
    return new Intl.NumberFormat('en-PK', { style: 'currency', currency: 'PKR', minimumFractionDigits: 2 }).format(Number(v) || 0);
  }

  window.openPayModal = function (payrollId, empName, remaining, advBalance, periodStart, periodEnd) {
    document.getElementById('payPayrollId').value = payrollId;
    document.getElementById('payEmpName').textContent = empName;
    document.getElementById('payNetPay').textContent = fmt(remaining);
    document.getElementById('payAdvOutstanding').textContent = fmt(advBalance);
    document.getElementById('payPeriod').textContent = periodStart + ' → ' + periodEnd;

    const amt = document.getElementById('payAmount');
    amt.value = (Number(remaining) || 0).toFixed(2);
    amt.max = (Number(remaining) || 0).toFixed(2);

    const modal = document.getElementById('salaryPayModal');
    modal.hidden = false;
    modal.style.display = 'flex';
    amt.focus();
    if (amt.select) amt.select();
  };

  window.closePayModal = function () {
    const modal = document.getElementById('salaryPayModal');
    modal.hidden = true;
    modal.style.display = 'none';
    document.getElementById('salaryPayForm').reset();
  };

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') window.closePayModal();
  });

  const overlay = document.getElementById('salaryPayModal');
  if (overlay) {
    overlay.addEventListener('click', function (e) {
      if (e.target === this) window.closePayModal();
    });
  }

  const amt = document.getElementById('payAmount');
  if (amt) {
    amt.addEventListener('input', function () {
      const max = parseFloat(this.max);
      const val = parseFloat(this.value);
      if (!isNaN(max) && !isNaN(val) && val > max) this.value = max.toFixed(2);
    });
  }
})();
</script>

<style>
.stat-strip .sc-sub { font-size: 11px; color: var(--muted); }
.table-wrap .btn-group { display: flex; gap: 4px; flex-wrap: wrap; }
</style>
