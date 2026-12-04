<?php
/**
 * JUSTI NUMBER ONE ERP — front controller (shared-hosting friendly; no rewrite rules required)
 * Routes: index.php?r=module/action
 */
require __DIR__ . '/app/core/bootstrap.php';

// Language switch (EN / Roman Urdu / اردو) — persisted per user account
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'ur', 'roman'], true)) {
    save_user_language($_GET['lang']);
}

$routes = require __DIR__ . '/app/routes.php';

$route = $_GET['r'] ?? 'dashboard';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Separate login areas: /admin/* requires Owner|Admin, /management/* requires Owner|Admin|Manager|Accountant (server-side, not just UI)
$areaForRoute = null;
if ($route === 'admin' || str_starts_with($route, 'admin/')) $areaForRoute = 'admin';
if ($route === 'management' || str_starts_with($route, 'management/')) $areaForRoute = 'management';
$GLOBALS['AREA'] = $areaForRoute;

// Match "segment/segment/{param?}" against route patterns manually
function route_match(array $map, string $route): ?array {
    if (isset($map[$route])) return [$map[$route], []];
    foreach ($map as $pattern => $handler) {
        $pp = explode('/', $pattern);
        $rp = explode('/', $route);
        if (count($pp) !== count($rp)) continue;
        $params = [];
        $ok = true;
        foreach ($pp as $i => $seg) {
            if (preg_match('/^\{(\w+)\}$/', $seg, $m)) { $params[$m[1]] = $rp[$i]; }
            elseif ($seg !== $rp[$i]) { $ok = false; break; }
        }
        if ($ok) return [$handler, $params];
    }
    return null;
}

$matched = route_match($routes, $route);

// Public routes (no auth)
$public = ['auth/login', 'admin/login', 'management/login', 'api/ping'];

if ($matched) {
    [$handler, $params] = $matched;
    $_GET = array_merge($_GET, $params); // params available like ?id=
    [$class, $action, $perm] = $handler;
    $isOfflineReplay = (($_SERVER['HTTP_X_OFFLINE_SYNC'] ?? '') === '1');
    if (!in_array($route, $public, true)) {
        if ($isOfflineReplay && !Auth::user()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'auth_required', 'error' => 'Session expired. Please sign in online to sync.']);
            exit;
        }
        if (str_starts_with($route, 'api/') && !Auth::check()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'auth_required', 'error' => 'Please sign in before using this API.']);
            exit;
        }
        Auth::require_login();
        // Area gates enforced server-side (not just hidden UI)
        if ($GLOBALS['AREA'] === 'admin') Auth::requireArea('admin', 'admin/login');
        if ($GLOBALS['AREA'] === 'management') Auth::requireArea('management', 'management/login');
        if ($perm) Auth::require_perm($perm);
    }
    if ($isOfflineReplay && $method === 'POST') {
        $offUuid = trim($_SERVER['HTTP_X_OFFLINE_UUID'] ?? ($_POST['offline_uuid'] ?? ''));
        $devId = trim($_SERVER['HTTP_X_DEVICE_ID'] ?? ($_POST['device_id'] ?? ''));
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($offUuid !== '' && idempotency_seen('offline:' . $route, $offUuid, $uid)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'duplicate', 'uuid' => $offUuid, 'message' => 'Already synchronized']);
            exit;
        }
        if ($offUuid !== '') {
            try {
                if ($devId !== '') {
                    db_exec("INSERT INTO offline_devices (device_id, user_id, last_seen_at, last_sync_at) VALUES (?, ?, ?, ?) ON CONFLICT(device_id) DO UPDATE SET user_id=excluded.user_id, last_seen_at=excluded.last_seen_at, last_sync_at=excluded.last_sync_at", [$devId, $uid ?: null, now_local(), now_local()]);
                }
            } catch (Throwable $e) {
                try {
                    db_exec("INSERT INTO offline_devices (device_id, user_id, last_seen_at, last_sync_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), last_seen_at=VALUES(last_seen_at), last_sync_at=VALUES(last_sync_at)", [$devId, $uid ?: null, now_local(), now_local()]);
                } catch (Throwable $e2) {}
            }
            try {
                $existing = db_one("SELECT id FROM offline_sync_entries WHERE entry_uuid = ?", [$offUuid]);
                if (!$existing) {
                    db_insert('offline_sync_entries', [
                        'entry_uuid' => $offUuid,
                        'device_id' => $devId ?: null,
                        'user_id' => $uid ?: null,
                        'entry_type' => 'form_replay',
                        'title' => $route,
                        'action_url' => $route,
                        'payload' => json_encode($_POST),
                        'geo_lat' => is_numeric($_SERVER['HTTP_X_GEO_LAT'] ?? null) ? (float)$_SERVER['HTTP_X_GEO_LAT'] : null,
                        'geo_lng' => is_numeric($_SERVER['HTTP_X_GEO_LNG'] ?? null) ? (float)$_SERVER['HTTP_X_GEO_LNG'] : null,
                        'offline_created_at' => $_SERVER['HTTP_X_OFFLINE_TIME'] ?? now_local(),
                        'synced_at' => now_local(),
                        'status' => 'synced',
                        'created_at' => now_local()
                    ]);
                }
                audit('offline_sync_replay', $route, null, "Offline replay UUID=$offUuid Device=$devId");
            } catch (Throwable $e) {}
        }
    }
    // New-record control: Manager/Accountant creates and money-in entries are validated
    // against the real controller, rolled back, and queued for Owner/Admin approval.
    // Owner/Admin keep the existing immediate behaviour.
    if ($method === 'POST' && CreatePolicy::guard($route, $class, $action)) exit;
    // Record-edit control: Owner/Admin edits are audited+notified; Manager/Accountant
    // edits become pending approvals and never touch the live record until approved.
    if ($method === 'POST' && EditPolicy::guard($route, $class, $action)) exit;
    call_user_func([$class, $action]);
    exit;
}

http_response_code(404);
view('error/404', ['title' => 'Page not found']);
