<?php
require __DIR__ . '/../app/core/bootstrap.php';

$pdo = db();

// 1. Create offline_devices table
$pdo->exec("CREATE TABLE IF NOT EXISTS offline_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id VARCHAR(64) NOT NULL UNIQUE,
    device_name VARCHAR(150) NULL,
    platform VARCHAR(80) NULL,
    user_id INT NULL,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_sync_at DATETIME NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)");

// 2. Add device_id, conflict_reason, action_url to offline_sync_entries if missing
$cols = array_column(db_all("PRAGMA table_info(offline_sync_entries)"), 'name');
if (!in_array('device_id', $cols, true)) {
    $pdo->exec("ALTER TABLE offline_sync_entries ADD COLUMN device_id VARCHAR(64) NULL");
}
if (!in_array('conflict_reason', $cols, true)) {
    $pdo->exec("ALTER TABLE offline_sync_entries ADD COLUMN conflict_reason TEXT NULL");
}
if (!in_array('action_url', $cols, true)) {
    $pdo->exec("ALTER TABLE offline_sync_entries ADD COLUMN action_url VARCHAR(255) NULL");
}

echo "SQLite schema updated for offline_devices and offline_sync_entries\n";
