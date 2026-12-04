<?php
/**
 * Top-level tabs inside the Sales & Distribution section:
 * Salesman | Customers | Goods Issue Invoices | Money Collection | Recovery | Salesman Expenses | Goods Return
 */
$secTab = $secTab ?? 'salesmen';
?>
<nav class="tabs-bar" style="margin-bottom:12px" aria-label="<?= e(__('Sales & Distribution')) ?>">
  <a href="<?= e(url('salesmen')) ?>" class="<?= $secTab === 'salesmen' ? 'on' : '' ?>"><?= __('Salesman') ?></a>
  <?php if (Auth::can('customers.view')): ?>
    <a href="<?= e(url('customers')) ?>" class="<?= $secTab === 'customers' ? 'on' : '' ?>"><?= __('Customers') ?></a>
  <?php endif; ?>
  <?php if (Auth::can('salesmen.view')): ?>
    <a href="<?= e(url('salesmen/goods-issues')) ?>" class="<?= $secTab === 'goods_issues' ? 'on' : '' ?>"><?= __('Goods Issue Invoices') ?></a>
    <a href="<?= e(url('salesmen/money-collection')) ?>" class="<?= $secTab === 'money_collection' ? 'on' : '' ?>"><?= __('Money Collection') ?></a>
    <a href="<?= e(url('salesmen/recovery')) ?>" class="<?= $secTab === 'recovery' ? 'on' : '' ?>"><?= __('Recovery') ?></a>
    <a href="<?= e(url('salesmen/expenses')) ?>" class="<?= $secTab === 'expenses' ? 'on' : '' ?>"><?= __('Salesman Expenses') ?></a>
    <a href="<?= e(url('salesmen/returns')) ?>" class="<?= $secTab === 'returns' ? 'on' : '' ?>"><?= __('Goods Return') ?></a>
    <a href="<?= e(url('salesmen/collections')) ?>" class="<?= $secTab === 'collections' ? 'on' : '' ?>"><?= __('Collection / Payments') ?></a>
  <?php endif; ?>
</nav>
