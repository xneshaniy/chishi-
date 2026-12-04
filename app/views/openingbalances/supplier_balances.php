<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Supplier Opening Balances')) ?></h3>
        <p class="help"><?= e(__('Outstanding Payable is a liability; Advance Paid is an asset.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/supplier-balances')) ?>">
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
                            <th><?= __('Supplier') ?></th>
                            <th class="num"><?= __('Prev. Purchase Balance') ?></th>
                            <th class="num"><?= __('Total Previous Payments') ?></th>
                            <th class="num"><?= __('Outstanding Payable') ?></th>
                            <th class="num"><?= __('Advance Paid') ?></th>
                            <th><?= __('Description') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($suppliers as $s): $row = $saved[(int)$s['id']] ?? []; ?>
                        <tr>
                            <td><?= e($s['name']) ?></td>
                            <td><input class="f" style="width:120px" type="number" step="0.01" min="0"
                                       name="sup_ppb_<?= (int)$s['id'] ?>" value="<?= e($row['previous_purchase_balance'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:120px" type="number" step="0.01" min="0"
                                       name="sup_tpp_<?= (int)$s['id'] ?>" value="<?= e($row['total_previous_payments'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:120px" type="number" step="0.01" min="0"
                                       name="sup_op_<?= (int)$s['id'] ?>" value="<?= e($row['outstanding_payable'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:110px" type="number" step="0.01" min="0"
                                       name="sup_ap_<?= (int)$s['id'] ?>" value="<?= e($row['advance_paid'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:200px" type="text" name="sup_remarks_<?= (int)$s['id'] ?>"
                                       value="<?= e($row['description'] ?? '') ?>" placeholder="<?= e(__('Description')) ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$suppliers): ?>
                        <tr><td colspan="6" class="muted"><?= e(__('No suppliers found.')) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="panel-footer">
            <button class="btn btn-primary" type="submit"><?= e(__('Save Opening Balances')) ?></button>
            <a class="btn btn-outline" href="<?= e(url('openingbalances/summary', ['opening_date' => $openingDate])) ?>"><?= e(__('View Summary')) ?></a>
        </div>
    </form>
</div>
