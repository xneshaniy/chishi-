-- ================================================================
-- Chishti Tobacco Company (Private Limited Company)
-- Offline PWA Performance Indexes
-- Run this in Hostinger phpMyAdmin → SQL tab
-- Safe to run multiple times (IF NOT EXISTS guards)
-- ================================================================

-- offline_sync_entries indexes
ALTER TABLE offline_sync_entries
  ADD INDEX IF NOT EXISTS idx_ose_status    (status),
  ADD INDEX IF NOT EXISTS idx_ose_synced_at (synced_at),
  ADD INDEX IF NOT EXISTS idx_ose_device    (device_id),
  ADD INDEX IF NOT EXISTS idx_ose_user      (user_id),
  ADD INDEX IF NOT EXISTS idx_ose_type      (entry_type);

-- offline_devices indexes
ALTER TABLE offline_devices
  ADD INDEX IF NOT EXISTS idx_od_user       (user_id),
  ADD INDEX IF NOT EXISTS idx_od_active     (is_active);
