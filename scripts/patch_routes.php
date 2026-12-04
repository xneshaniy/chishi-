<?php
$file = __DIR__ . '/../app/routes.php';
$content = file_get_contents($file);

if (strpos($content, "'admin/offline-sync/resolve'") === false) {
    $target = "'admin/offline-sync'         => [OfflineSyncController::class, 'index', null],";
    $replacement = "'admin/offline-sync'         => [OfflineSyncController::class, 'index', null],\r\n    'admin/offline-sync/resolve' => [OfflineSyncController::class, 'resolve', null],";
    $content = str_replace($target, $replacement, $content);
    file_put_contents($file, $content);
    echo "resolve route added\n";
} else {
    echo "already present\n";
}
