<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Employee & Labour Opening Balances')) ?></h3>
        <p class="help"><?= e(__('Outstanding Advance is an asset; previous unpaid salary is a liability.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/employee-balances')) ?>">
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
                            <th><?= __('Employee') ?></th>
                            <th class="num"><?= __('Prev. Advance') ?></th>
                            <th class="num"><?= __('Adv. Already Rec.') ?></th>
                            <th class="num"><?= __('Outstanding Adv.') ?></th>
                            <th class="num"><?= __('Prev. Unpaid Salary') ?></th>
                            <th class="num"><?= __('Other Outstanding') ?></th>
                            <th><?= __('Remarks') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $e): $row = $saved[(int)$e['id']] ?? []; ?>
                        <tr>
                            <td><?= e($e['name']) ?></td>
                            <td><input class="f" style="width:110px" type="number" step="0.01" min="0"
                                       name="emp_pa_<?= (int)$e['id'] ?>" value="<?= e($row['previous_advance'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:110px" type="number" step="0.01" min="0"
                                       name="emp_aar_<?= (int)$e['id'] ?>" value="<?= e($row['advance_already_recovered'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:110px" type="number" step="0.01" min="0"
                                       name="emp_oa_<?= (int)$e['id'] ?>" value="<?= e($row['outstanding_advance'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:110px" type="number" step="0.01" min="0"
                                       name="emp_pus_<?= (int)$e['id'] ?>" value="<?= e($row['previous_unpaid_salary'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:110px" type="number" step="0.01" min="0"
                                       name="emp_ooa_<?= (int)$e['id'] ?>" value="<?= e($row['other_outstanding_amounts'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:180px" type="text" name="emp_remarks_<?= (int)$e['id'] ?>"
                                       value="<?= e($row['remarks'] ?? '') ?>" placeholder="<?= e(__('Remarks')) ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$employees): ?>
                        <tr><td colspan="7" class="muted"><?= e(__('No employees found.')) ?></td></tr>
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
