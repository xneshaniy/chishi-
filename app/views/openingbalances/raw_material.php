<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Raw Material Opening Stock')) ?></h3>
        <p class="help"><?= e(__('Enter the stock held on the opening date. Re-saving the same date replaces that date\'s opening rows only.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/raw-material')) ?>">
        <?= csrf_field() ?>
        <div class="panel-body">
            <div class="form-grid" style="margin-bottom:16px">
                <div>
                    <label class="f"><?= e(__('Opening Date')) ?></label>
                    <input class="f" type="date" name="opening_date" value="<?= e($openingDate) ?>" required>
                </div>
            </div>

            <div class="table-responsive">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th><?= __('Material') ?></th>
                            <th class="num"><?= __('Opening Qty (KG)') ?></th>
                            <th class="num"><?= __('Unit Cost') ?></th>
                            <th class="num"><?= __('Total Value') ?></th>
                            <th><?= __('Warehouse') ?></th>
                            <th><?= __('Remarks') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($materials as $m): $row = $saved[(int)$m['id']] ?? []; ?>
                        <tr>
                            <td><?= e($m['name']) ?></td>
                            <td><input class="f js-qty" style="width:120px" type="number" step="0.001" min="0"
                                       name="raw_qty_<?= (int)$m['id'] ?>" value="<?= e($row['opening_quantity'] ?? '0') ?>"></td>
                            <td><input class="f js-cost" style="width:110px" type="number" step="0.01" min="0"
                                       name="raw_unit_cost_<?= (int)$m['id'] ?>" value="<?= e($row['unit_cost'] ?? '0') ?>"></td>
                            <td><input class="f js-total" style="width:120px" type="text" readonly
                                       value="<?= number_format((float)($row['total_value'] ?? 0), 2, '.', '') ?>"></td>
                            <td>
                                <select class="f" name="raw_warehouse_<?= (int)$m['id'] ?>">
                                    <option value="">—</option>
                                    <?php foreach ($warehouses as $w): ?>
                                    <option value="<?= (int)$w['id'] ?>" <?= ((int)($row['warehouse_id'] ?? 0) === (int)$w['id']) ? 'selected' : '' ?>><?= e($w['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input class="f" style="width:200px" type="text" name="raw_material_<?= (int)$m['id'] ?>"
                                       value="<?= e($row['remarks'] ?? '') ?>" placeholder="<?= e(__('Remarks')) ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$materials): ?>
                        <tr><td colspan="6" class="muted"><?= e(__('No raw materials found. Add raw material products first.')) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="panel-footer">
            <button class="btn btn-primary" type="submit"><?= e(__('Save Opening Stocks')) ?></button>
            <a class="btn btn-outline" href="<?= e(url('openingbalances/summary', ['opening_date' => $openingDate])) ?>"><?= e(__('View Summary')) ?></a>
        </div>
    </form>
</div>
<script>
document.querySelectorAll('tr').forEach(function (tr) {
    var q = tr.querySelector('.js-qty'), c = tr.querySelector('.js-cost'), t = tr.querySelector('.js-total');
    if (!q || !c || !t) return;
    function calc() { t.value = ((parseFloat(q.value) || 0) * (parseFloat(c.value) || 0)).toFixed(2); }
    q.addEventListener('input', calc); c.addEventListener('input', calc);
});
</script>
