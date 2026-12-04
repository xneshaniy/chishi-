<?php $title = __('New Expense Category'); ?>
<form method="post" class="panel"><?= csrf_field() ?>
<h2><?= __('New Expense Category') ?></h2>
<div class="form-grid">
  <div><label class="f"><?= __('Category Name *') ?></label><input class="f" name="name" required placeholder="<?= e(__('e.g. Vehicle Insurance')) ?>"></div>
  <div><label class="f"><?= __('Linked GL Account *') ?></label><select class="f" name="gl_account_id" required><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['code'] . ' — ' . $a['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="f"><?= __('Group') ?></label><input class="f" name="category_group" value="other"></div>
  <div><label class="f"><?= __('Field template') ?></label><select class="f" name="field_template"><?php foreach (['other','factory_maintenance','vehicle_repair','machinery_repair','utilities','fuel_transport','employee_salary','employee_bonus','gift','food','office','raw_material','cleaning','travel','medical'] as $t): ?><option value="<?= $t ?>"><?= e($t) ?></option><?php endforeach; ?></select></div>
  <div><label class="f"><?= __('Slug') ?></label><input class="f" name="slug" placeholder="<?= e(__('auto from name')) ?>"></div>
  <div><label class="f"><?= __('Sort order') ?></label><input class="f" type="number" name="sort_order" value="100"></div>
  <div class="span-2"><label class="f"><?= __('Custom fields JSON') ?></label><textarea class="f" name="custom_fields" rows="2" placeholder='[{"key":"custom","label":"Custom field"}]'></textarea></div>
</div>
<p class="help"><?= __('The category’s linked account receives the debit when an expense is posted. Owner drawings categories link to the Drawings equity account.') ?></p>
<div class="btn-group"><button class="btn btn-primary" type="submit"><?= __('Add Category') ?></button><a class="btn btn-outline" href="<?= e(url('expenses/categories')) ?>"><?= __('Cancel') ?></a></div>
</form>
