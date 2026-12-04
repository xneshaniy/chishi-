<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Cash & Bank Opening Balances')) ?></h3>
        <p class="help"><?= e(__('Separate company cash/bank from funds held personally by the owner.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/cash-bank')) ?>">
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
                            <th><?= __('Account') ?></th>
                            <th class="num"><?= __('Opening Balance') ?></th>
                            <th><?= __('Balance Type') ?></th>
                            <th><?= __('Bank Name') ?></th>
                            <th><?= __('Account No') ?></th>
                            <th><?= __('Remarks') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($accounts as $a): $row = $saved[(int)$a['id']] ?? []; ?>
                        <tr>
                            <td><?= e($a['name']) ?></td>
                            <td><input class="f" style="width:120px" type="number" step="0.01" min="0"
                                       name="cb_balance_<?= (int)$a['id'] ?>" value="<?= e($row['opening_balance'] ?? '0') ?>"></td>
                            <td>
                                <?php $bt = $row['balance_type'] ?? ($a['type'] ?? 'cash'); ?>
                                <select class="f" name="cb_type_<?= (int)$a['id'] ?>">
                                    <?php foreach (['cash' => __('Cash'), 'bank' => __('Bank'), 'owner-held' => __('Owner-held Company Cash'), 'other' => __('Other')] as $k => $label): ?>
                                    <option value="<?= e($k) ?>" <?= $bt === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input class="f" style="width:150px" type="text" name="cb_bank_<?= (int)$a['id'] ?>"
                                       value="<?= e($a['bank_name'] ?? '') ?>" placeholder="<?= e(__('Bank Name')) ?>"></td>
                            <td><input class="f" style="width:130px" type="text" name="cb_account_<?= (int)$a['id'] ?>"
                                       value="<?= e($a['account_no'] ?? '') ?>" placeholder="<?= e(__('Account No')) ?>"></td>
                            <td><input class="f" style="width:200px" type="text" name="cb_remarks_<?= (int)$a['id'] ?>"
                                       value="<?= e($row['remarks'] ?? '') ?>" placeholder="<?= e(__('Remarks')) ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$accounts): ?>
                        <tr><td colspan="6" class="muted"><?= e(__('No cash/bank accounts found. Add accounts first.')) ?></td></tr>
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
