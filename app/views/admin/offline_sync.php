<?php
/** View synced offline entries, GPS locations, and Admin Conflict Resolution */
$conflictCount = $conflictCount ?? 0;
$isAdmin = $isAdmin ?? false;
$statusFilter = $statusFilter ?? '';
?>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
    <div>
      <h2 style="margin:0;font-size:20px;color:#0e5a34;display:flex;align-items:center;gap:8px;">
        <span>📱</span> <?= __('Offline Synced Records & GPS Locations') ?>
      </h2>
      <p style="margin:4px 0 0;color:#666;font-size:13px;">
        <?= __('Records entered offline on mobile devices and synchronized automatically upon internet reconnection.') ?>
      </p>
    </div>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
      <span class="badge" style="background:#e8f5e9;color:#2e7d32;font-size:13px;padding:6px 12px;border-radius:20px;">
        <?= __('Total Synced:') ?> <strong><?= (int)$totalCount ?></strong>
      </span>
      <?php if ($conflictCount > 0): ?>
        <a href="<?= url('admin/offline-sync', ['status' => 'conflicts']) ?>" class="badge" style="background:#fee2e2;color:#b91c1c;font-size:13px;padding:6px 12px;border-radius:20px;text-decoration:none;">
          ⚠️ <?= __('Conflicts:') ?> <strong><?= (int)$conflictCount ?></strong>
        </a>
      <?php endif; ?>
      <button class="btn btn-primary" onclick="if(window.OfflineSync) window.OfflineSync.triggerSync(); else location.reload();">
        🔄 <?= __('Sync Now') ?>
      </button>
    </div>
  </div>

  <!-- Filter Bar -->
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
    <div style="display:flex;gap:6px;flex-wrap:wrap;">
      <a href="<?= url('admin/offline-sync') ?>" class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : '' ?>">All</a>
      <a href="<?= url('admin/offline-sync', ['status' => 'conflicts']) ?>" class="btn btn-sm <?= $statusFilter === 'conflicts' ? 'btn-primary' : '' ?>" style="<?= $conflictCount > 0 && $statusFilter !== 'conflicts' ? 'border-color:#fca5a5;color:#b91c1c;' : '' ?>">⚠️ Conflicts (<?= (int)$conflictCount ?>)</a>
      <a href="<?= url('admin/offline-sync', ['status' => 'processed']) ?>" class="btn btn-sm <?= $statusFilter === 'processed' ? 'btn-primary' : '' ?>">✅ Processed</a>
      <a href="<?= url('admin/offline-sync', ['status' => 'resolved']) ?>" class="btn btn-sm <?= $statusFilter === 'resolved' ? 'btn-primary' : '' ?>">✔ Resolved</a>
      <a href="<?= url('admin/offline-sync', ['status' => 'rejected']) ?>" class="btn btn-sm <?= $statusFilter === 'rejected' ? 'btn-primary' : '' ?>">✖ Rejected</a>
    </div>

    <form method="get" action="<?= url('admin/offline-sync') ?>" style="display:flex;gap:8px;">
      <input type="hidden" name="r" value="admin/offline-sync">
      <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
      <input type="text" name="q" class="f" placeholder="<?= __('Search by title, type, reference, or user...') ?>" value="<?= e($q ?? '') ?>" style="max-width:280px;">
      <button type="submit" class="btn"><?= __('Filter') ?></button>
      <?php if (!empty($q)): ?>
        <a href="<?= url('admin/offline-sync') ?>" class="btn"><?= __('Clear') ?></a>
      <?php endif; ?>
    </form>
  </div>

  <?php if (empty($entries)): ?>
    <div style="text-align:center;padding:40px 20px;color:#777;background:#fafafa;border-radius:8px;">
      <div style="font-size:40px;margin-bottom:10px;">📡</div>
      <p style="font-size:15px;margin:0;"><?= __('No offline synced records found yet.') ?></p>
      <small><?= __('When mobile users enter data without internet, records will be queued and appear here once online.') ?></small>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>#</th>
            <th><?= __('Type / Title') ?></th>
            <th><?= __('User / Device') ?></th>
            <th><?= __('Offline / Synced') ?></th>
            <th><?= __('GPS Location') ?></th>
            <th><?= __('Status / Ref') ?></th>
            <th><?= __('Conflict & Actions') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($entries as $e):
            $st = $e['status'] ?? 'synced';
            $isConflict = in_array($st, ['conflict', 'failed'], true);
            $bg = $isConflict ? '#fee2e2' : ($st === 'resolved' ? '#e0f2fe' : ($st === 'rejected' ? '#f1f5f9' : '#dcfce7'));
            $fg = $isConflict ? '#b91c1c' : ($st === 'resolved' ? '#0369a1' : ($st === 'rejected' ? '#475569' : '#15803d'));
          ?>
            <tr style="<?= $isConflict ? 'background:#fff5f5;' : '' ?>">
              <td><?= (int)$e['id'] ?></td>
              <td>
                <span class="badge" style="font-size:11px;background:#e0f2fe;color:#0369a1;text-transform:uppercase;">
                  <?= e($e['entry_type']) ?>
                </span>
                <div style="font-weight:600;font-size:13px;margin-top:2px;">
                  <?= e($e['title']) ?>
                </div>
              </td>
              <td>
                <div><?= e($e['user_name'] ?? __('Anonymous / App')) ?></div>
                <?php if (!empty($e['device_id'])): ?>
                  <small style="color:#64748b;font-family:monospace;font-size:10px;"><?= e(substr($e['device_id'], 0, 16)) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <div style="font-size:12px;font-weight:600;"><?= e(date('d M Y, h:i A', strtotime($e['offline_created_at']))) ?></div>
                <small style="color:#2e7d32;">Sync: <?= e(date('d M, h:i A', strtotime($e['synced_at']))) ?></small>
              </td>
              <td>
                <?php if ($e['geo_lat'] !== null && $e['geo_lng'] !== null): ?>
                  <a href="https://maps.google.com/?q=<?= (float)$e['geo_lat'] ?>,<?= (float)$e['geo_lng'] ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="font-size:11px;padding:3px 8px;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;">
                    📍 <?= number_format((float)$e['geo_lat'], 4) ?>, <?= number_format((float)$e['geo_lng'], 4) ?> ↗
                  </a>
                <?php else: ?>
                  <span style="color:#9ca3af;font-size:12px;"><?= __('No GPS (Location disabled/pending)') ?></span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge" style="background:<?= $bg ?>;color:<?= $fg ?>;font-size:11px;text-transform:uppercase;">
                  <?= e($st) ?>
                </span>
                <?php if (!empty($e['result_ref'])): ?>
                  <div style="font-family:monospace;font-size:11px;margin-top:2px;color:#333;">
                    <?= e($e['result_ref']) ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($e['conflict_reason'])): ?>
                  <div style="font-size:11px;color:#b91c1c;margin-top:3px;max-width:200px;">
                    <?= e($e['conflict_reason']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <div style="display:flex;gap:4px;flex-wrap:wrap;">
                  <button type="button" class="btn btn-sm" onclick="showConflictModal(<?= (int)$e['id'] ?>)" style="font-size:11px;padding:3px 8px;">
                    <?= $isConflict ? '🔍 View Conflict' : __('View Data') ?>
                  </button>
                  <?php if ($isAdmin && $isConflict): ?>
                    <form method="post" action="<?= url('admin/offline-sync/resolve') ?>" style="display:inline;" onsubmit="return confirm('Retry syncing this offline entry?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                      <input type="hidden" name="action" value="retry">
                      <button type="submit" class="btn btn-sm" style="font-size:11px;padding:3px 8px;background:#e0f2fe;color:#0369a1;border-color:#bae6fd;">🔄 Retry</button>
                    </form>
                  <?php endif; ?>
                </div>
                <script type="application/json" id="entry-data-<?= (int)$e['id'] ?>">
                  <?= json_encode([
                      'id' => (int)$e['id'],
                      'uuid' => $e['entry_uuid'],
                      'status' => $st,
                      'conflict_reason' => $e['conflict_reason'] ?? '',
                      'notes' => $e['notes'] ?? '',
                      'incoming' => json_decode((string)$e['payload'], true) ?? $e['payload'],
                      'original' => $e['original_comparison'] ?? null
                  ], JSON_UNESCAPED_UNICODE) ?>
                </script>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Conflict Comparison & Resolution Modal -->
<div id="conflictModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:99999;align-items:center;justify-content:center;padding:16px;">
  <div style="background:#fff;border-radius:12px;max-width:760px;width:100%;max-height:90vh;display:flex;flex-direction:column;box-shadow:0 15px 35px rgba(0,0,0,0.25);overflow:hidden;">
    <div style="padding:16px 20px;border-bottom:1px solid #eee;display:flex;justify-content:space-between;align-items:center;background:#0e5a34;color:#fff;">
      <h3 style="margin:0;font-size:16px;" id="cm-title"><?= __('Offline Submission & Conflict Resolution') ?></h3>
      <button onclick="closeConflictModal()" style="border:none;background:none;font-size:22px;cursor:pointer;color:#fff;">&times;</button>
    </div>
    <div style="padding:16px 20px;overflow-y:auto;flex:1;">
      <div id="cm-reason" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px;"></div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
        <div>
          <strong style="font-size:12px;color:#0369a1;display:block;margin-bottom:4px;">📥 Incoming Offline Data</strong>
          <pre id="cm-incoming" style="background:#f8fafc;padding:10px;border-radius:6px;font-size:11px;border:1px solid #e2e8f0;white-space:pre-wrap;word-break:break-all;max-height:280px;overflow:auto;"></pre>
        </div>
        <div>
          <strong style="font-size:12px;color:#0e5a34;display:block;margin-bottom:4px;">🗄️ Current Server / Original Record</strong>
          <pre id="cm-original" style="background:#f8fafc;padding:10px;border-radius:6px;font-size:11px;border:1px solid #e2e8f0;white-space:pre-wrap;word-break:break-all;max-height:280px;overflow:auto;"></pre>
        </div>
      </div>

      <?php if ($isAdmin): ?>
        <div id="cm-admin-actions" style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
          <label style="font-size:12px;font-weight:600;display:block;margin-bottom:6px;">Admin Resolution Note:</label>
          <input type="text" id="cm-note-input" class="f" placeholder="Optional reason / resolution note..." style="margin-bottom:10px;">
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <form method="post" action="<?= url('admin/offline-sync/resolve') ?>" onsubmit="this.note.value=document.getElementById('cm-note-input').value; return confirm('Retry syncing this transaction?');">
              <?= csrf_field() ?>
              <input type="hidden" name="id" id="cm-id-retry">
              <input type="hidden" name="action" value="retry">
              <input type="hidden" name="note" value="">
              <button type="submit" class="btn btn-primary btn-sm">🔄 Retry Sync</button>
            </form>
            <form method="post" action="<?= url('admin/offline-sync/resolve') ?>" onsubmit="this.note.value=document.getElementById('cm-note-input').value; return confirm('Approve this resolution?');">
              <?= csrf_field() ?>
              <input type="hidden" name="id" id="cm-id-approve">
              <input type="hidden" name="action" value="approve">
              <input type="hidden" name="note" value="">
              <button type="submit" class="btn btn-sm" style="background:#dcfce7;color:#166534;border-color:#86efac;">✅ Approve Resolution</button>
            </form>
            <form method="post" action="<?= url('admin/offline-sync/resolve') ?>" onsubmit="this.note.value=document.getElementById('cm-note-input').value; return confirm('Mark this conflict as resolved?');">
              <?= csrf_field() ?>
              <input type="hidden" name="id" id="cm-id-resolved">
              <input type="hidden" name="action" value="mark_resolved">
              <input type="hidden" name="note" value="">
              <button type="submit" class="btn btn-sm" style="background:#e0f2fe;color:#0369a1;border-color:#bae6fd;">✔ Mark Resolved</button>
            </form>
            <form method="post" action="<?= url('admin/offline-sync/resolve') ?>" onsubmit="this.note.value=document.getElementById('cm-note-input').value; return confirm('Reject this incoming offline record? Core tables will NOT be modified.');">
              <?= csrf_field() ?>
              <input type="hidden" name="id" id="cm-id-reject">
              <input type="hidden" name="action" value="reject">
              <input type="hidden" name="note" value="">
              <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:#b91c1c;border-color:#fca5a5;">✖ Reject Incoming Record</button>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>
    <div style="padding:12px 20px;border-top:1px solid #eee;text-align:right;background:#f8fafc;">
      <button class="btn" onclick="closeConflictModal()"><?= __('Close') ?></button>
    </div>
  </div>
</div>

<script>
function showConflictModal(id) {
  var raw = document.getElementById('entry-data-' + id).textContent;
  var data = JSON.parse(raw);

  document.getElementById('cm-title').textContent = 'Entry #' + data.id + ' (' + data.status.toUpperCase() + ')';
  var reasonEl = document.getElementById('cm-reason');
  if (data.conflict_reason) {
    reasonEl.style.display = 'block';
    reasonEl.innerHTML = '<strong>Conflict Reason:</strong> ' + data.conflict_reason;
  } else {
    reasonEl.style.display = 'none';
  }

  document.getElementById('cm-incoming').textContent = JSON.stringify(data.incoming, null, 2);
  document.getElementById('cm-original').textContent = data.original
    ? JSON.stringify(data.original, null, 2)
    : 'No conflicting/existing server record matched directly.';

  ['cm-id-retry', 'cm-id-approve', 'cm-id-resolved', 'cm-id-reject'].forEach(function (inpId) {
    var el = document.getElementById(inpId);
    if (el) el.value = data.id;
  });

  document.getElementById('conflictModal').style.display = 'flex';
}
function closeConflictModal() {
  document.getElementById('conflictModal').style.display = 'none';
}
</script>
