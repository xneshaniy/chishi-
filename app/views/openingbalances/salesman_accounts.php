<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Salesman Opening Accounts')) ?></h3>
        <p class="help"><?= e(__('Formula: Outstanding = Previous Outstanding + Previous Expenses - Cash Received - Bank Received + Other Adjustments.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/salesman-accounts')) ?>">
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
                            <th><?= __('Salesman') ?></th>
                            <th class="num"><?= __('Opening Stock Issued') ?></th>
                            <th class="num"><?= __('Stock Currently Held') ?></th>
                            <th class="num"><?= __('Stock Already Sold') ?></th>
                            <th class="num"><?= __('Prev. Sales Amount') ?></th>
                            <th class="num"><?= __('Cash Received') ?></th>
                            <th class="num"><?= __('Bank Received') ?></th>
                            <th class="num"><?= __('Prev. Outstanding') ?></th>
                            <th class="num"><?= __('Good Returns') ?></th>
                            <th class="num"><?= __('Damaged Returns') ?></th>
                            <th class="num"><?= __('Prev. Expenses') ?></th>
                            <th class="num"><?= __('Other Adj.') ?></th>
                            <th class="num"><?= __('Final Outstanding') ?></th>
                            <th><?= __('Remarks') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salesmen as $s): $row = $saved[(int)$s['id']] ?? [] ?>
                        <tr>
                            <td><?= e($s['name']) ?></td>
                            <?php
                            $fields = [
                                'sm_osi' => 'opening_stock_issued', 'sm_sch' => 'stock_currently_held',
                                'sm_sas' => 'stock_already_sold', 'sm_psa' => 'previous_sales_amount',
                                'sm_cr' => 'cash_received', 'sm_br' => 'bank_received',
                                'sm_por' => 'previous_outstanding_receivable', 'sm_gr' => 'good_returns',
                                'sm_dr' => 'damaged_returns', 'sm_pe' => 'previous_expenses',
                                'sm_oa' => 'other_adjustments',
                            ];
                            foreach ($fields as $input => $col): ?>
                            <td><input class="f" style="width:100px" type="number" step="0.001" min="0"
                                       name="<?= e($input) ?>_<?= (int)$s['id'] ?>" value="<?= e($row[$col] ?? '0') ?>"></td>
                            <?php endforeach; ?>
                            <td><input class="f" style="width:110px" type="number" step="0.01" readonly
                                       value="<?= e($row['final_outstanding_balance'] ?? '0') ?>"></td>
                            <td><input class="f" style="width:180px" type="text" name="sm_remarks_<?= (int)$s['id'] ?>"
                                       value="<?= e($row['remarks'] ?? '') ?>" placeholder="<?= e(__('Remarks')) ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$salesmen): ?>
                        <tr><td colspan="14" class="muted"><?= e(__('No salesmen found.')) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="panel-footer">
            <button class="btn btn-primary" type="submit"><?= e(__('Save Opening Accounts')) ?></button>
            <a class="btn btn-outline" href="<?= e(url('openingbalances/summary', ['opening_date' => $openingDate])) ?>"><?= e(__('View Summary')) ?></a>
        </div>
    </form>
</div>
