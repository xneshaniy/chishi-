<?php
$title = __('New Expense');
$categories = $categories ?? [];
$accounts = $accounts ?? [];
$selectedCategory = (int)inp('category_id', 0);
?>
<?php partial('partials/approval_notice', ['noticeKey' => 'Expense maintenance approval notice']); ?>
<div class="panel expense-form-panel">
  <div class="expense-form-head">
    <div>
      <h2 style="margin:0"><?= __('Factory Expense') ?></h2>
      <p class="muted" style="margin:4px 0 0"><?= __('Choose a category. Relevant fields appear automatically.') ?></p>
    </div>
    <span class="badge green"><?= __('Existing ledger posting') ?></span>
  </div>

  <form method="post" enctype="multipart/form-data" id="factoryExpenseForm">
    <?= csrf_field() ?><?= idempotency_input() ?>

    <div class="expense-core-grid">
      <div class="span-all">
        <label class="f" for="categorySelect"><?= __('Category *') ?></label>
        <select class="f" name="category_id" id="categorySelect" required>
          <option value=""><?= __('— select category —') ?></option>
          <?php foreach ($categories as $c):
            $selected = $selectedCategory === (int)$c['id'] || (string)inp('category', '') === (string)$c['slug'];
          ?>
            <option value="<?= (int)$c['id'] ?>"
              data-template="<?= e($c['field_template'] ?: 'other') ?>"
              data-slug="<?= e($c['slug'] ?? '') ?>"
              <?= $selected ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div><label class="f"><?= __('Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
      <div><label class="f"><?= __('Amount (Rs) *') ?></label><input class="f" type="number" step="0.01" min="0.01" name="amount" required></div>
      <div><label class="f"><?= __('Payee / Vendor') ?></label><input class="f" name="payee" placeholder="<?= e(__('e.g. Restaurant, LESCO, driver, landlord')) ?>"></div>
      <div><label class="f"><?= __('Description / Bill Details') ?></label><input class="f" name="description" placeholder="<?= e(__('e.g. Guest dinner for 4 — Nadeem & family')) ?>"></div>

      <div><label class="f"><?= __('Payment Type') ?></label><select class="f" name="payment_type" id="payType"><option value="cash"><?= __('Paid from Cash') ?></option><option value="bank"><?= __('Paid from Bank') ?></option><option value="payable"><?= __('On credit (expense payable)') ?></option></select></div>
      <div id="accountWrap"><label class="f"><?= __('Cash / Bank Account') ?></label><select class="f" name="account_id" id="accountId"><option value=""><?= __('— select —') ?></option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" data-type="<?= e($a['type']) ?>"><?= e($a['name']) ?> (<?= strtoupper(e($a['type'])) ?>)</option><?php endforeach; ?></select></div>
      <div><label class="f"><?= __('Receipt / Photo') ?></label><input class="f" type="file" name="attachment" accept="image/jpeg,image/png,image/webp,application/pdf"><span class="muted" style="font-size:11px"><?= __('JPG / PNG / WebP / PDF, max 5 MB') ?></span></div>
      <div><label class="f"><?= __('Quantity') ?></label><input class="f" type="number" step="0.001" min="0" name="qty" placeholder="<?= e(__('optional, e.g. 4 kg, 3 plates')) ?>"></div>
    </div>

    <section id="dynamicFields" class="dynamic-fields"></section>

    <div class="span-all" style="margin-top:12px"><label class="f"><?= __('Notes') ?></label><textarea class="f" name="notes" rows="2" placeholder="<?= e(__('Optional notes')) ?>"></textarea></div>

    <p class="help"><?= __('Expenses are recorded as') ?><strong><?= __('pending') ?></strong> <?= __('and posted to the ledger after Owner/Admin approval — Dr Expense, Cr Cash/Bank/Payable. Cash and bank balances update only when approved.') ?></p>
    <div class="btn-group mt"><button class="btn btn-primary" type="submit"><?= __('Save (Pending Approval)') ?></button><a class="btn btn-outline" href="<?= e(url('expenses')) ?>"><?= __('Cancel') ?></a></div>
  </form>
</div>

<style>
.expense-form-panel { max-width: 1120px; margin: 0 auto; }
.expense-form-head { display:flex; justify-content:space-between; gap:12px; align-items:flex-start; flex-wrap:wrap; border-bottom:1px solid var(--line,#d8dee3); padding-bottom:12px; margin-bottom:14px; }
.expense-core-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }
.expense-core-grid .span-all { grid-column:1 / -1; }
.dynamic-fields { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; margin-top:14px; padding:14px; border:1px solid var(--line,#d8dee3); border-radius:10px; background:#f8fafc; }
.dynamic-fields .dyn-field { display:flex; flex-direction:column; gap:5px; }
.dynamic-fields .span-all { grid-column:1 / -1; }
.dynamic-fields h3 { grid-column:1 / -1; margin:0; font-size:14px; }
@media (max-width: 900px) { .expense-core-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .dynamic-fields { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width: 640px) { .expense-core-grid, .dynamic-fields { grid-template-columns:1fr; } }
</style>

<script>
(function(){
  var category = document.getElementById('categorySelect');
  var dyn = document.getElementById('dynamicFields');
  var payType = document.getElementById('payType');
  var accountWrap = document.getElementById('accountWrap');
  var accountId = document.getElementById('accountId');

  var schemas = {
    factory_maintenance: [
      {key:'factory_location', label:'Factory location / section', placeholder:'e.g. Factory, line 1, warehouse'},
      {key:'machine_item', label:'Item or machine repaired', placeholder:'Machine / asset name'},
      {key:'problem', label:'Problem', placeholder:'What went wrong'},
      {key:'repair_details', label:'Repair details', placeholder:'Work performed', textarea:true},
      {key:'parts_used', label:'Parts used', placeholder:'Parts replaced / consumed', textarea:true},
      {key:'repair_date', label:'Repair date', type:'date'},
      {key:'vendor', label:'Mechanic / vendor', placeholder:'Vendor or technician'}
    ],
    vehicle_repair: [
      {key:'vehicle_name', label:'Vehicle name', placeholder:'Vehicle name / number'},
      {key:'repair_details', label:'Repair details', placeholder:'Work performed', textarea:true},
      {key:'parts_replaced', label:'Parts replaced', placeholder:'Parts replaced', textarea:true},
      {key:'mechanic_vendor', label:'Mechanic / vendor', placeholder:'Mechanic or garage'}
    ],
    machinery_repair: [
      {key:'machine_name', label:'Machine name', placeholder:'Machine / equipment'},
      {key:'machine_location', label:'Factory location / section', placeholder:'Location'},
      {key:'problem', label:'Problem', placeholder:'Issue found'},
      {key:'repair_details', label:'Repair details', placeholder:'Work performed', textarea:true},
      {key:'parts_used', label:'Parts used', placeholder:'Parts replaced', textarea:true},
      {key:'mechanic_vendor', label:'Mechanic / vendor', placeholder:'Vendor'}
    ],
    utilities: [
      {key:'utility_type', label:'Utility type', placeholder:'Electricity, water, gas, internet…'},
      {key:'bill_month', label:'Bill month', type:'month'},
      {key:'due_date', label:'Due date', type:'date'},
      {key:'payment_date', label:'Payment date', type:'date'}
    ],
    fuel_transport: [
      {key:'vehicle_transport', label:'Vehicle or transport details', placeholder:'Vehicle / transport'},
      {key:'fuel_quantity', label:'Fuel quantity (optional)', placeholder:'e.g. 20 litres'}
    ],
    employee_salary: [
      {key:'employee_name', label:'Employee name', placeholder:'Employee'},
      {key:'salary_period', label:'Salary period', type:'month'}
    ],
    employee_bonus: [
      {key:'employee_name', label:'Employee / person name', placeholder:'Employee or person'},
      {key:'bonus_type', label:'Bonus type', placeholder:'e.g. performance, Eid, attendance'},
      {key:'reason', label:'Reason', placeholder:'Reason', textarea:true}
    ],
    gift: [
      {key:'person_name', label:'Employee / person name', placeholder:'Employee or person'},
      {key:'gift_type', label:'Gift type', placeholder:'Gift type'},
      {key:'reason', label:'Reason', placeholder:'Reason', textarea:true}
    ],
    food: [
      {key:'event_purpose', label:'Purpose / event', placeholder:'Meeting, factory event…'},
      {key:'attendees', label:'Attendees', placeholder:'Number / names'}
    ],
    office: [
      {key:'office_item', label:'Office item / service', placeholder:'Stationery, software…'}
    ],
    raw_material: [
      {key:'material_name', label:'Raw material / supply', placeholder:'Material name'},
      {key:'supplier', label:'Supplier', placeholder:'Supplier'},
      {key:'quantity', label:'Quantity', placeholder:'Quantity'}
    ],
    cleaning: [
      {key:'factory_location', label:'Factory location / section', placeholder:'Location'},
      {key:'cleaning_details', label:'Cleaning / maintenance details', placeholder:'Work performed', textarea:true}
    ],
    travel: [
      {key:'travel_purpose', label:'Travel purpose', placeholder:'Purpose'},
      {key:'destination', label:'Destination', placeholder:'Destination'},
      {key:'travel_mode', label:'Travel mode', placeholder:'Car, train, flight…'}
    ],
    medical: [
      {key:'person_name', label:'Person name', placeholder:'Employee / person'},
      {key:'medical_purpose', label:'Medical purpose', placeholder:'Treatment / reason'},
      {key:'provider', label:'Provider / clinic', placeholder:'Provider'}
    ],
    other: []
  };

  function renderDynamic(){
    var opt = category && category.selectedOptions ? category.selectedOptions[0] : null;
    var template = opt ? (opt.getAttribute('data-template') || 'other') : 'other';
    var fields = schemas[template] || schemas.other || [];
    dyn.innerHTML = '<h3>' + (fields.length ? 'Category-specific details' : 'Other details') + '</h3>';
    fields.forEach(function(f){
      var name = 'metadata[' + f.key + ']';
      var value = '';
      var input = f.textarea
        ? '<textarea class="f" name="' + name + '" rows="2" placeholder="' + (f.placeholder||'') + '"></textarea>'
        : '<input class="f" name="' + name + '" type="' + (f.type||'text') + '" placeholder="' + (f.placeholder||'') + '" value="' + value + '">';
      dyn.innerHTML += '<label class="dyn-field"><span>' + f.label + '</span>' + input + '</label>';
    });
  }
  function syncPay(){
    var isPayable = payType && payType.value === 'payable';
    if (accountWrap) accountWrap.style.display = isPayable ? 'none' : '';
    if (accountId) { accountId.required = !isPayable; if (isPayable) accountId.value = ''; }
  }
  if (category) category.addEventListener('change', renderDynamic);
  if (payType) payType.addEventListener('change', syncPay);
  renderDynamic(); syncPay();
})();
</script>
