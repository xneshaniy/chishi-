<?php
/** Shared "Mark as Left / Delete" modal for employees (profile + list). */
$markLeftReturn = $markLeftReturn ?? 'records';
?>
<div id="markLeftModal" class="erp-modal-overlay no-print" hidden style="display:none;position:fixed;inset:0;background:rgba(10,20,13,.55);z-index:999;align-items:center;justify-content:center">
  <div class="panel" style="width:100%;max-width:440px;margin:auto;box-shadow:0 10px 25px rgba(0,0,0,.25);background:#fff;border-radius:12px;padding:22px">
    <h3 style="margin-top:0;color:#991b1b">🗑 <?= __('Mark as Left / Delete (ملازمت ختم)') ?></h3>
    <p class="muted" style="font-size:13px;margin-bottom:14px"><strong id="leftTargetName"></strong> — <?= __('This record will be moved to Records archive. All history stays preserved and it can be restored later.') ?></p>
    <form method="post" action="<?= e(url('records/mark-left')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="type" id="leftTargetType" value="employees">
      <input type="hidden" name="id" id="leftTargetId" value="">
      <input type="hidden" name="return" id="leftTargetReturn" value="<?= e($markLeftReturn) ?>">
      <div style="margin-bottom:12px">
        <label class="f" style="font-weight:600;margin-bottom:4px"><?= __('Leaving Date (روانگی کی تاریخ) *') ?></label>
        <input class="f" type="date" name="left_date" value="<?= today() ?>" required>
      </div>
      <div style="margin-bottom:16px">
        <label class="f" style="font-weight:600;margin-bottom:4px"><?= __('Leaving Reason (چھوڑنے کی وجہ) *') ?></label>
        <input class="f" type="text" name="reason" required>
      </div>
      <div class="btn-group" style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-outline" onclick="closeMarkLeftModal()"><?= __('Cancel') ?></button>
        <button type="submit" class="btn btn-danger"><?= __('Confirm & Move to Records') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
function openMarkLeftModal(type, id, name, returnTo) {
  var modal = document.getElementById('markLeftModal');
  document.getElementById('leftTargetType').value = type;
  document.getElementById('leftTargetId').value = id;
  document.getElementById('leftTargetName').textContent = name;
  document.getElementById('leftTargetReturn').value = returnTo || 'records';
  modal.style.display = 'flex';
  modal.hidden = false;
  // force reflow so the opacity transition runs, then show
  void modal.offsetWidth;
  modal.classList.add('open');
}
function closeMarkLeftModal() {
  var modal = document.getElementById('markLeftModal');
  modal.classList.remove('open');
  modal.style.display = 'none';
  modal.hidden = true;
}
</script>
