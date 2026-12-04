<?php
/** Compact Owner-approval notice shown above entry forms. */
$noticeKey = $noticeKey ?? '';
$noticeText = __($noticeKey);
if ($noticeText === '' || $noticeText === $noticeKey) return;
?>
<div class="alert alert-info no-print" style="white-space:pre-wrap;line-height:1.45;margin:0 0 12px;font-size:12px">
  <?= e($noticeText) ?>
</div>
