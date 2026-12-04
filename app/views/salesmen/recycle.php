<?php $title = __('Recycle / Kata Stock —') . e($sm['name']); $tab = 'recycle'; require __DIR__ . '/../partials/sm_tabs.php'; ?>
<div class="stat-strip" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:12px">
  <div class="stat-chip"><div class="sc-lbl"><?= __('Returned Qty') ?></div><div class="sc-val"><?= qty($totals['returned_qty']) ?></div><div class="sc-sub"><?= __('all return lines') ?></div></div>
  <div class="stat-chip"><div class="sc-lbl"><?= __('Recycled Qty') ?></div><div class="sc-val" style="color:#0a4d29"><?= qty($totals['recycled_qty']) ?></div><div class="sc-sub"><?= __('added back to stock') ?></div></div>
  <div class="stat-chip" style="border-color:#bfe3cd"><div class="sc-lbl"><?= __('Available to Recycle') ?></div><div class="sc-val"><?= qty($totals['remaining_qty']) ?></div><div class="sc-sub"><?= __('damaged returns pending') ?></div></div>
</div>

<div class="panel">
  <h2><?= __('Recycle Returned Goods') ?> — <?= e($sm['name']) ?></h2>
  <p class="help"><?= __('Recycle selected quantity into the same product stock.') ?> <?= __('Good returns are already in saleable stock, so only damaged lines can be recycled.') ?></p>
  <?php if (!$lines): ?>
    <p class="muted"><?= __('No returned goods available to recycle.') ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="tbl" id="recycleLines">
    <thead><tr>
      <th><?= __('Date') ?></th><th><?= __('Return No') ?></th><th><?= __('Product') ?></th>
      <th><?= __('Condition') ?></th><th class="num"><?= __('Returned Qty') ?></th>
      <th class="num"><?= __('Recycled Qty') ?></th><th class="num"><?= __('Remaining') ?></th>
      <th class="num"><?= __('Qty to Recycle') ?></th><th><?= __('Action') ?></th>
    </tr></thead>
    <tbody>
      <?php foreach ($lines as $ln): ?>
      <tr>
        <td><?= date_display($ln['return_date']) ?></td>
        <td class="mono"><?= e($ln['return_no']) ?></td>
        <td><?= e($ln['sku'] . ' — ' . $ln['name']) ?></td>
        <td><?= e(ucfirst(str_replace('_', ' ', (string)$ln['return_condition']))) ?></td>
        <td class="num"><?= qty($ln['returned_qty']) ?></td>
        <td class="num"><?= qty($ln['recycled_qty']) ?></td>
        <td class="num"><?= qty($ln['remaining_qty']) ?></td>
        <td class="num">
          <?php if ((float)$ln['remaining_qty'] > 0): ?>
          <form id="recycleForm<?= (int)$ln['item_id'] ?>" method="post" action="<?= e(url('salesmen/' . (int)$id . '/recycle')) ?>" style="display:flex;justify-content:flex-end;gap:6px;align-items:center">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= (int)$ln['item_id'] ?>">
            <input class="f" style="width:86px" type="number" step="0.001" min="0.001" max="<?= qty($ln['remaining_qty']) ?>" name="qty" value="<?= qty($ln['remaining_qty']) ?>" required>
          </form>
          <?php else: ?>—<?php endif; ?>
        </td>
        <td>
          <?php if ((float)$ln['remaining_qty'] > 0): ?>
          <button class="btn btn-primary btn-sm" type="submit" form="recycleForm<?= (int)$ln['item_id'] ?>"><?= __('Recycle') ?></button>
          <?php elseif ($ln['return_condition'] === 'damaged'): ?>
          <span class="badge badge-ok"><?= __('Fully Recycled') ?></span>
          <?php else: ?>
          <span class="muted"><?= __('Already in saleable stock') ?></span>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php if ($history): ?>
<div class="panel" style="margin-top:14px">
  <h2><?= __('Recycle History') ?></h2>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th><?= __('Date') ?></th><th><?= __('Return No') ?></th><th><?= __('Product') ?></th><th class="num"><?= __('Qty') ?></th><th class="num"><?= __('Value') ?></th><th><?= __('Recycled By') ?></th><th><?= __('Notes') ?></th></tr></thead>
    <tbody>
      <?php foreach ($history as $h): ?>
      <tr>
        <td><?= date_display(substr((string)$h['created_at'], 0, 10)) ?></td>
        <td class="mono"><?= e($h['return_no']) ?></td>
        <td><?= e($h['sku'] . ' — ' . $h['name']) ?></td>
        <td class="num"><?= qty($h['qty']) ?></td>
        <td class="num"><?= money($h['total_cost']) ?></td>
        <td><?= e($h['recycled_by'] ?: '—') ?></td>
        <td><?= e($h['notes'] ?: '—') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
