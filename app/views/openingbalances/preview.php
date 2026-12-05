<div class="panel">
    <div class="panel-heading">
        <h3 class="panel-title"><?= e(__('Preview Opening Balance Posting')) ?></h3>
        <p class="help"><?= e(__('Review every row, its destination ledger and the reconciliation difference before the Owner confirms posting. Nothing is written to any ledger until you press Post.')) ?></p>
    </div>
    <div class="panel-body">
        <form method="get" action="<?= e(url('openingbalances/preview')) ?>" class="form-grid" style="margin-bottom:16px">
            <input type="hidden" name="r" value="openingbalances/preview">
            <div>
                <label class="f"><?= e(__('Opening Date')) ?></label>
                <input class="f" type="date" name="opening_date" value="<?= e($openingDate) ?>" onchange="this.form.submit()">
            </div>
            <div style="align-self:end"><button class="btn btn-outline" type="submit"><?= e(__('View')) ?></button></div>
        </form>

        <p>
            <strong><?= e(__('Status')) ?>:</strong>
            <?php $st = $plan['status']; $stt = $st['status'] ?? 'draft'; ?>
            <?php if ($stt === 'posted'): ?>
                <span class="badge bg-success"><?= e(__('Posted')) ?></span>
                <?php if (!empty($st['posting_ref'])): ?>
                    <code><?= e($st['posting_ref']) ?></code>
                <?php endif; ?>
                <?php if (!empty($st['journal_entry_id'])): ?>
                    <?= e(__('Journal')) ?> #<?= (int)$st['journal_entry_id'] ?>
                <?php endif; ?>
                <?php if (!empty($st['posted_by_name'])): ?>
                    · <?= e(__('By')) ?> <?= e($st['posted_by_name']) ?>
                <?php endif; ?>
                <span class="muted"><?= e($st['posted_at'] ?? '') ?></span>
            <?php elseif ($stt === 'reversed'): ?>
                <span class="badge bg-danger"><?= e(__('Reversed')) ?></span>
                <?php if (!empty($st['reversal_entry_id'])): ?>
                    <?= e(__('Reversal Journal')) ?> #<?= (int)$st['reversal_entry_id'] ?>
                <?php endif; ?>
                <?php if (!empty($st['reversed_by_name'])): ?>
                    · <?= e(__('By')) ?> <?= e($st['reversed_by_name']) ?>
                <?php endif; ?>
                <span class="muted"><?= e($st['reversed_at'] ?? '') ?> — <?= e($st['reversal_reason'] ?? '') ?></span>
            <?php else: ?>
                <span class="badge bg-warning"><?= e(__('Not posted yet')) ?></span>
            <?php endif; ?>
        </p>

        <?php foreach ($plan['errors'] as $err): ?>
            <div class="alert alert-danger"><?= e($err) ?></div>
        <?php endforeach; ?>
        <?php foreach (($plan['reconcile'] ?? []) as $err): ?>
            <div class="alert alert-warning"><?= e($err) ?></div>
        <?php endforeach; ?>
        <?php foreach ($plan['warnings'] as $w): ?>
            <div class="alert alert-info"><?= e($w) ?></div>
        <?php endforeach; ?>

        <div class="two-col">
            <div class="card green">
                <div class="lbl"><?= e(__('Total Assets')) ?></div>
                <div class="val"><?= money($plan['totals']['assets'], false) ?></div>
            </div>
            <div class="card red">
                <div class="lbl"><?= e(__('Total Liabilities')) ?></div>
                <div class="val"><?= money($plan['totals']['liabilities'], false) ?></div>
            </div>
        </div>
        <div class="two-col">
            <div class="card amber">
                <div class="lbl"><?= e(__('Total Owner Equity')) ?> <span class="muted">(<?= e(__('capital')) ?> − <?= e(__('drawings')) ?>)</span></div>
                <div class="val"><?= money($plan['totals']['equity'], false) ?></div>
            </div>
            <div class="card <?= abs($plan['totals']['difference']) < 0.01 ? 'green' : 'red' ?>">
                <div class="lbl"><?= e(__('Unreconciled Difference')) ?></div>
                <div class="val"><?= money($plan['totals']['difference'], false) ?></div>
            </div>
        </div>

        <div class="table-wrap">
            <table class="tbl">
                <thead>
                <tr>
                    <th><?= e(__('Opening category')) ?></th>
                    <th><?= e(__('Opening Date')) ?></th>
                    <th><?= e(__('Account / Product / Person')) ?></th>
                    <th class="num"><?= e(__('Quantity & Unit')) ?></th>
                    <th class="num"><?= e(__('Unit Cost')) ?></th>
                    <th class="num"><?= e(__('Total Value')) ?></th>
                    <th class="num"><?= e(__('Debit')) ?></th>
                    <th class="num"><?= e(__('Credit')) ?></th>
                    <th><?= e(__('Destination Ledger')) ?></th>
                    <th class="num"><?= e(__('Existing Balance')) ?></th>
                    <th class="num"><?= e(__('Proposed Balance')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$plan['rows']): ?>
                    <tr><td colspan="11" class="muted"><?= e(__('No opening records are staged for this date.')) ?></td></tr>
                <?php endif; ?>
                <?php foreach ($plan['rows'] as $r): ?>
                    <tr>
                        <td><?= e($r['category']) ?><?php if (!empty($r['note'])): ?><br><span class="muted"><?= e($r['note']) ?></span><?php endif; ?></td>
                        <td><?= e($openingDate) ?></td>
                        <td><?= e($r['entity']) ?></td>
                        <td class="num"><?= $r['qty'] != 0 ? qty($r['qty']) . ' ' . e($r['unit']) : '—' ?></td>
                        <td class="num"><?= $r['unit_cost'] ? money($r['unit_cost'], false) : '—' ?></td>
                        <td class="num"><?= money($r['value'], false) ?></td>
                        <td class="num"><?= $r['debit'] ? money($r['debit'], false) : '—' ?></td>
                        <td class="num"><?= $r['credit'] ? money($r['credit'], false) : '—' ?></td>
                        <td><?= e($r['ledger']) ?></td>
                        <td class="num"><?= e($r['existing']) ?></td>
                        <td class="num"><?= e($r['proposed']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr>
                    <th colspan="5"><?= e(__('Totals')) ?></th>
                    <th class="num"><?= money($plan['totals']['assets'] + $plan['totals']['liabilities'] + $plan['totals']['equity'], false) ?></th>
                    <th class="num"><?= money(array_sum(array_column($plan['rows'], 'debit')), false) ?></th>
                    <th class="num"><?= money(array_sum(array_column($plan['rows'], 'credit')), false) ?></th>
                    <th colspan="3"></th>
                </tr>
                </tfoot>
            </table>
        </div>

        <?php if ($plan['excluded']): ?>
            <h4><?= e(__('Excluded from posting')) ?></h4>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th><?= e(__('Previous Expenses')) ?></th><th><?= e(__('Date')) ?></th><th class="num"><?= e(__('Amount')) ?></th><th><?= e(__('Reason')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($plan['excluded'] as $x): ?>
                        <tr>
                            <td><?= e($x['label']) ?></td>
                            <td><?= e($x['date']) ?></td>
                            <td class="num"><?= money($x['amount'], false) ?></td>
                            <td class="muted"><?= e($x['reason']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($plan['posted']): ?>
            <hr>
            <h4><?= e(__('Reversal / Correction')) ?></h4>
            <p class="help"><?= e(__('Posted opening balances are never edited or deleted. A reversal writes a compensating journal entry and stock movements, keeps the original as history, and lets you correct the staged figures and post again.')) ?></p>
            <form method="post" action="<?= e(url('openingbalances/reverse')) ?>" class="form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="opening_date" value="<?= e($openingDate) ?>">
                <div>
                    <label class="f"><?= e(__('Reason for reversal')) ?></label>
                    <input class="f" name="reverse_reason" required maxlength="255" placeholder="<?= e(__('Why the opening entry must be reversed')) ?>">
                </div>
                <div style="align-self:end"><button class="btn btn-danger" type="submit"><?= e(__('Reverse Opening Balance')) ?></button></div>
            </form>
        <?php else: ?>
            <hr>
            <h4><?= e(__('Confirm posting (Owner / Admin only)')) ?></h4>
            <?php $needsAuth = abs($plan['totals']['difference']) >= 0.01; ?>
            <form method="post" action="<?= e(url('openingbalances/post')) ?>" class="form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="opening_date" value="<?= e($openingDate) ?>">
                <div>
                    <label class="f"><?= e(__('Authorized accounting treatment (required when a difference exists)')) ?></label>
                    <textarea class="f" name="auth_reason" rows="2" maxlength="255" <?= $needsAuth ? 'required' : '' ?> placeholder="<?= e(__('e.g. difference represents prior-period retained earnings / unrecorded asset — reason and authority')) ?>"></textarea>
                </div>
                <div>
                    <label class="f"> </label>
                    <label style="display:block;line-height:1.6">
                        <input type="checkbox" name="authorize" value="1" <?= $needsAuth ? 'required' : '' ?>>
                        <?= e(__('I authorize the unreconciled difference above with the written reason given (Owner / Admin).')) ?>
                    </label>
                </div>
                <div style="align-self:end">
                    <button class="btn btn-primary" type="submit" <?= $plan['errors'] ? 'disabled' : '' ?>><?= e(__('Post Opening Balances')) ?></button>
                </div>
            </form>
            <?php if ($plan['errors']): ?>
                <div class="alert alert-warning"><?= e(__('Fix the validation errors above before posting.')) ?></div>
            <?php endif; ?>
        <?php endif; ?>

        <?php $hist = $plan['history'] ?? ['journals' => [], 'audits' => []]; ?>
        <?php if (!empty($hist['journals']) || !empty($hist['audits'])): ?>
            <hr>
            <h4><?= e(__('Posting, Reversal & Audit History')) ?></h4>
            <?php if (!empty($hist['journals'])): ?>
                <div class="table-wrap" style="margin-bottom:12px">
                    <table class="tbl">
                        <thead>
                        <tr>
                            <th><?= e(__('Voucher')) ?></th>
                            <th><?= e(__('Type')) ?></th>
                            <th><?= e(__('Status')) ?></th>
                            <th class="num"><?= e(__('Amount')) ?></th>
                            <th><?= e(__('Original Ref')) ?></th>
                            <th><?= e(__('User')) ?></th>
                            <th><?= e(__('Timestamp')) ?></th>
                            <th><?= e(__('Memo / Reason')) ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($hist['journals'] as $jh): ?>
                            <tr>
                                <td><a href="<?= e(url('accounting/journal/view', ['id' => (int)$jh['id']])) ?>"><?= e($jh['entry_no']) ?></a></td>
                                <td><?= $jh['reference_type'] === 'reversal' ? e(__('Reversal')) : e(__('Opening Balance')) ?></td>
                                <td><span class="badge <?= $jh['status'] === 'posted' ? 'bg-success' : 'bg-danger' ?>"><?= e($jh['status']) ?></span></td>
                                <td class="num"><?= money((float)$jh['total_debit'], false) ?></td>
                                <td><?= !empty($jh['reversal_of']) ? ('#' . (int)$jh['reversal_of']) : e($jh['idem_key'] ?? 'OPENING_BALANCE') ?></td>
                                <td><?= e($jh['actor'] ?? '—') ?></td>
                                <td class="muted"><?= e($jh['posted_at'] ?? $jh['created_at'] ?? '') ?></td>
                                <td><?= e($jh['memo'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if (!empty($hist['audits'])): ?>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead><tr><th><?= e(__('Action')) ?></th><th><?= e(__('User')) ?></th><th><?= e(__('Timestamp')) ?></th><th><?= e(__('Details')) ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($hist['audits'] as $au): ?>
                            <tr>
                                <td><span class="badge"><?= e($au['action']) ?></span></td>
                                <td><?= e($au['actor'] ?? '—') ?></td>
                                <td class="muted"><?= e($au['created_at']) ?></td>
                                <td><?= e($au['details']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <div class="panel-footer">
        <a class="btn btn-outline" href="<?= e(url('openingbalances/summary', ['opening_date' => $openingDate])) ?>"><?= e(__('Opening Balance Summary')) ?></a>
        <a class="btn btn-outline" href="<?= e(url('openingbalances/cash-bank', ['opening_date' => $openingDate])) ?>"><?= e(__('Cash & Bank Opening Balances')) ?></a>
        <a class="btn btn-outline" href="<?= e(url('openingbalances/capital-loans', ['opening_date' => $openingDate])) ?>"><?= e(__('Capital & Loans')) ?></a>
        <a class="btn btn-outline" href="<?= e(url('openingbalances/previous-expenses', ['opening_date' => $openingDate])) ?>"><?= e(__('Previous Expenses')) ?></a>
    </div>
</div>
