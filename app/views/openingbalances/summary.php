<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Opening Balance Summary')) ?></h3>
        <p class="help"><?= e(__('Reconciliation compares the declared owner capital with net assets (assets minus liabilities). It never inserts balancing figures.')) ?></p>
    </div>
    <div class="panel-body">
        <form method="get" action="<?= e(url('openingbalances/summary')) ?>" class="form-grid" style="margin-bottom:16px">
            <input type="hidden" name="r" value="openingbalances/summary">
            <div>
                <label class="f"><?= e(__('Opening Date')) ?></label>
                <input class="f" type="date" name="opening_date" value="<?= e($openingDate) ?>" onchange="this.form.submit()">
            </div>
            <div style="align-self:end"><button class="btn btn-outline" type="submit"><?= e(__('View')) ?></button></div>
        </form>

        <div class="two-col">
            <div class="card green">
                <div class="lbl"><?= e(__('Total Assets')) ?></div>
                <div class="val"><?= money($totalAssets, false) ?></div>
            </div>
            <div class="card red">
                <div class="lbl"><?= e(__('Total Liabilities')) ?></div>
                <div class="val"><?= money($totalLiabilities, false) ?></div>
            </div>
        </div>

        <div class="two-col">
            <div class="card amber">
                <div class="lbl"><?= e(__('Declared Opening Capital / Equity')) ?></div>
                <div class="val"><?= money($openingCapitalEquity, false) ?></div>
            </div>
            <div class="card <?= $reconciled ? 'green' : 'red' ?>">
                <div class="lbl"><?= e(__('Difference (Net Assets - Declared Equity)')) ?></div>
                <div class="val"><?= money($difference, false) ?></div>
            </div>
        </div>

        <p>
            <strong><?= e(__('Net Assets')) ?>:</strong> <?= money($netAssets, false) ?>
            &nbsp;·&nbsp;
            <strong><?= e(__('Status')) ?>:</strong>
            <?php if ($reconciled): ?>
                <span class="badge bg-success"><?= e(__('Balanced')) ?></span>
            <?php else: ?>
                <span class="badge bg-danger"><?= e(__('Difference needs correction')) ?></span>
            <?php endif; ?>
        </p>

        <hr>
        <div class="two-col">
            <div>
                <h4><?= e(__('Assets')) ?></h4>
                <p><?= e(__('Raw Material Value')) ?>: <?= money($rawMaterialValue, false) ?></p>
                <p><?= e(__('Finished Goods Value')) ?>: <?= money($finishedGoodsValue, false) ?></p>
                <p><?= e(__('Cash')) ?>: <?= money($totalCash, false) ?></p>
                <p><?= e(__('Bank Balance')) ?>: <?= money($totalBank, false) ?></p>
                <p><?= e(__('Owner-held Company Funds')) ?>: <?= money($ownerHeld, false) ?></p>
                <p><?= e(__('Salesman Stock Value')) ?>: <?= money($totalSalesmanStock, false) ?>
                    <span class="muted">(<?= e(rtrim(rtrim(number_format($salesmanStockQty, 3, '.', ''), '0'), '.')) ?> <?= e(__('bundles/packets held')) ?>)</span></p>
                <p><?= e(__('Salesman Receivables')) ?>: <?= money($totalSalesmanReceivables, false) ?></p>
                <p><?= e(__('Supplier Advances')) ?>: <?= money($totalSupplierAdvances, false) ?></p>
                <p><?= e(__('Employee Advances')) ?>: <?= money($totalEmployeeAdvances, false) ?></p>
                <p><?= e(__('Loans Receivable')) ?>: <?= money($totalLoansReceivable, false) ?></p>
                <p><?= e(__('Other Assets')) ?>: <?= money($otherAssets, false) ?></p>
                <p><strong><?= e(__('Total Assets Calculated')) ?>: <?= money($totalAssetsCalculated, false) ?></strong></p>
            </div>
            <div>
                <h4><?= e(__('Liabilities & Equity')) ?></h4>
                <p><?= e(__('Supplier Payables')) ?>: <?= money($totalSupplierPayables, false) ?></p>
                <p><?= e(__('Unpaid Salaries')) ?>: <?= money($totalUnpaidSalaries, false) ?></p>
                <p><?= e(__('Loans Payable')) ?>: <?= money($totalLoansPayable, false) ?></p>
                <p><?= e(__('Other Liabilities')) ?>: <?= money($otherLiabilities, false) ?></p>
                <p><strong><?= e(__('Total Liabilities Calculated')) ?>: <?= money($totalLiabilitiesCalculated, false) ?></strong></p>
                <hr>
                <p><?= e(__('Opening Capital')) ?>: <?= money($openingCapitalEquity, false) ?></p>
                <p><strong><?= e(__('Difference')) ?>: <?= money($difference, false) ?></strong></p>
            </div>
        </div>

        <?php if (!$reconciled): ?>
        <div class="alert alert-warning" style="margin-top:12px">
            <?= e(__('Assets minus liabilities do not match the declared capital. Enter the real missing figure in the relevant section; do not force a balancing entry.')) ?>
        </div>
        <?php endif; ?>
    </div>
    <div class="panel-footer">
        <form method="post" action="<?= e(url('openingbalances/summary')) ?>" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="opening_date" value="<?= e($openingDate) ?>">
            <button class="btn btn-primary" type="submit"><?= e(__('Save Summary Snapshot')) ?></button>
        </form>
        <a class="btn btn-primary" href="<?= e(url('openingbalances/preview', ['opening_date' => $openingDate])) ?>"><?= e(__('Preview & Post Opening Balances')) ?></a>
        <a class="btn btn-outline" href="<?= e(url('openingbalances/raw-material', ['opening_date' => $openingDate])) ?>"><?= e(__('Raw Material')) ?></a>
        <a class="btn btn-outline" href="<?= e(url('openingbalances/finished-goods', ['opening_date' => $openingDate])) ?>"><?= e(__('Finished Goods')) ?></a>
        <a class="btn btn-outline" href="<?= e(url('openingbalances/capital-loans', ['opening_date' => $openingDate])) ?>"><?= e(__('Capital & Loans')) ?></a>
    </div>
</div>
