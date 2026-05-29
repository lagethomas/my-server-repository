<?php
/**
 * Standalone Plugin Repository - Cron Maintenance API
 */

require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/transients.php';

$secret = $_GET['secret'] ?? '';
$action = $_GET['action'] ?? '';

// 1. Verify Secret
$stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'cron_secret_key'");
$real_secret = $stmt->fetchColumn();

if (empty($secret) || $secret !== $real_secret) {
    http_response_code(403);
    die("Access denied: Invalid cron secret.");
}

$results = [];

// Action: cleanup
if ($action === 'cleanup' || $action === 'all') {
    // A. Cleanup Transients
    Transient::cleanup();
    $results[] = "Expired transients cleaned up.";
    
    // B. Cleanup Garbage Files (Old/Broken uploads)
    // Future implementation
    
    // C. Mark Cron Execution
    $now = time();
    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('last_cron_execution', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$now, $now]);
    $results[] = "General maintenance completed.";
}

// Action: disconnect_sites (Now with two-step: Inactivity -> Disconnect -> Delete)
if ($action === 'disconnect_sites' || $action === 'all') {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('site_inactivity_days', 'site_deletion_grace_days')");
    $site_sets = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $inactivity_days = (int)($site_sets['site_inactivity_days'] ?? 7);
    $grace_days = (int)($site_sets['site_deletion_grace_days'] ?? 30);
    
    // Step 1: Move to "Disconnected" (Set deleted_at)
    $stmt = $pdo->prepare("UPDATE connected_sites SET deleted_at = NOW() WHERE deleted_at IS NULL AND last_access < DATE_SUB(NOW(), INTERVAL ? DAY)");
    $stmt->execute([$inactivity_days]);
    $disconnected = $stmt->rowCount();
    
    // Step 2: Permanent Deletion
    $stmt = $pdo->prepare("DELETE FROM connected_sites WHERE deleted_at IS NOT NULL AND deleted_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
    $stmt->execute([$grace_days]);
    $deleted = $stmt->rowCount();
    
    // Mark Execution
    $now = time();
    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('last_disconnect_execution', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$now, $now]);
    
    $results[] = "$disconnected sites marked as disconnected. $deleted sites permanently deleted.";
}

// Action: purge_trash / plugin_maintenance (Now with two-step: Inactivity -> Trash -> Delete)
if ($action === 'purge_trash' || $action === 'all') {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('plugin_inactivity_days', 'cleanup_grace_period_days')");
    $plug_sets = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $plugin_inactivity = (int)($plug_sets['plugin_inactivity_days'] ?? 30);
    $cleanup_grace = (int)($plug_sets['cleanup_grace_period_days'] ?? 15);
    
    // Step 1: Move inactive plugins to trash
    $stmt = $pdo->prepare("UPDATE plugins SET deleted_at = NOW() WHERE deleted_at IS NULL AND last_activity < DATE_SUB(NOW(), INTERVAL ? DAY) AND status = 'publish'");
    $stmt->execute([$plugin_inactivity]);
    $to_trash = $stmt->rowCount();
    
    // Step 2: Permanent Purge (Delete from DB and File System)
    $stmt = $pdo->prepare("SELECT id, file_path FROM plugins WHERE deleted_at IS NOT NULL AND deleted_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
    $stmt->execute([$cleanup_grace]);
    $to_purge = $stmt->fetchAll();
    
    $purged_count = 0;
    foreach ($to_purge as $p) {
        if (!empty($p['file_path'])) {
            @unlink(APP_ROOT . '/' . $p['file_path']);
        }
        $stmt_del = $pdo->prepare("DELETE FROM plugins WHERE id = ?");
        $stmt_del->execute([$p['id']]);
        $purged_count++;
    }
    
    // Mark Execution
    $now = time();
    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('last_cleanup_execution', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$now, $now]);
    
    $results[] = "$to_trash plugins moved to trash. $purged_count plugins permanently purged from disk.";
}

// Action: alerts
if ($action === 'alerts' || $action === 'all') {
    require_once APP_ROOT . '/includes/class-mrs-alerts.php';
    $alerts = new MRS_Alerts($pdo);
    $alert_results = $alerts->check_and_send_alerts();
    $results = array_merge($results, $alert_results);
    if (empty($alert_results)) {
        $results[] = "No new expiration alerts to send.";
    }
}

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'timestamp' => date('Y-m-d H:i:s'),
    'actions_performed' => $results
]);
