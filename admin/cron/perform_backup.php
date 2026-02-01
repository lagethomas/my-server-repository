<?php
/**
 * Cron Backup Execution
 * Should be called via: /admin/cron/perform_backup.php?token=YOUR_TOKEN
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/backup_utils.php';

// Get current token from settings
$stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'backup_cron_token'");
$stmt->execute();
$realToken = $stmt->fetchColumn();

$providedToken = $_GET['token'] ?? '';

if (empty($realToken) || $providedToken !== $realToken) {
    http_response_code(403);
    die("Access denied: Invalid backup token.");
}

// Get retention limit
$stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'backup_retention_limit'");
$stmt->execute();
$retentionLimit = (int)($stmt->fetchColumn() ?: 0);

$backupDir = __DIR__ . '/../../backups';

try {
    $filename = createBackup($pdo, $backupDir, $retentionLimit);
    
    // Log last execution
    $now = time();
    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('last_auto_backup_execution', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$now, $now]);
    
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'message' => 'Backup created successfully',
        'file' => $filename,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
