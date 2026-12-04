<?php
$title = __('Salesman Account — ') . e($sm['name']);
$tab = 'account';
require __DIR__ . '/../partials/sm_tabs.php';

$canRecord = (bool)($canRecord ?? false);
$rateMapJson = json_encode($rateMap ?? [], JSON_UNESCAPED_SLASHES);
$customersJson = json_encode($customers ?? [], JSON_UNESCAPED_SLASHES);
$eligibleInvoicesJson = json_encode($eligibleInvoices ?? [], JSON_UNESCAPED_SLASHES);
$invoiceItemsJson = json_encode($invoiceItems ?? [], JSON_UNESCAPED_SLASHES);
$statementUrl = url('salesmen/' . (int)$id . '/recovery/statement', array_filter([
    'from' => $filters['from'] ?: null,
    'to'   => $filters['to'] ?: null,
]));

$sumRegular = 0.0; $sumBonus = 0.0; $sumLineQty = 0.0; $sumPayable = 0.0;
foreach ($issuedLines as $ln) {
    $sumRegular = round($sumRegular + (float)$ln['regular_qty'], 3);
    $sumBonus = round($sumBonus + (float)$ln['bonus_qty'], 3);
    $sumLineQty = round($sumLineQty + (float)$ln['line_qty'], 3);
    $sumPayable = round($sumPayable + (float)$ln['payable'], 2);
}

$acceptedQty = 0.0; $damagedQty = 0.0;
foreach ($returnRows as $rr) {
    if (($rr['return_condition'] ?? 'good') === 'damaged') $damagedQty = round($damagedQty + (float)$rr['qty'], 3);
    else $acceptedQty = round($acceptedQty + (float)$rr['qty'], 3);
}
?>
<style>
  .account-section { margin-bottom:16px; scroll-margin-top:12px; }
  .account-section > h2 { margin-top:0; }
  .account-totals { grid-template-columns:repeat(auto-fill,minmax(165px,1fr)); margin:10px 0 12px; }
  .account-toolbar { display:flex; gap:14px; flex-wrap:wrap; align-items:flex-end; }
  .account-toolbar form { display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; }
  .account-toolbar label { display:block; font-size:11px; font-weight:700; margin-bottom:3px; }
  @media print {
    .tabs-bar, .no-print, .btn-group { display:none !important; }
    .account-section { break-inside:avoid; }
  }
</style>

<header class="simple-hero" style="padding:14px 20px;margin-bottom:10px">
  <div class="greet">
    <span style="font-size:17px;font-weight:800"><?= __('Salesman Account') ?> — <?= e($sm['name']) ?></span><br>
    <small><?= __('Goods Issued → Money Collection → Goods Return. Cash, bank and goods-return credits stay separate; only invoice-linked expenses reduce their selected invoice. Salary is never deducted here.') ?></small>
  </div>
  <div class="btn-group no-print" style="flex-wrap:wrap;gap:6px">
    <?php if (Auth::can('salesmen.edit')): ?><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$id . '/edit')) ?>">✏️ <?= __('Edit Salesman') ?></a><?php endif; ?>
    <button class="btn btn-dark btn-sm" type="button" onclick="window.print()">🖨 <?= __('Print This Account') ?></button>
    <a class="btn btn-outline btn-sm" href="<?= e($statementUrl) ?>" target="_blank">🖨 <?= __('Print Date-wise Statement') ?></a>
  </div>
</header>

<div class="panel no-print" style="margin-bottom:10px">
  <div class="account-toolbar">
    <form method="get" id="accountSalesmanForm">
      <input type="hidden" name="r" value="salesmen/<?= (int)$id ?>/account">
      <div style="min-width:230px">
        <label for="accountSmSearch"><?= __('Select Salesman') ?></label>
        <input class="f" id="accountSmSearch" placeholder="<?= e(__('Type to search name / code / area…')) ?>" autocomplete="off">
      </div>
      <div style="min-width:260px">
        <label for="accountSmSelect"><?= __('Salesman') ?></label>
        <select class="f" name="switch_id" id="accountSmSelect">
          <?php foreach ($salesmen as $s): ?>
            <option value="<?= (int)$s['id'] ?>" data-hay="<?= e(strtolower($s['code'] . ' ' . $s['name'] . ' ' . ($s['area'] ?? '') . ' ' . ($s['phone'] ?? ''))) ?>" <?= (int)$s['id'] === $id ? 'selected' : '' ?>>
              <?= e($s['code'] . ' — ' . $s['name'] . (!empty($s['area']) ? ' — ' . $s['area'] : '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>
    <form method="get">
      <input type="hidden" name="r" value="salesmen/<?= (int)$id ?>/account">
      <div><label for="accountFrom"><?= __('History From') ?></label><input class="f" type="date" id="accountFrom" name="from" value="<?= e($filters['from']) ?>"></div>
      <div><label for="accountTo"><?= __('History To') ?></label><input class="f" type="date" id="accountTo" name="to" value="<?= e($filters['to']) ?>"></div>
      <div><button class="btn btn-outline" type="submit"><?= __('Apply Date Filter') ?></button></div>
    </form>
  </div>
  <p class="help" style="margin:8px 0 0"><?= __('Totals are all-time. The date filter applies to all history tables below.') ?></p>
</div>

<div class="print-area">
<div class="print-only" style="margin-bottom:10px">
  <?= partial('partials/doc_head', ['docTitle' => __('SALESMAN ACCOUNT'), 'docNo' => $sm['code'] . ' — ' . $sm['name'], 'docDate' => ($filters['from'] || $filters['to']) ? trim(($filters['from'] ?: 'Start') . ' → ' . ($filters['to'] ?: today())) : date_display(today())]) ?>
</div>

<section class="panel account-section" id="goods-issued">
  <h2>1. <?= __('Goods Issued') ?></h2>
  <?php partial('partials/approval_notice', ['noticeKey' => 'Salesman goods issue approval notice']); ?>
  <div class="stat-strip account-totals">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Products Issued') ?></div><div class="sc-val"><?= (int)$productsIssued ?></div><div class="sc-sub"><?= __('distinct products') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Issued Quantity (Packets)') ?></div><div class="sc-val"><?= qty($totalIssuedQty) ?></div><div class="sc-sub"><?= __('regular + bonus') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Goods Issued Amount') ?></div><div class="sc-val"><?= money($total_invoiced) ?></div><div class="sc-sub"><?= __('payable goods only') ?></div></div>
    <div class="stat-chip" style="border-color:<?= $outstanding > 0 ? '#f2b8b5' : '#cfe8d5' ?>"><div class="sc-lbl"><?= __('Outstanding Invoice Amount') ?></div><div class="sc-val" style="color:<?= $outstanding > 0 ? '#8f1d13' : '#1d6530' ?>"><?= money(abs($outstanding)) ?></div><div class="sc-sub"><?= $outstanding >= 0 ? __('still payable') : __('credit / advance') ?></div></div>
  </div>

  <?php if (!$canRecord): ?>
    <p class="muted no-print"><?= __('Only authorized users can issue goods.') ?></p>
  <?php else: ?>
  <form method="post" action="<?= e(url($back ?? ('salesmen/' . (int)$id . '/account'))) ?>" class="form-grid no-print" id="goodsIssueForm">
    <?= csrf_field() ?>
    <input type="hidden" name="recovery_action" value="issue">
    <input type="hidden" name="idem_key" value="<?= e($idemKey) ?>-iss">
    <div><label class="f"><?= __('Issue Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
    <div><label class="f"><?= __('Salesman') ?></label><input class="f" value="<?= e($sm['code'] . ' — ' . $sm['name']) ?>" disabled></div>
    <div><label class="f"><?= __('Area') ?></label><select class="f" name="area" id="issueArea" required><option value=""><?= __('— select area —') ?></option>
      <?php foreach ($areaOptions ?? [] as $a): ?><option value="<?= e($a['name']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div><label class="f"><?= __('Customer') ?></label><select class="f" name="customer_id" id="issueCustomer" required><option value=""><?= __('— select customer —') ?></option>
      <?php foreach ($customers ?? [] as $c): ?><option value="<?= (int)$c['id'] ?>" data-area="<?= e($c['area'] ?? '') ?>"><?= e(($c['code'] ? $c['code'] . ' — ' : '') . $c['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="span-2"><label class="f"><?= __('Product') ?></label><select class="f" name="product_id" id="issueProduct" required><option value=""><?= __('— select product —') ?></option>
      <?php foreach ($mainProducts ?? [] as $p): ?>
        <option value="<?= (int)$p['id'] ?>" data-rate="<?= e(number_format((float)$p['issue_rate'], 2, '.', '')) ?>" data-avail="<?= e(number_format((float)$p['available_qty'], 3, '.', '')) ?>">
          <?= e($p['sku'] . ' — ' . $p['name'] . ' (Main WH: ' . qty($p['available_qty']) . ' Packets · Default Rate: Rs ' . number_format((float)$p['issue_rate'], 2) . ')') ?>
        </option>
      <?php endforeach; ?>
    </select></div>
    <div><label class="f"><?= __('Regular Quantity (Packets)') ?></label><input class="f" type="number" step="0.001" min="0" name="paid_qty" id="issuePaidQty" value="0"></div>
    <div><label class="f"><?= __('Bonus Quantity (Packets)') ?></label><input class="f" type="number" step="0.001" min="0" name="bonus_qty" id="issueBonusQty" value="0"></div>
    <div><label class="f"><?= __('Total Quantity (Packets)') ?></label><input class="f" id="issueTotalQty" value="0" readonly style="font-weight:700"></div>
    <div><label class="f"><?= __('Issue Rate (Rs)') ?></label><input class="f" type="number" step="0.01" min="0" name="issue_rate" id="issueRate" value="0.00"></div>
    <div><label class="f"><?= __('Total Payable Amount (auto)') ?></label><input class="f" id="issuePayableText" value="Rs 0.00" readonly style="font-weight:800"></div>
    <div><label class="f"><?= __('Reference / Batch No') ?></label><input class="f" name="reference" placeholder="<?= e(__('e.g. BATCH-01 / INV-01')) ?>"></div>
    <div class="span-2"><label class="f"><?= __('Notes / Reason') ?></label><input class="f" name="notes" placeholder="<?= e(__('e.g. daily route issue / promotional bonus')) ?>"></div>
    <div class="span-2"><p class="help" id="issueMsg" role="status"><?= __('Regular quantity creates payable debt at issue rate. Bonus quantity is free goods (zero payable debt). Stock is transferred from Main Warehouse to salesman van.') ?></p></div>
    <div class="span-2" style="display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn btn-primary btn-xl" type="submit"><?= __('Issue Goods to Salesman') ?></button>
      <button class="btn btn-dark btn-xl" type="submit" name="issue_and_print" value="1">🖨 <?= __('Issue & Print') ?></button>
    </div>
  </form>
  <?php endif; ?>

  <h3 style="font-size:13px;margin:14px 0 6px"><?= __('Goods Issued History') ?></h3>
  <?php if (!$issuedLines): ?>
    <p class="muted"><?= __('No issued goods match this date range.') ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <thead><tr>
      <th><?= __('Date') ?></th><th><?= __('Invoice Number') ?></th><th><?= __('Area') ?></th><th><?= __('Customer') ?></th><th><?= __('Product Name') ?></th>
      <th class="num"><?= __('Regular Qty (Packets)') ?></th><th class="num"><?= __('Bonus Qty (Packets)') ?></th>
      <th class="num"><?= __('Total Qty') ?></th><th class="num"><?= __('Issue Rate') ?></th><th class="num"><?= __('Total Payable Amount') ?></th><th class="no-print"><?= __('Print') ?></th>
    </tr></thead>
    <tbody>
      <?php foreach ($issuedLines as $ln): ?>
      <tr>
        <td><?= date_display($ln['date']) ?></td>
        <td class="mono"><?php if ((int)($ln['sales_invoice_id'] ?? 0) > 0): ?><a href="<?= e(url('sales/invoices/' . (int)$ln['sales_invoice_id'])) ?>" target="_blank"><?= e($ln['issue_no']) ?></a><?php else: ?><?= e($ln['issue_no']) ?><?php endif; ?></td>
        <td><?= e($ln['area'] ?: '—') ?></td>
        <td><?= e($ln['customer_name'] ?: '—') ?></td>
        <td><strong><?= e($ln['sku']) ?></strong> <?= e($ln['name']) ?></td>
        <td class="num"><?= qty($ln['regular_qty']) ?></td>
        <td class="num"><?= qty($ln['bonus_qty']) ?></td>
        <td class="num"><?= qty($ln['line_qty']) ?></td>
        <td class="num"><?= money($ln['rate']) ?></td>
        <td class="num"><?= money($ln['payable']) ?></td>
        <td class="no-print"><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$id . '/issues/' . (int)$ln['issue_id'] . '/view', ['autoprint' => 1])) ?>" target="_blank">🖨 <?= __('Print') ?></a></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot><tr style="font-weight:800;background:#f7f7f7">
      <td colspan="5"><?= __('TOTAL') ?></td>
      <td class="num"><?= qty($sumRegular) ?></td><td class="num"><?= qty($sumBonus) ?></td>
      <td class="num"><?= qty($sumLineQty) ?></td><td></td><td class="num"><?= money($sumPayable) ?></td><td class="no-print"></td>
    </tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>

<section class="panel account-section" id="money-collection">
  <h2>2. <?= __('Money Collection') ?></h2>
  <div class="stat-strip account-totals">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Goods Amount Payable') ?></div><div class="sc-val"><?= money($total_invoiced) ?></div><div class="sc-sub"><?= __('before credits') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Cash Received') ?></div><div class="sc-val"><?= money($cash_received) ?></div><div class="sc-sub"><?= __('Cash-in-Hand') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Bank Received') ?></div><div class="sc-val"><?= money($bank_received) ?></div><div class="sc-sub"><?= __('Bank account') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Money Collected') ?></div><div class="sc-val"><?= money(round($cash_received + $bank_received, 2)) ?></div><div class="sc-sub"><?= __('cash + bank only') ?></div></div>
    <div class="stat-chip" style="border-color:<?= $outstanding > 0 ? '#f2b8b5' : '#cfe8d5' ?>"><div class="sc-lbl"><?= __('Remaining Amount Payable') ?></div><div class="sc-val" style="color:<?= $outstanding > 0 ? '#8f1d13' : '#1d6530' ?>"><?= money(abs($outstanding)) ?></div><div class="sc-sub"><?= __('after cash, bank, returns, adjustments') ?></div></div>
  </div>

  <?php if (!$canRecord): ?>
    <p class="muted no-print"><?= __('Only authorized users can record money collections.') ?></p>
  <?php else: ?>
  <form method="post" action="<?= e(url($back ?? ('salesmen/' . (int)$id . '/account'))) ?>" class="form-grid no-print" id="moneyCollectionForm">
    <?= csrf_field() ?>
    <input type="hidden" name="recovery_action" value="payment">
    <input type="hidden" name="idem_key" value="<?= e($idemKey) ?>">
    <input type="hidden" name="total_amount" id="moneyTotalHidden" value="0.00">
    <div><label class="f"><?= __('Collection Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
    <div><label class="f"><?= __('Salesman Name') ?></label><input class="f" value="<?= e($sm['code'] . ' — ' . $sm['name']) ?>" disabled></div>
    <div><label class="f"><?= __('Collected By Salesman') ?></label><select class="f" name="collected_by_salesman_id" required>
      <?php foreach ($salesmen as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === $id ? 'selected' : '' ?>><?= e($s['code'] . ' — ' . $s['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div><label class="f"><?= __('Customer') ?></label><select class="f" name="customer_id" id="moneyCustomer" required><option value=""><?= __('— select customer —') ?></option>
      <?php foreach ($customers ?? [] as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e(($c['code'] ? $c['code'] . ' — ' : '') . $c['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="span-2"><label class="f"><?= __('Unpaid / Partially Paid Invoice') ?></label><select class="f" name="invoice_id" id="moneyInvoice" required><option value=""><?= __('— select customer first —') ?></option>
      <?php foreach ($eligibleInvoices ?? [] as $inv): ?>
        <option value="<?= (int)$inv['id'] ?>" data-customer-id="<?= (int)($inv['customer_id'] ?? 0) ?>" data-customer="<?= e($inv['customer_name'] ?? '') ?>" data-remaining="<?= e(number_format((float)$inv['remaining'], 2, '.', '')) ?>" data-status="<?= e($inv['status_label'] ?? '') ?>">
          <?= e($inv['issue_no'] . ' · ' . date_display($inv['date']) . ' · ' . ($inv['customer_name'] ?: __('Unassigned')) . ' · ' . __('Remaining') . ': Rs ' . number_format((float)$inv['remaining'], 2) . ' · ' . ($inv['status_label'] ?? '')) ?>
        </option>
      <?php endforeach; ?>
    </select></div>
    <div class="span-2"><p class="help" id="moneyInvInfo" role="status"><?= __('Select a customer, then choose their unpaid or partially-paid invoice.') ?></p></div>
    <div><label class="f"><?= __('Cash Amount (Rs)') ?></label><input class="f" type="number" step="0.01" min="0" name="cash_amount" id="moneyCash" value="0.00"></div>
    <div><label class="f"><?= __('Bank Amount (Rs)') ?></label><input class="f" type="number" step="0.01" min="0" name="bank_amount" id="moneyBank" value="0.00"></div>
    <div><label class="f"><?= __('Total Collected (auto)') ?></label><input class="f" id="moneyTotalText" value="Rs 0.00" readonly style="font-weight:800"></div>
    <div><label class="f"><?= __('Cash Account (Cash-in-Hand)') ?></label><select class="f" name="cash_account_id"><?php foreach ($cashAccounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="f"><?= __('Bank Account') ?></label><select class="f" name="bank_account_id" id="moneyBankAccount"><option value=""><?= __('— not used —') ?></option><?php foreach ($bankAccounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="f"><?= __('Bank Transaction Reference') ?></label><input class="f" name="bank_reference" id="moneyBankRef" placeholder="<?= e(__('e.g. TRX-000123')) ?>"></div>
    <div><label class="f"><?= __('Notes') ?></label><input class="f" name="notes" placeholder="<?= e(__('e.g. weekly van collection')) ?>"></div>
    <div class="span-2"><p class="help" id="moneyMsg" role="status"><?= __('Cash + Bank is calculated automatically and posted directly against the selected invoice. Multiple partial collections are supported.') ?></p></div>
    <div class="span-2"><button class="btn btn-primary btn-xl" type="submit"><?= __('Add Money Collection') ?></button></div>
  </form>
  <?php endif; ?>

  <h3 style="font-size:13px;margin:14px 0 6px"><?= __('Collection History') ?></h3>
  <?php if (!$collections): ?>
    <p class="muted"><?= __('No money collections match this date range.') ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('Date') ?></th><th><?= __('Collection / Receipt') ?></th><th><?= __('Collected By') ?></th><th><?= __('Invoice Number') ?></th><th><?= __('Customer') ?></th><th class="num"><?= __('Cash') ?></th><th class="num"><?= __('Bank') ?></th><th class="num"><?= __('Total Received') ?></th><th class="num"><?= __('Remaining Balance') ?></th><th><?= __('Allocated Invoices') ?></th><th><?= __('Reference / Notes') ?></th><th><?= __('Print') ?></th></tr></thead>
    <tbody>
      <?php foreach ($collections as $c): ?>
      <tr>
        <td><?= date_display($c['date']) ?></td>
        <td class="mono"><?= e($c['doc_no'] ?: '#' . $c['key']) ?></td>
        <td><?= e($c['collector'] ?: '—') ?></td>
        <td class="mono"><?php
          $invoiceLinks = [];
          foreach ($c['invoices'] ?? [] as $ci) {
            $no = e($ci['issue_no'] ?? '');
            $saleId = (int)($ci['sales_invoice_id'] ?? 0);
            $invoiceLinks[] = $saleId > 0 ? '<a href="' . e(url('sales/invoices/' . $saleId)) . '" target="_blank">' . $no . '</a>' : $no;
          }
          echo $invoiceLinks ? implode(', ', $invoiceLinks) : e($c['invoice_no'] ?: '—');
        ?></td>
        <td><?= e($c['customer'] ?: '—') ?></td>
        <td class="num"><?= money($c['cash']) ?></td>
        <td class="num"><?= money($c['bank']) ?></td>
        <td class="num" style="font-weight:800"><?= money($c['total']) ?></td>
        <td class="num"><?= money($c['balance']) ?></td>
        <td><?php if (!empty($c['invoices'])): ?><?php foreach ($c['invoices'] as $ci): ?><span class="muted"><?= e($ci['issue_no']) ?>: <?= e($ci['status'] ?: 'Unpaid') ?> (Rs <?= e(number_format((float)$ci['amount'], 2)) ?>)</span><br><?php endforeach; ?><?php else: ?>—<?php endif; ?></td>
        <td><?= e($c['reference'] ?: ($c['notes'] ?: '—')) ?><?= $c['method'] !== '' ? '<br><span class="muted">' . e(strtoupper($c['method'])) . '</span>' : '' ?></td>
        <td><?php if (!empty($c['payment_id']) || strpos($c['key'], 'p') === 0): ?><a class="btn btn-outline btn-sm" href="<?= e(url('salesmen/' . (int)$id . '/payments/' . (int)substr($c['key'], 1) . '/print')) ?>" target="_blank"><?= __('Receipt') ?></a><?php else: ?>—<?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <h3 style="font-size:13px;margin:16px 0 6px"><?= __('Invoice-linked Expenses') ?></h3>
  <?php if (!$canRecord): ?>
    <p class="muted no-print"><?= __('Only authorized users can record expenses against invoices.') ?></p>
  <?php else: ?>
  <form method="post" action="<?= e(url($back ?? ('salesmen/' . (int)$id . '/account'))) ?>" class="form-grid no-print" id="accountExpenseForm">
    <?= csrf_field() ?>
    <input type="hidden" name="recovery_action" value="expense">
    <div><label class="f"><?= __('Expense Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
    <div class="span-2"><label class="f"><?= __('Goods Issue Invoice') ?></label><select class="f" name="salesman_issue_id" id="accountExpenseInvoice" required><option value=""><?= __('— select eligible invoice —') ?></option>
      <?php foreach ($eligibleInvoices ?? [] as $inv): ?><option value="<?= (int)$inv['id'] ?>" data-remaining="<?= e(number_format((float)$inv['remaining'], 2, '.', '')) ?>" data-customer="<?= e($inv['customer_name'] ?? '') ?>" data-issue="<?= e($inv['issue_no']) ?>"><?= e($inv['issue_no'] . ' · ' . ($inv['customer_name'] ?: __('Unassigned')) . ' · ' . __('Remaining') . ': Rs ' . number_format((float)$inv['remaining'], 2)) ?></option><?php endforeach; ?>
    </select></div>
    <div><label class="f"><?= __('Category') ?></label><select class="f" name="expense_type" required>
      <option value="food"><?= __('Food & Meals') ?></option>
      <option value="vehicle"><?= __('Vehicle Petrol/Diesel') ?></option>
      <option value="challan"><?= __('Vehicle Challan/Traffic Fine') ?></option>
      <option value="maintenance"><?= __('Vehicle Maintenance') ?></option>
      <option value="transport"><?= __('Transport') ?></option>
      <option value="other"><?= __('Other Expenses') ?></option>
    </select></div>
    <div><label class="f"><?= __('Amount (Rs)') ?></label><input class="f" type="number" step="0.01" min="0.01" name="amount" id="accountExpenseAmount" required></div>
    <div><label class="f"><?= __('Paid By') ?></label><select class="f" name="paid_from" id="accountExpensePaidFrom"><option value="company"><?= __('Company pays (cash / bank)') ?></option><option value="collection"><?= __('Salesman pays from collection') ?></option></select></div>
    <div id="accountExpenseAccountWrap"><label class="f"><?= __('Paid From Account') ?></label><select class="f" name="account_id" id="accountExpenseAccount"><option value=""><?= __('— select —') ?></option><?php foreach ($expenseAccounts ?? [] as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name'] . ' (' . strtoupper($a['type']) . ')') ?></option><?php endforeach; ?></select></div>
    <div id="accountExpensePaymentWrap"><label class="f"><?= __('Payment') ?></label><select class="f" name="payment_type"><option value="cash"><?= __('Cash') ?></option><option value="bank"><?= __('Bank') ?></option></select></div>
    <div class="span-2"><label class="f"><?= __('Description') ?></label><input class="f" name="description" required placeholder="<?= e(__('e.g. diesel for delivery van')) ?>"></div>
    <div class="span-2"><label class="f"><?= __('Notes') ?></label><input class="f" name="notes" placeholder="<?= e(__('optional')) ?>"></div>
    <div class="span-2"><p class="help" id="accountExpenseMsg" role="status"><?= __('Approved expenses reduce only the selected invoice. Manager/Accountant entries wait for approval.') ?></p></div>
    <div class="span-2"><button class="btn btn-primary btn-xl" type="submit"><?= __('Save Invoice-linked Expense') ?></button></div>
  </form>
  <?php endif; ?>

  <?php if (!$expenseRows): ?>
    <p class="muted"><?= __('No expenses linked to invoices yet.') ?></p>
  <?php else: ?>
  <div class="account-toolbar" style="margin:8px 0">
    <div><label for="accountExpenseFilter"><?= __('Filter by Invoice') ?></label>
      <select class="f" id="accountExpenseFilter"><option value=""><?= __('— all invoices —') ?></option>
        <?php foreach ($invoices ?? [] as $inv): ?><option value="<?= (int)$inv['id'] ?>"><?= e($inv['issue_no'] . ' — ' . ($inv['customer_name'] ?: __('Unassigned'))) ?></option><?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="table-wrap"><table class="tbl" id="accountExpenseHistory">
    <thead><tr><th><?= __('Date') ?></th><th><?= __('Invoice Number') ?></th><th><?= __('Customer Name') ?></th><th><?= __('Salesman Name') ?></th><th><?= __('Category') ?></th><th><?= __('Description') ?></th><th><?= __('Paid By') ?></th><th class="num"><?= __('Amount') ?></th><th><?= __('Status') ?></th></tr></thead>
    <tbody>
      <?php foreach ($expenseRows as $er): ?>
      <tr data-invoice-id="<?= (int)($er['salesman_issue_id'] ?? 0) ?>">
        <td><?= date_display($er['date']) ?></td>
        <td class="mono"><?php $erNo = e(($er['invoice_no'] ?? '') ?: ($er['issue_no'] ?? '') ?: '—'); $erSaleId = (int)($er['sales_invoice_id'] ?? 0); ?><?= $erSaleId > 0 ? '<a href="' . e(url('sales/invoices/' . $erSaleId)) . '" target="_blank">' . $erNo . '</a>' : $erNo ?></td>
        <td><?= e($er['customer_name'] ?: '—') ?></td>
        <td><?= e($er['salesman_name'] ?: '—') ?></td>
        <td><?= e(ucfirst(str_replace('_', ' ', (string)$er['expense_type']))) ?></td>
        <td><?= e($er['description'] ?: '—') ?><?= !empty($er['notes']) ? '<br><span class="muted">' . e($er['notes']) . '</span>' : '' ?></td>
        <td><?= e(ucfirst((string)($er['paid_from'] ?? 'company'))) ?></td>
        <td class="num"><?= money($er['amount']) ?></td>
        <td><span class="badge <?= $er['status'] === 'posted' ? 'green' : ($er['status'] === 'pending' ? 'amber' : 'gray') ?>"><?= e(strtoupper((string)$er['status'])) ?></span></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="panel account-section" id="goods-return">
  <h2>3. <?= __('Goods Return') ?></h2>
  <div class="stat-strip account-totals">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Accepted Saleable Qty') ?></div><div class="sc-val"><?= qty($acceptedQty) ?></div><div class="sc-sub"><?= __('Packets restocked to Main Warehouse') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Damaged / Rejected Qty') ?></div><div class="sc-val"><?= qty($damagedQty) ?></div><div class="sc-sub"><?= __('kept out of saleable stock') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Approved Goods Return Credit') ?></div><div class="sc-val"><?= money($return_credit) ?></div><div class="sc-sub"><?= __('reduces goods payable') ?></div></div>
  </div>

  <?php if (!$canRecord): ?>
    <p class="muted no-print"><?= __('Only authorized users can record goods returns.') ?></p>
  <?php else: ?>
  <form method="post" action="<?= e(url($back ?? ('salesmen/' . (int)$id . '/account'))) ?>" class="form-grid no-print" id="goodsReturnForm">
    <?= csrf_field() ?><input type="hidden" name="recovery_action" value="return">
    <div><label class="f"><?= __('Return Date') ?></label><input class="f" type="date" name="date" value="<?= e(today()) ?>" required></div>
    <div><label class="f"><?= __('Return Status') ?></label><select class="f" name="return_condition" id="accountRetCondition"><option value="good"><?= __('Accepted / Saleable') ?></option><option value="damaged"><?= __('Damaged / Rejected') ?></option></select></div>
    <div class="span-2"><label class="f"><?= __('Original Invoice') ?></label>
      <select class="f" name="related_issue_id" id="accountRetInvoice" required><option value=""><?= __('— select original invoice —') ?></option>
        <?php foreach ($invoices ?? [] as $inv): ?><option value="<?= (int)$inv['id'] ?>" data-customer="<?= e($inv['customer_name'] ?? '') ?>"><?= e($inv['issue_no'] . ' · ' . date_display($inv['date']) . ' · ' . ($inv['customer_name'] ?: __('Unassigned'))) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div><label class="f"><?= __('Customer') ?></label><input class="f" id="accountRetCustomer" value="" readonly></div>
    <div class="span-2"><label class="f"><?= __('Product from Invoice') ?></label><select class="f" name="product_id" id="accountRetProduct" required><option value=""><?= __('— select invoice first —') ?></option>
      <?php foreach ($invoiceItems ?? [] as $iid => $items): ?>
        <?php foreach ($items as $it): ?>
          <option value="<?= (int)$it['product_id'] ?>" data-invoice-id="<?= (int)$iid ?>" data-rate="<?= e(number_format((float)$it['rate'], 2, '.', '')) ?>" data-avail="<?= e(number_format((float)$it['available_qty'], 3, '.', '')) ?>" hidden><?= e($it['sku'] . ' — ' . $it['name'] . ' · Rs ' . number_format((float)$it['rate'], 2) . ' · ' . __('Returnable') . ': ' . qty($it['available_qty'])) ?></option>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </select></div>
    <div><label class="f"><?= __('Returnable Quantity (Packets)') ?></label><input class="f" id="accountRetAvailable" value="0" readonly></div>
    <div><label class="f"><?= __('Returned Quantity (Packets)') ?></label><input class="f" type="number" step="0.001" min="0.001" name="qty" id="accountRetQty" value="0" required></div>
    <div><label class="f"><?= __('Original Issue Rate (Rs)') ?></label><input class="f" id="accountRetRate" value="0.00" readonly></div>
    <div><label class="f"><?= __('Returned Goods Value') ?></label><input class="f" id="accountRetValue" value="0.00" readonly style="font-weight:800"></div>
    <div><label class="f"><?= __('Reference') ?></label><input class="f" name="reference" placeholder="<?= e(__('e.g. GRN-102')) ?>"></div>
    <div><label class="f"><?= __('Notes') ?></label><input class="f" name="notes" placeholder="<?= e(__('e.g. unsold stock')) ?>"></div>
    <div class="span-2"><p class="help" id="accountRetMsg" role="status"><?= __('Rate is taken from the selected original invoice only. Partial returns are allowed.') ?></p></div>
    <div class="span-2"><button class="btn btn-primary btn-xl" type="submit"><?= __('Save Goods Return') ?></button></div>
  </form>
  <?php endif; ?>

  <h3 style="font-size:13px;margin:14px 0 6px"><?= __('Goods Return History') ?></h3>
  <?php if (!$returnRows): ?>
    <p class="muted"><?= __('No goods returns match this date range.') ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('Product Name') ?></th><th class="num"><?= __('Returned Quantity (Packets)') ?></th><th class="num"><?= __('Original Issue Rate') ?></th><th class="num"><?= __('Total Return Value') ?></th><th><?= __('Customer') ?></th><th><?= __('Return Date') ?></th><th><?= __('Return Status') ?></th><th><?= __('Invoice / Notes') ?></th><th class="num"><?= __('Adjusted Balance') ?></th></tr></thead>
    <tbody>
      <?php foreach ($returnRows as $rr): $isDamaged = ($rr['return_condition'] ?? 'good') === 'damaged'; ?>
      <tr>
        <td><strong><?= e($rr['sku'] ?? '') ?></strong> <?= e($rr['name'] ?? '—') ?></td>
        <td class="num"><?= qty($rr['qty']) ?></td>
        <td class="num"><?= money($rr['issue_rate']) ?></td>
        <td class="num" style="font-weight:800"><?= money($rr['line_payable']) ?></td>
        <td><?= e($rr['customer_name'] ?: ($rr['invoice_customer_name'] ?? '') ?: '—') ?></td>
        <td><?= date_display($rr['date']) ?></td>
        <td><span class="badge" style="background:<?= $isDamaged ? '#f8d7da' : '#d9f1df' ?>"><?= $isDamaged ? __('Damaged / Rejected') : __('Accepted / Saleable') ?></span></td>
        <td class="mono"><?php $rrSaleId = (int)($rr['sales_invoice_id'] ?? 0); $rrNo = e($rr['invoice_no'] ?: '—'); ?><?= e($rr['issue_no']) ?><br><span class="muted"><?= __('Invoice') ?>: <?= $rrSaleId > 0 ? '<a href="' . e(url('sales/invoices/' . $rrSaleId)) . '" target="_blank">' . $rrNo . '</a>' : $rrNo ?></span><?= !empty($rr['notes']) ? '<br><span class="muted">' . e($rr['notes']) . '</span>' : '' ?></td>
        <td class="num"><?= isset($rr['balance_after']) ? money($rr['balance_after']) : '—' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="panel account-section" id="van-stock">
  <h2>5. <?= __('Current Stock With Salesman') ?></h2>
  <?php $vanTotalQty = 0.0; $vanTotalValue = 0.0; foreach ($vanStock ?? [] as $vs): $vanTotalQty = round($vanTotalQty + (float)$vs['qty'], 3); $vanTotalValue = round($vanTotalValue + (float)$vs['qty'] * (float)$vs['issue_rate'], 2); endforeach; ?>
  <div class="stat-strip account-totals">
    <div class="stat-chip"><div class="sc-lbl"><?= __('Products In Van') ?></div><div class="sc-val"><?= count($vanStock ?? []) ?></div><div class="sc-sub"><?= __('finished goods') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Total Packets In Van') ?></div><div class="sc-val"><?= qty($vanTotalQty) ?></div><div class="sc-sub"><?= __('current warehouse balance') ?></div></div>
    <div class="stat-chip"><div class="sc-lbl"><?= __('Stock Value At Issue Rate') ?></div><div class="sc-val"><?= money($vanTotalValue) ?></div><div class="sc-sub"><?= __('informational') ?></div></div>
  </div>
  <?php if (!$vanStock): ?>
    <p class="muted"><?= __('No stock is currently recorded in this salesman’s van warehouse.') ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('SKU') ?></th><th><?= __('Product Name') ?></th><th class="num"><?= __('Issue Rate') ?></th><th class="num"><?= __('Quantity (Packets)') ?></th><th class="num"><?= __('Value') ?></th></tr></thead>
    <tbody>
      <?php foreach ($vanStock as $vs): ?>
      <tr>
        <td class="mono"><?= e($vs['sku']) ?></td>
        <td><strong><?= e($vs['name']) ?></strong></td>
        <td class="num"><?= money((float)$vs['issue_rate']) ?></td>
        <td class="num"><?= qty((float)$vs['qty']) ?></td>
        <td class="num"><?= money((float)$vs['qty'] * (float)$vs['issue_rate']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot><tr style="font-weight:800;background:#f7f7f7"><td colspan="3"><?= __('TOTAL') ?></td><td class="num"><?= qty($vanTotalQty) ?></td><td class="num"><?= money($vanTotalValue) ?></td></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>
</div><!-- /.print-area -->

<script>
(function () {
  /* Searchable salesman selector */
  var smSearch = document.getElementById('accountSmSearch');
  var smSelect = document.getElementById('accountSmSelect');
  if (smSearch && smSelect) {
    smSearch.addEventListener('input', function () {
      var q = this.value.trim().toLowerCase();
      smSelect.querySelectorAll('option[data-hay]').forEach(function (o) {
        var show = !q || o.getAttribute('data-hay').indexOf(q) !== -1;
        o.hidden = !show;
        o.style.display = show ? '' : 'none';
      });
    });
    smSearch.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); smSelect.focus(); } });
    smSelect.addEventListener('change', function () {
      if (this.value) {
        window.location = <?= json_encode(url('salesmen')) ?> + '/' + encodeURIComponent(this.value) + '/account';
      }
    });
  }

  /* Goods issue: live calculate total quantity (regular + bonus) and payable */
  var iProduct = document.getElementById('issueProduct');
  var iPaidQty = document.getElementById('issuePaidQty');
  var iBonusQty = document.getElementById('issueBonusQty');
  var iTotalQty = document.getElementById('issueTotalQty');
  var iRate = document.getElementById('issueRate');
  var iPayable = document.getElementById('issuePayableText');
  var iMsg = document.getElementById('issueMsg');
  function syncIssue() {
    if (!iProduct) return;
    var paid = Math.max(0, parseFloat(iPaidQty ? iPaidQty.value : '0') || 0);
    var bonus = Math.max(0, parseFloat(iBonusQty ? iBonusQty.value : '0') || 0);
    var total = Math.round((paid + bonus) * 1000) / 1000;
    if (iTotalQty) iTotalQty.value = total;

    var opt = iProduct.selectedOptions ? iProduct.selectedOptions[0] : null;
    var avail = opt ? (parseFloat(opt.getAttribute('data-avail')) || 0) : 0;
    var rate = Math.max(0, parseFloat(iRate ? iRate.value : '0') || 0);
    var payable = Math.round(paid * rate * 100) / 100;
    if (iPayable) iPayable.value = 'Rs ' + payable.toFixed(2);

    if (iMsg) {
      if (opt && opt.value && total > avail + 0.0001) {
        iMsg.textContent = '⚠ <?= __('Warning: Total quantity exceeds available Main Warehouse stock (') ?>' + avail + ' <?= __('Packets') ?>).';
        iMsg.style.color = '#8f1d13';
      } else if (total > 0) {
        iMsg.textContent = '✓ <?= __('Total') ?> ' + total + ' <?= __('Packets') ?> (' + paid + ' <?= __('regular') ?> + ' + bonus + ' <?= __('bonus') ?>) · <?= __('Payable') ?>: Rs ' + payable.toFixed(2);
        iMsg.style.color = '#1d6530';
      } else {
        iMsg.textContent = '<?= __('Enter regular or bonus quantity in Packets.') ?>';
        iMsg.style.color = '';
      }
    }
  }
  if (iProduct) {
    iProduct.addEventListener('change', function () {
      var opt = this.selectedOptions ? this.selectedOptions[0] : null;
      if (opt && opt.value) {
        var defaultRate = parseFloat(opt.getAttribute('data-rate')) || 0;
        if (iRate) iRate.value = defaultRate.toFixed(2);
      }
      syncIssue();
    });
  }
  var iCustomer = document.getElementById('issueCustomer');
  var iArea = document.getElementById('issueArea');
  if (iCustomer && iArea) {
    iCustomer.addEventListener('change', function () {
      var opt = this.selectedOptions ? this.selectedOptions[0] : null;
      var area = opt ? (opt.getAttribute('data-area') || '') : '';
      if (!area) return;
      for (var j = 0; j < iArea.options.length; j++) {
        if (iArea.options[j].value.toLowerCase() === area.toLowerCase()) { iArea.value = iArea.options[j].value; return; }
      }
    });
  }
  [iPaidQty, iBonusQty, iRate].forEach(function (el) {
    if (el) { el.addEventListener('input', syncIssue); el.addEventListener('change', syncIssue); }
  });
  syncIssue();

  /* Money collection: choose customer, then one outstanding invoice; Cash + Bank = Total */
  var cash = document.getElementById('moneyCash');
  var bank = document.getElementById('moneyBank');
  var totalText = document.getElementById('moneyTotalText');
  var totalHidden = document.getElementById('moneyTotalHidden');
  var bankAccount = document.getElementById('moneyBankAccount');
  var bankRef = document.getElementById('moneyBankRef');
  var moneyMsg = document.getElementById('moneyMsg');
  var moneyCustomer = document.getElementById('moneyCustomer');
  var moneyInvoice = document.getElementById('moneyInvoice');
  var moneyInvInfo = document.getElementById('moneyInvInfo');

  function syncMoney() {
    var c = Math.round((parseFloat(cash ? cash.value : '0') || 0) * 100) / 100;
    var b = Math.round((parseFloat(bank ? bank.value : '0') || 0) * 100) / 100;
    var t = Math.round((c + b) * 100) / 100;
    if (totalText) totalText.value = 'Rs ' + t.toFixed(2);
    if (totalHidden) totalHidden.value = t.toFixed(2);
    if (bankRef && bankAccount) {
      bankRef.required = b > 0;
      bankAccount.required = b > 0;
    }
    var inv = moneyInvoice && moneyInvoice.selectedOptions ? moneyInvoice.selectedOptions[0] : null;
    var remaining = inv && inv.value ? (parseFloat(inv.getAttribute('data-remaining')) || 0) : 0;
    var status = inv && inv.value ? (inv.getAttribute('data-status') || '') : '';
    if (moneyInvInfo) {
      if (inv && inv.value) {
        moneyInvInfo.textContent = <?= json_encode(__('Invoice')) ?> + ': ' + inv.text + ' · ' + <?= json_encode(__('Remaining')) ?> + ': Rs ' + remaining.toFixed(2) + ' · ' + status;
        moneyInvInfo.style.color = '';
      } else {
        moneyInvInfo.textContent = <?= json_encode(__('Select a customer, then choose their unpaid or partially-paid invoice.')) ?>;
        moneyInvInfo.style.color = '';
      }
    }
    if (moneyMsg) {
      if (!inv || !inv.value) { moneyMsg.textContent = <?= json_encode(__('Select an unpaid or partially-paid invoice first.')) ?>; moneyMsg.style.color = '#8f1d13'; }
      else if (t <= 0) { moneyMsg.textContent = <?= json_encode(__('Enter a cash or bank amount to add a collection.')) ?>; moneyMsg.style.color = '#8f1d13'; }
      else if (t > remaining + 0.009) { moneyMsg.textContent = '⚠ ' + <?= json_encode(__('Amount exceeds the selected invoice balance of Rs')) ?> + ' ' + remaining.toFixed(2); moneyMsg.style.color = '#8f1d13'; }
      else { moneyMsg.textContent = '✓ ' + <?= json_encode(__('Total Collected')) ?> + ': Rs ' + t.toFixed(2) + ' · ' + <?= json_encode(__('Invoice balance after payment')) ?> + ': Rs ' + (remaining - t).toFixed(2); moneyMsg.style.color = '#1d6530'; }
    }
  }
  function syncMoneyInvoices() {
    if (!moneyInvoice) return;
    var cid = moneyCustomer ? moneyCustomer.value : '';
    var firstVisible = null;
    for (var i = 0; i < moneyInvoice.options.length; i++) {
      var o = moneyInvoice.options[i];
      if (!o.value) { o.hidden = false; o.style.display = ''; continue; }
      var ocid = o.getAttribute('data-customer-id') || '';
      var show = !cid || (ocid && ocid === cid);
      o.hidden = !show;
      o.style.display = show ? '' : 'none';
      if (show && !firstVisible) firstVisible = o;
    }
    var current = moneyInvoice.selectedOptions ? moneyInvoice.selectedOptions[0] : null;
    if (current && current.value && current.hidden) moneyInvoice.value = firstVisible ? firstVisible.value : '';
    syncMoney();
  }
  [cash, bank].forEach(function (el) { if (el) el.addEventListener('input', syncMoney); });
  if (moneyCustomer) moneyCustomer.addEventListener('change', syncMoneyInvoices);
  if (moneyInvoice) moneyInvoice.addEventListener('change', syncMoney);
  syncMoneyInvoices();

  /* Invoice-linked expenses */
  var xPaid = document.getElementById('accountExpensePaidFrom');
  var xAccountWrap = document.getElementById('accountExpenseAccountWrap');
  var xPaymentWrap = document.getElementById('accountExpensePaymentWrap');
  var xAccount = document.getElementById('accountExpenseAccount');
  var xInvoice = document.getElementById('accountExpenseInvoice');
  var xAmount = document.getElementById('accountExpenseAmount');
  var xMsg = document.getElementById('accountExpenseMsg');
  function syncExpense() {
    var fromCollection = xPaid && xPaid.value === 'collection';
    if (xAccountWrap) xAccountWrap.style.display = fromCollection ? 'none' : '';
    if (xPaymentWrap) xPaymentWrap.style.display = fromCollection ? 'none' : '';
    if (xAccount) xAccount.required = !fromCollection;
    var opt = xInvoice && xInvoice.selectedOptions ? xInvoice.selectedOptions[0] : null;
    var remaining = opt && opt.value ? (parseFloat(opt.getAttribute('data-remaining')) || 0) : 0;
    var amount = Math.max(0, parseFloat(xAmount ? xAmount.value : '0') || 0);
    if (xMsg) {
      if (!opt || !opt.value) { xMsg.textContent = <?= json_encode(__('Select an eligible invoice for this expense.')) ?>; xMsg.style.color = ''; }
      else if (amount > remaining + 0.009) { xMsg.textContent = '⚠ ' + <?= json_encode(__('Expense amount exceeds this invoice balance of Rs')) ?> + ' ' + remaining.toFixed(2); xMsg.style.color = '#8f1d13'; }
      else { xMsg.textContent = <?= json_encode(__('Remaining on this invoice')) ?> + ': Rs ' + Math.max(0, remaining - amount).toFixed(2) + ' · ' + <?= json_encode(__('Manager/Accountant entries wait for approval.')) ?>; xMsg.style.color = '#1d6530'; }
    }
  }
  if (xPaid) xPaid.addEventListener('change', syncExpense);
  if (xInvoice) xInvoice.addEventListener('change', syncExpense);
  if (xAmount) xAmount.addEventListener('input', syncExpense);
  syncExpense();

  var xFilter = document.getElementById('accountExpenseFilter');
  var xRows = document.querySelectorAll('#accountExpenseHistory tbody tr[data-invoice-id]');
  if (xFilter) {
    xFilter.addEventListener('change', function () {
      var wanted = this.value;
      xRows.forEach(function (tr) {
        tr.style.display = !wanted || tr.getAttribute('data-invoice-id') === wanted ? '' : 'none';
      });
    });
  }

  /* Goods return: products, rate and balance come only from the original invoice */
  var rInvoice = document.getElementById('accountRetInvoice');
  var rProduct = document.getElementById('accountRetProduct');
  var rQty = document.getElementById('accountRetQty');
  var rRate = document.getElementById('accountRetRate');
  var rValue = document.getElementById('accountRetValue');
  var rAvailable = document.getElementById('accountRetAvailable');
  var rCustomer = document.getElementById('accountRetCustomer');
  var rCond = document.getElementById('accountRetCondition');
  var rMsg = document.getElementById('accountRetMsg');

  function syncReturn() {
    if (!rProduct || !rRate || !rValue) return;
    var opt = rProduct.selectedOptions ? rProduct.selectedOptions[0] : null;
    var rate = opt && opt.value ? (parseFloat(opt.getAttribute('data-rate')) || 0) : 0;
    var avail = opt && opt.value ? (parseFloat(opt.getAttribute('data-avail')) || 0) : 0;
    if (rRate) rRate.value = 'Rs ' + rate.toFixed(2);
    if (rAvailable) rAvailable.value = avail.toFixed(3);
    if (rQty) rQty.max = avail > 0 ? avail.toFixed(3) : '';
    var qty = Math.max(0, parseFloat(rQty ? rQty.value : '0') || 0);
    var damaged = rCond && rCond.value === 'damaged';
    var value = damaged ? 0 : Math.round(qty * rate * 100) / 100;
    rValue.value = 'Rs ' + value.toFixed(2);
    if (rMsg) {
      if (!rInvoice || !rInvoice.value) { rMsg.textContent = <?= json_encode(__('Select the original Goods Issue invoice first.')) ?>; rMsg.style.color = ''; }
      else if (!opt || !opt.value) { rMsg.textContent = <?= json_encode(__('Select a product from the selected invoice.')) ?>; rMsg.style.color = ''; }
      else if (qty > avail + 0.0001) { rMsg.textContent = '⚠ ' + <?= json_encode(__('Return quantity exceeds the remaining returnable quantity')) ?> + ': ' + avail.toFixed(3); rMsg.style.color = '#8f1d13'; }
      else { rMsg.textContent = <?= json_encode(__('Rate is taken from the selected original invoice only. Partial returns are allowed.')) ?>; rMsg.style.color = '#1d6530'; }
    }
  }
  function syncReturnProducts() {
    if (!rProduct) return;
    var iid = rInvoice && rInvoice.value ? parseInt(rInvoice.value, 10) : 0;
    var invOpt = rInvoice && rInvoice.selectedOptions ? rInvoice.selectedOptions[0] : null;
    if (rCustomer) rCustomer.value = invOpt && invOpt.value ? (invOpt.getAttribute('data-customer') || '') : '';
    var first = null;
    for (var i = 0; i < rProduct.options.length; i++) {
      var o = rProduct.options[i];
      if (!o.value) { o.hidden = false; o.style.display = ''; continue; }
      var show = iid > 0 && parseInt(o.getAttribute('data-invoice-id') || '0', 10) === iid;
      o.hidden = !show;
      o.style.display = show ? '' : 'none';
      if (show && !first) first = o;
    }
    var current = rProduct.selectedOptions ? rProduct.selectedOptions[0] : null;
    if (current && current.value && current.hidden) rProduct.value = first ? first.value : '';
    syncReturn();
  }
  [rInvoice, rProduct, rQty, rCond].forEach(function (el) {
    if (el) { el.addEventListener('change', el === rInvoice ? syncReturnProducts : syncReturn); el.addEventListener('input', syncReturn); }
  });
  syncReturnProducts();
})();
</script>
