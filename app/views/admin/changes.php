<?php $title = __('Change History'); $activeTab = $activeTab ?? 'history'; ?>
<div class="panel">
  <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;border-bottom:1px solid var(--line);padding-bottom:10px;margin-bottom:12px">
    <h2 style="margin:0"><?= __('Change History') ?></h2>
    <div class="btn-group">
      <a class="btn btn-outline btn-sm" href="<?= e(url($isAdminArea ? 'admin/approvals' : 'management/approvals')) ?>"><?= __('Back to Approvals') ?></a>
    </div>
  </div>

  <nav class="tabs-bar" style="margin-bottom:12px" aria-label="<?= e(__('Change History')) ?>">
    <a href="<?= e(url($baseRoute, ['tab' => 'history'])) ?>" class="<?= $activeTab === 'history' ? 'on' : '' ?>"><?= __('Change History') ?></a>
    <a href="<?= e(url($baseRoute, ['tab' => 'edit-status'])) ?>" class="<?= $activeTab === 'edit-status' ? 'on' : '' ?>"><?= __('Edit Status') ?></a>
  </nav>

  <?php if ($activeTab === 'edit-status'): ?>
    <form method="get" class="toolbar" style="margin-bottom:12px">
      <input type="hidden" name="r" value="<?= e($baseRoute) ?>">
      <input type="hidden" name="tab" value="edit-status">
      <select class="f" name="edit_status" style="min-width:150px">
        <option value="all" <?= $editStatus === 'all' ? 'selected' : '' ?>><?= __('All') ?></option>
        <option value="edited" <?= $editStatus === 'edited' ? 'selected' : '' ?>><?= __('Edited') ?></option>
        <option value="not_edited" <?= $editStatus === 'not_edited' ? 'selected' : '' ?>><?= __('Not edited') ?></option>
      </select>
      <input name="q" value="<?= e($q) ?>" placeholder="<?= e(__('Search')) ?>" style="min-width:220px">
      <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
    </form>

    <div class="table-wrap"><table class="tbl">
      <thead><tr>
        <th><?= __('Where') ?></th>
        <th><?= __('Status') ?></th>
        <th><?= __('Creator') ?></th>
        <th><?= __('Edited by') ?></th>
        <th><?= __('Edited at') ?></th>
      </tr></thead>
      <tbody>
        <?php foreach ($editStatusP['rows'] as $row): ?>
          <tr>
            <td>
              <strong><?= e($row['entity']) ?></strong>
              <div class="muted" style="font-size:11px">#<?= e($row['entity_id']) ?><?= !empty($row['source']) ? ' · ' . e($row['source']) : '' ?></div>
            </td>
            <td><span class="badge <?= (int)$row['edited'] === 1 ? 'green' : 'gray' ?>"><?= (int)$row['edited'] === 1 ? __('Edited') : __('Not edited') ?></span></td>
            <td><?= e($row['created_name'] ?: $row['created_username'] ?: '—') ?><div class="muted" style="font-size:11px"><?= e($row['created_at'] ?? '') ?></div></td>
            <td><?= e($row['edited_by_name'] ?: ($row['updated_name'] ?: $row['updated_username'] ?: '—')) ?></td>
            <td><?= !empty($row['edited_at']) ? e(dt_display($row['edited_at'])) : '—' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$editStatusP['rows']): ?><tr><td colspan="5" class="muted"><?= __('No changes recorded yet.') ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= pager_html($editStatusP, $baseRoute, ['tab' => 'edit-status', 'edit_status' => $editStatus, 'q' => $q]) ?>
  <?php else: ?>
    <form method="get" class="toolbar" style="margin-bottom:12px">
      <input type="hidden" name="r" value="<?= e($baseRoute) ?>">
      <input type="hidden" name="tab" value="history">
      <select class="f" name="kind" style="min-width:150px">
        <option value="all" <?= $kind === 'all' ? 'selected' : '' ?>><?= __('All changes') ?></option>
        <option value="edit" <?= $kind === 'edit' ? 'selected' : '' ?>><?= __('Field edits') ?></option>
        <option value="create" <?= $kind === 'create' ? 'selected' : '' ?>><?= __('New records') ?></option>
      </select>
      <select class="f" name="status" style="min-width:140px">
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>><?= __('All statuses') ?></option>
        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>><?= __('Pending') ?></option>
        <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>><?= __('Approved') ?></option>
        <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>><?= __('Rejected') ?></option>
      </select>
      <input name="q" value="<?= e($q) ?>" placeholder="<?= e(__('Search')) ?>" style="min-width:220px">
      <button class="btn btn-primary" type="submit"><?= __('Filter') ?></button>
    </form>

    <div class="table-wrap"><table class="tbl">
      <thead><tr>
        <th><?= __('When') ?></th><th><?= __('Change') ?></th><th><?= __('Who changed it') ?></th>
        <th><?= __('What changed') ?></th><th><?= __('Status') ?></th><th><?= __('Approval') ?></th>
      </tr></thead>
      <tbody>
        <?php foreach ($p['rows'] as $row): ?>
          <tr>
            <td class="mono" style="font-size:11px"><?= e(dt_display($row['requested_at'])) ?></td>
            <td><strong><?= e($row['request_label']) ?></strong><div class="muted" style="font-size:11px"><?= e($row['kind'] === 'edit' ? __('Field edit') : __('New record')) ?> · <?= e($row['label']) ?></div></td>
            <td><?= e($row['full_name'] ?: $row['username'] ?: '—') ?><div class="muted" style="font-size:11px">@<?= e($row['username'] ?: '—') ?></div></td>
            <td style="font-size:12px;max-width:480px"><?= e($row['details'] ?: '—') ?></td>
            <td><?php
              $badge = $row['status'] === 'approved' ? 'green' : ($row['status'] === 'rejected' ? 'red' : 'amber');
              echo '<span class="badge ' . $badge . '">' . e(strtoupper((string)$row['status'])) . '</span>';
            ?></td>
            <td><?php if ((int)$row['approval_request_id'] > 0): ?><a href="<?= e(url(($isAdminArea ? 'admin/approvals/' : 'management/approvals/') . (int)$row['approval_request_id'])) ?>">#<?= (int)$row['approval_request_id'] ?></a><?php else: ?>—<?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$p['rows']): ?><tr><td colspan="6" class="muted"><?= __('No changes recorded yet.') ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= pager_html($p, $baseRoute, ['tab' => 'history', 'kind' => $kind, 'status' => $status, 'q' => $q]) ?>
  <?php endif; ?>
</div>
