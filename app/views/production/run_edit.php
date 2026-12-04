<?php $title = __('Edit Daily Production'); ?>
<style>
.prod-edit-form{padding:0;overflow:hidden}
.prod-edit-body{padding:18px 20px}
.prod-hero{padding:16px 20px;background:linear-gradient(135deg,var(--brand-dark),var(--brand-light));color:#fff;border-radius:14px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
.prod-hero h2{margin:0;font-size:20px;font-weight:800}
.prod-hero p{margin:4px 0 0;font-size:12px;color:#cfe6d4}
.prod-sec{border:1px solid var(--line);border-radius:12px;padding:16px;margin-top:16px;background:#fff}
.prod-sec.blue{border-color:#bae6fd;background:#f8fcff}
.prod-sec.gray{border-color:#e1e8e2;background:#fafcfb}
.prod-sec-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.prod-sec-head h3{margin:0;font-size:15px;font-weight:800}
.prod-sec-head small{font-size:11.5px;color:var(--muted)}
.prod-savebar{margin-top:18px;padding-top:16px;border-top:1px solid var(--line);display:flex;gap:12px;align-items:center;flex-wrap:wrap}
@media(max-width:900px){.prod-edit-body{padding:14px}.prod-savebar .btn{flex:1}}
</style>

<div class="prod-hero no-print">
  <div>
    <h2>✎ <?= __('Edit Daily Production') ?></h2>
    <p><?= e($run['run_no']) ?> · <?= __('Change quantities or notes — stock differences are adjusted automatically.') ?></p>
  </div>
  <a class="btn btn-outline btn-sm" href="<?= e(url('production/run')) ?>">← <?= __('Back to Daily Entry') ?></a>
</div>

<form method="post" action="<?= e(url('production/runs/' . (int)$run['id'] . '/edit/post')) ?>" class="panel prod-edit-form" id="editRunForm">
  <?= csrf_field() ?>
  <div class="prod-edit-body">
    <div class="form-grid" style="align-items:start;grid-template-columns:200px 1fr">
      <div>
        <label class="f"><?= __('Production Date') ?> <span class="req">*</span></label>
        <input class="f" type="date" name="date" value="<?= e($run['date']) ?>" required>
      </div>
      <div>
        <label class="f"><?= __('Notes (optional)') ?></label>
        <input class="f" name="notes" value="<?= e($run['notes'] ?? '') ?>">
      </div>
    </div>

    <div class="prod-sec blue">
      <div class="prod-sec-head">
        <h3>📦 <?= __('Finished Goods to Produce') ?></h3>
        <small><?= __('Edit quantities below — increased quantity adds stock, reduced quantity removes stock.') ?></small>
      </div>
      <div class="table-wrap" style="margin:0">
        <table class="data-table" style="margin:0;background:#fff">
          <thead>
            <tr>
              <th><?= __('Finished Product') ?></th>
              <th style="width:130px;text-align:right"><?= __('Quantity (Packets)') ?> <span class="req">*</span></th>
              <th style="width:140px"><?= __('Batch Number') ?></th>
              <th><?= __('Line Note') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
              <td>
                <input type="hidden" name="items[id][]" value="<?= (int)$item['id'] ?>">
                <strong><?= e($item['product_name']) ?></strong>
                <div class="muted" style="font-size:11px"><?= e($item['sku']) ?></div>
              </td>
              <td><input class="f" style="text-align:right;font-weight:800" type="number" step="0.001" min="0.001"
                         name="items[qty][]" value="<?= number_format((float)$item['qty'], 3, '.', '') ?>" required></td>
              <td><input class="f" name="items[batch_no][]" value="<?= e($item['batch_no'] ?? '') ?>"></td>
              <td><input class="f" name="items[line_notes][]" value="<?= e($item['line_notes'] ?? '') ?>"></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($rmItems): ?>
    <div class="prod-sec gray">
      <div class="prod-sec-head"><h3>⚡ <?= __('Raw Material Consumption / Auto-Deduct') ?></h3></div>
      <div class="table-wrap" style="margin:0">
        <table class="data-table" style="margin:0;background:#fff">
          <thead><tr><th><?= __('Raw Material') ?></th><th style="text-align:right"><?= __('Quantity (KG)') ?></th><th><?= __('Warehouse') ?></th><th><?= __('Note') ?></th></tr></thead>
          <tbody>
            <?php foreach ($rmItems as $rm): ?>
            <tr>
              <td><?= e($rm['product_name']) ?> <span class="muted" style="font-size:11px"><?= e($rm['sku']) ?></span></td>
              <td style="text-align:right;font-weight:700"><?= number_format((float)$rm['qty_kg'], 3) ?></td>
              <td><?= e($rm['warehouse_name'] ?? '—') ?></td>
              <td class="muted"><?= e($rm['note'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="muted" style="font-size:11px;margin:10px 0 0"><?= __('Raw material quantities are not changed here. Reverse the entry to restore raw material stock.') ?></p>
    </div>
    <?php endif; ?>

    <div class="prod-savebar">
      <button class="btn btn-primary btn-xl" type="submit" style="font-size:16px;padding:12px 28px">💾 <?= __('Save Changes') ?></button>
      <a class="btn btn-outline" href="<?= e(url('production/run')) ?>"><?= __('Cancel') ?></a>
    </div>
  </div>
</form>
