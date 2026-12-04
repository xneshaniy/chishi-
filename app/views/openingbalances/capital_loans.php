<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Capital, Loans and Liabilities')) ?></h3>
        <p class="help"><?= e(__('These values make up the owner\'s opening equity. The summary compares declared capital with net assets.')) ?></p>
    </div>
    <form method="post" action="<?= e(url('openingbalances/capital-loans')) ?>">
        <?= csrf_field() ?>
        <div class="panel-body">
            <div class="form-grid" style="margin-bottom:16px">
                <div>
                    <label class="f"><?= e(__('Opening Date')) ?></label>
                    <input class="f" type="date" name="opening_date" value="<?= e($openingDate) ?>" required>
                </div>
            </div>

            <div class="two-col">
                <div>
                    <h4><?= e(__('Owner Capital & Drawings')) ?></h4>
                    <div><label class="f"><?= e(__('Opening Capital')) ?></label>
                        <input class="f" type="number" step="0.01" min="0" name="capital_amount" value="<?= e($savedCapital ?: '0') ?>"></div>
                    <div><label class="f"><?= e(__('Owner Drawings')) ?></label>
                        <input class="f" type="number" step="0.01" min="0" name="drawings_amount" value="<?= e($savedDrawings ?: '0') ?>"></div>
                    <div><label class="f"><?= e(__('Description')) ?></label>
                        <input class="f" type="text" name="capital_description" placeholder="<?= e(__('Opening Capital')) ?>"></div>
                </div>
                <div>
                    <h4><?= e(__('Loans')) ?></h4>
                    <div><label class="f"><?= e(__('Loans Given (receivable)')) ?></label>
                        <input class="f" type="number" step="0.01" min="0" name="loans_given" value="0"></div>
                    <div><label class="f"><?= e(__('Loans Taken (payable)')) ?></label>
                        <input class="f" type="number" step="0.01" min="0" name="loans_taken" value="0"></div>
                </div>
            </div>

            <hr>
            <div class="two-col">
                <div>
                    <h4><?= e(__('Other Assets')) ?></h4>
                    <div><label class="f"><?= e(__('Description')) ?></label>
                        <input class="f" type="text" name="asset_description" placeholder="<?= e(__('e.g. Furniture, Vehicles')) ?>"></div>
                    <div><label class="f"><?= e(__('Amount')) ?></label>
                        <input class="f" type="number" step="0.01" min="0" name="asset_amount" value="0"></div>
                </div>
                <div>
                    <h4><?= e(__('Other Liabilities')) ?></h4>
                    <div><label class="f"><?= e(__('Description')) ?></label>
                        <input class="f" type="text" name="liability_description" placeholder="<?= e(__('e.g. Bills Payable')) ?>"></div>
                    <div><label class="f"><?= e(__('Amount')) ?></label>
                        <input class="f" type="number" step="0.01" min="0" name="liability_amount" value="0"></div>
                </div>
            </div>

            <?php if ($capitalEntries || $loanEntries || $assetEntries || $liabilityEntries): ?>
            <hr>
            <h4><?= e(__('Saved Entries for this Opening Date')) ?></h4>
            <div class="table-responsive">
                <table class="tbl">
                    <thead><tr><th><?= __('Category') ?></th><th><?= __('Description') ?></th><th class="num"><?= __('Amount') ?></th></tr></thead>
                    <tbody>
                    <?php foreach (array_merge($capitalEntries, $loanEntries, $assetEntries, $liabilityEntries) as $r): ?>
                        <tr>
                            <td><?= e(str_replace('_', ' ', (string)$r['category'])) ?></td>
                            <td><?= e($r['description']) ?></td>
                            <td class="num"><?= money((float)$r['amount'], false) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <div class="panel-footer">
            <button class="btn btn-primary" type="submit"><?= e(__('Save Capital, Loans & Liabilities')) ?></button>
            <a class="btn btn-outline" href="<?= e(url('openingbalances/summary', ['opening_date' => $openingDate])) ?>"><?= e(__('View Summary')) ?></a>
        </div>
    </form>
</div>
