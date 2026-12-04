<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Finished Goods Opening Stock')) ?></h3>
        <p class="help"><?= e(__('Conversion: 1 Bundle = 10 Packets. Cost is entered per bundle.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/finished-goods')) ?>">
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
                            <th><?= __('Product') ?></th>
                            <th class="num"><?= __('Opening Bundles') ?></th>
                            <th class="num"><?= __('Opening Packets') ?></th>
                            <th class="num"><?= __('Cost per Bundle') ?></th>
                            <th class="num"><?= __('Total Stock Value') ?></th>
                            <th><?= __('Warehouse') ?></th>
                            <th><?= __('Remarks') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $p): $row = $saved[(int)$p['id']] ?? []; ?>
                        <tr>
                            <td><?= e($p['name']) ?></td>
                            <td><input class="f js-bundles" style="width:100px" type="number" step="0.001" min="0"
                                       name="fg_bundles_<?= (int)$p['id'] ?>" value="<?= e($row['opening_bundles'] ?? '0') ?>"></td>
                            <td><input class="f js-packets" style="width:100px" type="number" step="0.001" min="0"
                                       name="fg_packets_<?= (int)$p['id'] ?>" value="<?= e($row['opening_packets'] ?? '0') ?>"></td>
                            <td><input class="f js-cost" style="width:110px" type="number" step="0.01" min="0"
                                       name="fg_cost_<?= (int)$p['id'] ?>" value="<?= e($row['cost_per_bundle'] ?? '0') ?>"></td>
                            <td><input class="f js-total" style="width:120px" type="text" readonly
                                       value="<?= number_format((float)($row['total_stock_value'] ?? 0), 2, '.', '') ?>"></td>
                            <td>
                                <select class="f" name="fg_warehouse_<?= (int)$p['id'] ?>">
                                    <option value="">—</option>
                                    <?php foreach ($warehouses as $w): ?>
                                    <option value="<?= (int)$w['id'] ?>" <?= ((int)($row['warehouse_id'] ?? 0) === (int)$w['id']) ? 'selected' : '' ?>><?= e($w['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input class="f" style="width:200px" type="text" name="fg_<?= (int)$p['id'] ?>"
                                       value="<?= e($row['remarks'] ?? '') ?>" placeholder="<?= e(__('Remarks')) ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$products): ?>
                        <tr><td colspan="7" class="muted"><?= e(__('No finished goods found. Add finished products first.')) ?></td></tr>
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
    var b = tr.querySelector('.js-bundles'), p = tr.querySelector('.js-packets'),
        c = tr.querySelector('.js-cost'), t = tr.querySelector('.js-total');
    if (!b || !c || !t) return;
    function calc() {
        var packets = ((parseFloat(b.value) || 0) * 10) + (parseFloat(p.value) || 0);
        t.value = (packets * (parseFloat(c.value) || 0) / 10).toFixed(2);
    }
    b.addEventListener('input', calc); p.addEventListener('input', calc); c.addEventListener('input', calc);
});
</script>
