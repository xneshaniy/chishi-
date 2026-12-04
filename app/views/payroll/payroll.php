<?php $title = __('Payroll Run'); ?>
<?php
// Which employees already have a payslip for this period (any status)
$generatedEmpIds = [];
foreach ($rows as $r) { $generatedEmpIds[(int)$r['employee_id']] = true; }
// Employees already having a draft (can be regenerated) vs paid/pending (cannot)
$draftEmpIds = [];
$paidEmpIds = [];
foreach ($rows as $r) {
    if ($r['status'] === 'draft') $draftEmpIds[(int)$r['employee_id']] = true;
    else $paidEmpIds[(int)$r['employee_id']] = true;
}
// Determine period type hint from dates
$isWeeklyPeriod = false;
if ($from && $to) {
    $d1 = new DateTimeImmutable($from); $d2 = new DateTimeImmutable($to);
    $isWeeklyPeriod = $d1->diff($d2)->days <= 7;
}
?>
<form method="get" class="toolbar"><input type="hidden" name="r" value="payroll">
  <label class="muted"><?= __('Period from') ?></label><input type="date" name="from" value="<?= e($from) ?>" id="periodFrom">
  <label class="muted"><?= __('to') ?></label><input type="date" name="to" value="<?= e($to) ?>" id="periodTo">
  <button class="btn btn-outline" type="submit"><?= __('Show') ?></button>
  <a class="btn btn-outline" href="<?= e(url('payroll')) ?>"><?= __('Reset') ?></a>
</form>

<div class="two-col">
  <!-- Generate form -->
  <form method="post" action="<?= e(url('payroll/generate')) ?>" class="panel"><?= csrf_field() ?>
    <input type="hidden" name="period_start" id="hiddenStart" value="<?= e($from) ?>">
    <input type="hidden" name="period_end" id="hiddenEnd" value="<?= e($to) ?>">
    <h2><?= __('Generate Salary — Period Selection') ?></h2>

    <div class="toolbar" style="margin-bottom:10px;gap:12px;flex-wrap:wrap">
      <div>
        <label class="muted"><?= __('Period Type') ?></label><br>
        <select class="f" name="period_type" id="periodType" style="width:170px">
          <option value="month"><?= __('Salary Month') ?></option>
          <option value="week"><?= __('Salary Week') ?></option>
        </select>
      </div>
      <div id="monthPicker" style="display:<?= $isWeeklyPeriod ? 'none' : 'block' ?>;">
        <label class="muted"><?= __('Select Month') ?></label><br>
        <input type="month" class="f" name="salary_month" id="salaryMonth" value="<?= date('Y-m', strtotime($from)) ?>" style="width:170px">
      </div>
      <div>
        <label class="muted"><?= __('Start Date') ?></label><br>
        <input type="date" class="f" name="period_start" id="startDate" value="<?= e($from) ?>" style="width:170px">
      </div>
      <div>
        <label class="muted"><?= __('End Date') ?></label><br>
        <input type="date" class="f" name="period_end" id="endDate" value="<?= e($to) ?>" style="width:170px">
      </div>
    </div>

    <p class="help"><?= __("Weekly and Monthly staff are generated independently — pick the frequency to generate for that staff only. Weekly pays rate × present days / 6 working days (Half Day 0.5). Monthly pays full rate. Advances and due loan installments deduct automatically. Nothing posts until Owner/Admin approves each payment.") ?></p>

    <div class="toolbar" style="margin-bottom:10px;gap:12px;flex-wrap:wrap">
      <div>
        <label class="muted"><?= __('Salary Frequency') ?></label><br>
        <select class="f" name="frequency" id="freqSelect" style="width:220px">
          <option value="all"><?= __('All active employees (both frequencies)') ?></option>
          <option value="monthly"><?= __('Monthly employees only') ?></option>
          <option value="weekly"><?= __('Weekly employees only') ?></option>
        </select>
      </div>
    </div>

    <!-- Employee selection -->
    <div style="margin:12px 0;border-top:1px solid var(--line);padding-top:8px">
      <label class="muted" style="font-weight:700"><?= __('Select Employees') ?> <span class="badge gray"><?= count($monthlyEmps) + count($weeklyEmps) ?> <?= __('active') ?></span></label>

      <?php if (count($monthlyEmps)): ?>
      <div style="margin-top:8px">
        <label class="muted" style="font-weight:600;margin-bottom:6px"><?= __('Monthly Salary Employees') ?></label>
        <div style="display:flex;flex-wrap:wrap;gap:8px;max-height:220px;overflow-y:auto;border:1px solid var(--line);border-radius:8px;padding:8px;background:#fbfcfb">
          <?php foreach ($monthlyEmps as $e): $already = isset($generatedEmpIds[(int)$e['id']]); $isDraft = isset($draftEmpIds[(int)$e['id']]); ?>
          <label style="display:flex;align-items:center;gap:6px;width:150px;font-size:12px;padding:4px 6px;border-radius:6px<?= $already ? ' background:var(--amber-soft);' : '' ?>">
            <input type="checkbox" name="employee_ids[]" value="<?= (int)$e['id'] ?>"<?= $already ? ' disabled' : '' ?> style="margin:0">
            <span title="<?= e($e['name']) . ' (' . e($e['code']) . ') — Joined: ' . e($e['join_date'] ?: '—') . ' — Rate: ' . money($e['salary_rate']) ?>"><?= e($e['name']) ?> <span class="muted" style="font-size:10px">[<?= e($e['code']) ?>]</span><?= $already ? ' <span class="badge gray" style="font-size:10px">✓</span>' : '' ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <p class="help" style="margin-top:4px"><?= __('Already generated for this period are disabled.') ?></p>
      </div>
      <?php endif; ?>

      <?php if (count($weeklyEmps)): ?>
      <div style="margin-top:10px">
        <label class="muted" style="font-weight:600;margin-bottom:6px"><?= __('Weekly Salary Employees') ?></label>
        <div style="display:flex;flex-wrap:wrap;gap:8px;max-height:220px;overflow-y:auto;border:1px solid var(--line);border-radius:8px;padding:8px;background:#fbfcfb">
          <?php foreach ($weeklyEmps as $e): $already = isset($generatedEmpIds[(int)$e['id']]); $isDraft = isset($draftEmpIds[(int)$e['id']]); ?>
          <label style="display:flex;align-items:center;gap:6px;width:150px;font-size:12px;padding:4px 6px;border-radius:6px<?= $already ? ' background:var(--amber-soft);' : '' ?>">
            <input type="checkbox" name="employee_ids[]" value="<?= (int)$e['id'] ?>"<?= $already ? ' disabled' : '' ?> style="margin:0">
            <span title="<?= e($e['name']) . ' (' . e($e['code']) . ') — Joined: ' . e($e['join_date'] ?: '—') . ' — Rate: ' . money($e['salary_rate']) ?>"><?= e($e['name']) ?> <span class="muted" style="font-size:10px">[<?= e($e['code']) ?>]</span><?= $already ? ' <span class="badge gray" style="font-size:10px">✓</span>' : '' ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <p class="help" style="margin-top:4px"><?= __('Already generated for this period are disabled.') ?></p>
      </div>
      <?php endif; ?>

      <?php if (count($generatedEmpIds) && empty($monthlyEmps) && empty($weeklyEmps)): ?>
      <p class="help"><?= __('All active employees already have a payslip for this period.') ?></p>
      <?php endif;
      if (count($paidEmpIds) > 0): ?>
      <p class="help" style="margin-top:6px"><?= sprintf(__('%d employee(s) already have a payslip for this period and were skipped. Reverse a payslip to re-generate it.'), count($paidEmpIds)) ?></p>
      <?php endif;
      if (count($draftEmpIds) > 0): ?>
      <p class="help" style="margin-top:4px"><?= sprintf(__('%d employee(s) have a draft — generating again will replace their draft.'), count($draftEmpIds)) ?></p>
      <?php endif; ?>
    </div>

    <button class="btn btn-dark" type="submit" <?= (count($monthlyEmps) + count($weeklyEmps)) === 0 || count($generatedEmpIds) >= (count($monthlyEmps) + count($weeklyEmps)) ? 'disabled' : '' ?>><?= __('Generate Draft Payroll') ?></button>
  </form>

  <!-- Period summary -->
  <div class="panel">
    <h2><?= __('Period:') ?> <strong><?= e(date_display($from)) ?> → <?= e(date_display($to)) ?></strong></h2>
    <p class="muted"><?= count($rows) ?><?= __('payslip(s) ·') ?> <?= __('Net pay:') ?> <strong><?= money($sum) ?></strong></p>
    <p class="muted"><?= __('Paid:') ?> <strong><?= money($paidSum) ?></strong> · <?= __('Remaining payable:') ?> <strong><?= money($sum - $paidSum) ?></strong></p>
    <p class="help"><?= __('Pay buttons submit for Owner/Admin approval — money leaves only after approval. The amount field defaults to the full remaining balance; enter a SMALLER amount for a partial payment (repeat until zero). Rejected payments never affect the ledger; reverse a paid payslip to release deductions.') ?></p>
    <?php if ($rows): ?><p class="help"><strong><?= __('Print payslips:') ?></strong><?= __('each row has a') ?><em><?= __('Print') ?></em><?= __('link (Ctrl+P → Save as PDF).') ?></p><?php endif; ?>
  </div>
</div>

<?php if ($rows): ?>
<div class="panel"><div class="table-wrap"><table class="tbl"><thead><tr><th><?= __('Code') ?></th><th><?= __('Employee') ?></th><th><?= __('Type') ?></th><th class="num"><?= __('Basic') ?></th><th class="num"><?= __('OT') ?></th><th class="num"><?= __('Adv. Ded.') ?></th><th class="num"><?= __('Loan Ded.') ?></th><th class="num"><?= __('Net Pay') ?></th><th class="num"><?= __('Paid') ?></th><th class="num"><?= __('Remaining') ?></th><th><?= __('Status') ?></th><th></th></tr></thead>
<tbody><?php foreach ($rows as $p): $rem = round(max(0, (float)$p['net_pay'] - (float)$p['amount_paid']), 2); $awaiting = (float)($pendingPay[(int)$p['id']] ?? 0); ?><tr><td class="mono"><?= e($p['code']) ?></td><td><?= e($p['employee']) ?></td><td><?= e($p['salary_type']) ?></td><td class="num"><?= money($p['basic'], false) ?></td><td class="num"><?= $p['overtime'] > 0 ? money($p['overtime'], false) : '—' ?></td><td class="num"><?= $p['advances_deducted'] > 0 ? money($p['advances_deducted'], false) : '—' ?></td><td class="num"><?= $p['loan_deduction'] > 0 ? money($p['loan_deduction'], false) : '—' ?></td><td class="num"><strong><?= money($p['net_pay']) ?></strong></td><td class="num"><?= money($p['amount_paid'], false) ?></td><td class="num"><strong><?= money($rem, false) ?></strong></td>
<td><span class="badge <?= ['draft'=>'amber','pending_approval'=>'blue','partial'=>'blue','paid'=>'green','reversed'=>'red','rejected'=>'gray'][$p['status']] ?? 'gray' ?>"><?= e(strtoupper(str_replace('_',' ',$p['status']))) ?></span></td>
<td class="btn-group">
<?php if ($awaiting > 0): ?>
  <span class="badge blue"><?= __('Awaiting approval:') ?><?= money($awaiting, false) ?></span>
<?php elseif (in_array($p['status'], ['draft','partial']) && $rem > 0): ?>
  <form method="post" action="<?= e(url('payroll/' . (int)$p['id'] . '/pay')) ?>" style="display:flex;gap:4px;flex-wrap:wrap"><?= csrf_field() ?>
    <input class="f" style="width:100px;padding:4px 6px;font-size:12px" type="number" step="0.01" min="0.01" max="<?= e((string)$rem) ?>" name="amount" value="<?= e((string)$rem) ?>" title="<?= __('Leave blank or keep default to pay in full; enter less for a partial payment.') ?>" required>
    <select name="account_id" class="f" style="width:auto;padding:4px 6px;font-size:12px" required><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select>
    <!-- Extra Payment Fields -->
    <div style="margin-top:6px;">
      <label class="muted" style="display:block;font-size:12px;margin-bottom:4px"><?= __('Extra Payment') ?></label>
      <label style="display:flex;align-items:center;margin-right:12px;">
        <input type="number" step="0.01" min="0" name="extra_amount" value="0.00" class="f" style="width:80px;padding:2px 4px;font-size:12px" required>
        Rs
      </label>
      <select name="extra_category" class="f" style="width:130px;padding:2px 4px;font-size:12px">
        <option value=""><?= __('— category —') ?></option>
        <option value="bonus"><?= __('Bonus') ?></option>
        <option value="overtime"><?= __('Overtime') ?></option>
        <option value="incentive"><?= __('Incentive') ?></option>
        <option value="allowance"><?= __('Allowance') ?></option>
        <option value="other"><?= __('Other') ?></option>
      </select>
      <input type="text" name="extra_description" class="f" style="width:200px;padding:2px 4px;font-size:12px" placeholder="<?= __('Description / Remarks') ?>">
    </div>
    <button class="btn btn-primary btn-sm" type="submit"><?= $rem < (float)$p['net_pay'] ? __('Pay Balance') : __('Submit for Approval') ?></button></form>
<?php elseif ($p['status'] === 'paid'): ?>
  <form method="post" action="<?= e(url('payroll/' . (int)$p['id'] . '/reverse')) ?>" style="display:inline" data-confirm="<?= e(__('Reverse this payslip? The journal(s) will be reversed and deductions released to advances/loans.')) ?>"><?= csrf_field() ?><button class="btn btn-danger btn-sm" type="submit"><?= __('Reverse') ?></button></form>
<?php endif; ?>
<a class="btn btn-outline btn-sm" href="<?= e(url('payroll/payslip/' . (int)$p['id'])) ?>"><?= __('Print') ?></a>
</td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<script>
// Auto-calculate dates from month selection
const monthInput = document.getElementById('salaryMonth');
const startInput = document.getElementById('startDate');
const endInput = document.getElementById('endDate');
const hiddenStart = document.getElementById('hiddenStart');
const hiddenEnd = document.getElementById('hiddenEnd');
const periodType = document.getElementById('periodType');
const monthPicker = document.getElementById('monthPicker');

function updateDatesFromMonth() {
  if (!monthInput || !startInput || !endInput) return;
  const val = monthInput.value; // YYYY-MM
  if (!val) return;
  const [y, m] = val.split('-').map(Number);
  const first = new Date(y, m - 1, 1);
  const last = new Date(y, m, 0);
  startInput.value = first.toISOString().split('T')[0];
  endInput.value = last.toISOString().split('T')[0];
  if (hiddenStart) hiddenStart.value = startInput.value;
  if (hiddenEnd) hiddenEnd.value = endInput.value;
}
if (monthInput) { monthInput.addEventListener('change', updateDatesFromMonth); }

// Sync visible date inputs to hidden fields on any change (so form submits correct values)
if (startInput) startInput.addEventListener('change', function () { if (hiddenStart) hiddenStart.value = this.value; });
if (endInput) endInput.addEventListener('change', function () { if (hiddenEnd) hiddenEnd.value = this.value; });

// Toggle period type UI
if (periodType && monthPicker) {
  periodType.addEventListener('change', function () {
    monthPicker.style.display = this.value === 'month' ? 'block' : 'none';
    if (this.value === 'week') {
      // For week, keep manual start/end dates
    }
  });
}

// "Select all" per frequency group — add select-all links
document.querySelectorAll('input[name="employee_ids[]"]').forEach(function(cb) {
  cb.title = cb.title || '';
});
</script>
<style>
#periodType, #freqSelect { margin-top: 4px; }
.help { font-size: 12px; color: var(--muted); margin-top: 6px; }
</style>
