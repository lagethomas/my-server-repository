<?php
/**
 * Standalone Plugin Repository API - V2 Download
 * 100% Replication of WordPress logic + Limiter
 */

require_once '../../includes/db.php';
require_once '../../includes/class-mrs-limiter.php';

// --- Inputs ---
$api_token_secret = $_GET['token'] ?? '';
$client_token_secret = $_GET['client_token'] ?? $api_token_secret;
$plugin_id = (int)($_GET['plugin_id'] ?? 0);
$requesting_site_url = $_GET['requesting_site_url'] ?? $_SERVER['HTTP_REFERER'] ?? '';

if (!$api_token_secret || !$plugin_id) {
    http_response_code(400);
    die("Bad Request");
}

// 1. Verify Connection Token & Owner Status
$stmt = $pdo->prepare("SELECT t.*, u.access_expires_at 
                       FROM api_tokens t 
                       JOIN users u ON t.user_id = u.id 
                       WHERE t.secret = ? AND t.status = 'active'");
$stmt->execute([$api_token_secret]);
$token = $stmt->fetch();

if (!$token) {
    http_response_code(403);
    die("Access denied: Invalid or inactive API Token");
}

// 1.1 Check Owner Account Expiration
if ($token['access_expires_at'] && strtotime($token['access_expires_at']) < time()) {
    http_response_code(403);
    die("Access denied: Your account has expired. Please renew your subscription.");
}

// 2. Verify Plugin Visibility & Existence
$stmt = $pdo->prepare("SELECT * FROM plugins WHERE id = ? AND status = 'publish'");
$stmt->execute([$plugin_id]);
$plugin = $stmt->fetch();

if (!$plugin) {
    http_response_code(404);
    die("Plugin not found or unavailable.");
}

// 3. Complex Authorization Logic
$allowed_tokens_str = $plugin['allowed_tokens'] ?? '';
$is_public = strpos($allowed_tokens_str, '*') !== false;
$access_granted = false;

if ($is_public) {
    $access_granted = true;
} else {
    // Check Client License
    $normalized = str_replace([',', ' ', ';', "\r\n", "\n", "\r"], '|', $allowed_tokens_str);
    $allowed_secrets = array_map('trim', explode('|', $normalized));
    
    if (in_array($client_token_secret, $allowed_secrets)) {
        $access_granted = true;
    }
    
    if (!$access_granted) {
        // Check Admin/Master Overrides
        $admin_plugins = explode(',', $token['admin_plugins'] ?? '');
        if ($token['is_master'] && $token['user_id'] == $plugin['author_id']) {
            $access_granted = true;
        } elseif (in_array((string)$plugin_id, $admin_plugins)) {
            $access_granted = true;
        }
    }
}

if (!$access_granted) {
    http_response_code(403);
    die("Access denied: You don't have permission to download this plugin.");
}

// 4. CHECK LIMITS (The Limiter)
$limiter = new MRS_Limiter();
$limit_check = $limiter->check_limit($plugin_id, $api_token_secret, $requesting_site_url);

if (!$limit_check['allowed']) {
    http_response_code(429);
    header('X-Block-Reason: ' . $limit_check['type']);
    die($limit_check['reason']);
}

// 5. Finalize Stats & Record Usage
$limiter->record_download($plugin_id, $api_token_secret, $requesting_site_url);

// Update counts in DB
$pdo->prepare("UPDATE api_tokens SET usage_count = usage_count + 1 WHERE id = ?")->execute([$token['id']]);
$pdo->prepare("UPDATE plugins SET download_count = download_count + 1, last_activity = CURRENT_TIMESTAMP WHERE id = ?")->execute([$plugin_id]);

if ($client_token_secret != $api_token_secret) {
    $pdo->prepare("UPDATE client_licenses SET usage_count = usage_count + 1 WHERE secret = ?")->execute([$client_token_secret]);
}


// Log detail
$stmt = $pdo->prepare("INSERT INTO download_logs (plugin_id, token_secret, site_url, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
$stmt->execute([
    $plugin_id, 
    $api_token_secret, 
    $requesting_site_url, 
    $_SERVER['REMOTE_ADDR'] ?: '0.0.0.0', 
    $_SERVER['HTTP_USER_AGENT'] ?: ''
]);

// 6. Serve File
$full_path = '../../' . $plugin['file_path'];

if (!file_exists($full_path)) {
    http_response_code(404);
    die("File not found on server storage.");
}

$filename = basename($full_path);

header('Content-Description: File Transfer');
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($full_path));

if (ob_get_level()) ob_end_clean();
readfile($full_path);
exit;
