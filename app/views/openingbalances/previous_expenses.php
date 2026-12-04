<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Previous Expenses')) ?></h3>
        <p class="help"><?= e(__('Record expenses from before go-live. These are saved with the opening date and are not posted to the journal automatically.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/previous-expenses')) ?>">
        <?= csrf_field() ?>
        <div class="panel-body">
            <div class="form-grid">
                <div>
                    <label class="f"><?= e(__('Opening Date')) ?></label>
                    <input class="f" type="date" name="opening_date" value="<?= e($openingDate) ?>" required>
                </div>
                <div>
                    <label class="f"><?= e(__('Expense Date')) ?></label>
                    <input class="f" type="date" name="exp_date" value="<?= e($openingDate) ?>">
                </div>
                <div>
                    <label class="f"><?= e(__('Category')) ?></label>
                    <input class="f" type="text" name="exp_category" list="expense-categories" placeholder="<?= e(__('e.g. Rent, Utilities')) ?>">
                    <datalist id="expense-categories">
                        <?php foreach ($expenseCategories as $c): ?><option value="<?= e($c['category']) ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="f"><?= e(__('Financial Year')) ?></label>
                    <input class="f" type="text" name="exp_financial_year" list="financial-years" placeholder="2025-2026">
                    <datalist id="financial-years">
                        <?php foreach ($financialYears as $y): ?><option value="<?= e($y['financial_year']) ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="f"><?= e(__('Amount')) ?></label>
                    <input class="f" type="number" step="0.01" min="0.01" name="exp_amount" required>
                </div>
                <div>
                    <label class="f"><?= e(__('Payment Source')) ?></label>
                    <select class="f" name="exp_payment_source" required>
                        <option value="cash"><?= e(__('Cash')) ?></option>
                        <option value="bank"><?= e(__('Bank')) ?></option>
                        <option value="owner-held"><?= e(__('Owner-held Cash')) ?></option>
                        <option value="credit"><?= e(__('Credit / Payable')) ?></option>
                    </select>
                </div>
                <div style="grid-column:1/-1">
                    <label class="f"><?= e(__('Description')) ?></label>
                    <input class="f" type="text" name="exp_description" placeholder="<?= e(__('Description')) ?>">
                </div>
            </div>

            <hr>
            <h4><?= e(__('Saved Previous Expenses')) ?></h4>
            <div class="table-responsive">
                <table class="tbl">
                    <thead><tr><th><?= __('Date') ?></th><th><?= __('Category') ?></th><th><?= __('Financial Year') ?></th><th><?= __('Payment Source') ?></th><th class="num"><?= __('Amount') ?></th><th><?= __('Description') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($saved as $r): ?>
                        <tr>
                            <td><?= e($r['expense_date']) ?></td>
                            <td><?= e($r['category']) ?></td>
                            <td><?= e($r['financial_year']) ?></td>
                            <td><?= e($r['payment_source']) ?></td>
                            <td class="num"><?= money((float)$r['amount'], false) ?></td>
                            <td><?= e($r['description'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$saved): ?><tr><td colspan="6" class="muted"><?= e(__('No previous expenses recorded yet.')) ?></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="panel-footer">
            <button class="btn btn-primary" type="submit"><?= e(__('Add Previous Expense')) ?></button>
            <a class="btn btn-outline" href="<?= e(url('openingbalances/summary', ['opening_date' => $openingDate])) ?>"><?= e(__('View Summary')) ?></a>
        </div>
    </form>
</div>
