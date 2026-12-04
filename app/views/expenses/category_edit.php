<?php $title = __('Edit Expense Category'); $cat=$cat??[]; ?>
<form method="post" class="panel"><?= csrf_field() ?>
<h2><?= __('Edit Expense Category') ?></h2>
<div class="form-grid">
  <div><label class="f"><?= __('Category Name *') ?></label><input class="f" name="name" required value="<?= e($cat['name'] ?? '') ?>"></div>
  <div><label class="f"><?= __('Linked GL Account *') ?></label><select class="f" name="gl_account_id" required><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)($cat['gl_account_id']??0)===(int)$a['id']?'selected':'' ?>><?= e($a['code'] . ' — ' . $a['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="f"><?= __('Group') ?></label><input class="f" name="category_group" value="<?= e($cat['category_group'] ?? 'other') ?>"></div>
  <div><label class="f"><?= __('Field template') ?></label><select class="f" name="field_template"><?php foreach (['other','factory_maintenance','vehicle_repair','machinery_repair','utilities','fuel_transport','employee_salary','employee_bonus','gift','food','office','raw_material','cleaning','travel','medical'] as $t): ?><option value="<?= $t ?>" <?= ($cat['field_template']??'other')===$t?'selected':'' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
  <div><label class="f"><?= __('Slug') ?></label><input class="f" name="slug" value="<?= e($cat['slug'] ?? '') ?>"></div>
  <div><label class="f"><?= __('Sort order') ?></label><input class="f" type="number" name="sort_order" value="<?= (int)($cat['sort_order']??100) ?>"></div>
  <div class="span-2"><label class="f"><?= __('Custom fields JSON') ?></label><textarea class="f" name="custom_fields" rows="2"><?= e($cat['custom_fields'] ?? '') ?></textarea></div>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="is_active" value="1" <?= (int)$cat['is_active']?'checked':'' ?>> <?= __('Active') ?></label>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="is_archived" value="1" <?= (int)($cat['is_archived']??0)?'checked':'' ?>> <?= __('Archived') ?></label>
</div>
<div class="btn-group"><button class="btn btn-primary" type="submit"><?= __('Save Changes') ?></button><a class="btn btn-outline" href="<?= e(url('expenses/categories')) ?>"><?= __('Cancel') ?></a></div>
</form>
