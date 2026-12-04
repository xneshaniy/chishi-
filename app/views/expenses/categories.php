<?php $title = __('Expense Categories'); ?>
<div class="toolbar"><span style="flex:1"></span><a class="btn btn-primary" href="<?= e(url('expenses/categories/new')) ?>"><?= __('+ New Category') ?></a></div>
<div class="panel"><div class="table-wrap"><table class="tbl">
<thead><tr><th><?= __('Category') ?></th><th><?= __('Group') ?></th><th><?= __('Field template') ?></th><th><?= __('GL Account') ?></th><th><?= __('Status') ?></th><th></th></tr></thead>
<tbody><?php foreach ($rows as $c): ?><tr>
  <td><strong><?= e($c['name']) ?></strong><div class="muted" style="font-size:11px"><?= e($c['slug'] ?? '') ?></div></td>
  <td><?= e($c['category_group'] ?? 'other') ?></td><td><?= e($c['field_template'] ?? 'other') ?></td>
  <td><code><?= e($c['code'] ?? '') ?></code> — <?= e($c['account_name'] ?? '') ?></td>
  <td><?= (int)$c['is_active'] && !(int)($c['is_archived'] ?? 0) ? '<span class="badge green">Active</span>' : '<span class="badge gray">Inactive</span>' ?></td>
  <td class="btn-group"><a class="btn btn-outline btn-sm" href="<?= e(url('expenses/categories/' . (int)$c['id'] . '/edit')) ?>"><?= __('Edit') ?></a></td>
</tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="6" class="muted"><?= __('No categories found.') ?></td></tr><?php endif; ?></tbody>
</table></div></div>
