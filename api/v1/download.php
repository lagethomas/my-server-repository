<?php
/**
 * Standalone Plugin Repository API - V2 Download
 * 100% Replication of WordPress logic + Limiter
 */

require_once '../../includes/db.php';
require_once '../../includes/class-mrs-limiter.php';

// --- Inputs ---
$api_token_secret = $_GET['token'] ?? '';
$client_token_secret = $_GET['client_token'] ?? null; // null when not provided, not fallback to api_token
$plugin_id = (int)($_GET['plugin_id'] ?? 0);
$requesting_site_url = $_GET['requesting_site_url'] ?? $_SERVER['HTTP_REFERER'] ?? '';

if (!$api_token_secret || !$plugin_id) {
    http_response_code(400);
    die("Bad Request");
}

// 1. Verify Connection Token & Owner Status
$stmt = $pdo->prepare("SELECT t.*, u.access_expires_at, l.secret as owner_license_secret 
                       FROM api_tokens t 
                       JOIN users u ON t.user_id = u.id 
                       LEFT JOIN client_licenses l ON u.client_license_id = l.id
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

// 1.2 Domain Validation
if (!empty($token['allowed_domains']) && $token['allowed_domains'] !== '*') {
    $requesting_host = parse_url($requesting_site_url, PHP_URL_HOST);
    $allowed = array_map('trim', explode(',', $token['allowed_domains']));
    $domain_allowed = false;
    foreach ($allowed as $domain) {
        if ($domain === '*' || ($requesting_host && strpos($requesting_host, $domain) !== false)) {
            $domain_allowed = true;
            break;
        }
        // Handle explicit wildcard pattern like *.site.com
        if (strpos($domain, '*.') === 0 && $requesting_host) {
             $base = substr($domain, 2);
             if (substr($requesting_host, -strlen($base)) === $base) {
                 $domain_allowed = true;
                 break;
             }
        }
    }
    if (!$domain_allowed) {
        http_response_code(403);
        die("Access denied: Domain " . ($requesting_host ?: 'unknown') . " not authorized for this token.");
    }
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
$license_used = null;

if ($is_public) {
    $access_granted = true;
} else {
    // Check Client License logic (matches repository.php v3)
    $normalized = str_replace([',', ' ', ';', "\r\n", "\n", "\r"], '|', $allowed_tokens_str);
    $allowed_secrets = array_map('trim', explode('|', $normalized));
    
    // Check direct client_token
    if ($client_token_secret && in_array($client_token_secret, $allowed_secrets)) {
        $access_granted = true;
        $license_used = $client_token_secret;
    }
    
    // Check if the API Token itself is authorized
    if (!$access_granted && in_array($api_token_secret, $allowed_secrets)) {
        $access_granted = true;
        $license_used = $api_token_secret;
    }

    // Check Inheritance (Owner's license)
    if (!$access_granted && !empty($token['owner_license_secret']) && in_array($token['owner_license_secret'], $allowed_secrets)) {
        $access_granted = true;
        $license_used = $token['owner_license_secret'];
    }
    
    if (!$access_granted) {
        // Check Token-level permissions (Allowed Plugins list)
        $allowed_plugins = explode(',', $token['allowed_plugins'] ?? '');
        $allowed_plugins = array_map('trim', $allowed_plugins);
        
        if (in_array((string)$plugin_id, $allowed_plugins)) {
            $access_granted = true;
        } elseif (in_array('*', $allowed_plugins) && $token['user_id'] == $plugin['author_id']) {
            // Wildcard on token allows all plugins owned by the token creator
            $access_granted = true;
        }
    }
    
    if (!$access_granted) {
        // Check Admin/Master Overrides
        $admin_plugins = explode(',', $token['admin_plugins'] ?? '');
        $admin_plugins = array_map('trim', $admin_plugins);
        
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

// --- 5. Identificar Licença para Contagem ---
$license_to_increment = null;

// Finalize Stats & Record Usage (Limiter)
$limiter->record_download($plugin_id, $api_token_secret, $requesting_site_url);

// Limpar inputs de possíveis espaços
$api_token_secret = trim($api_token_secret);
$client_token_secret = ($client_token_secret !== null) ? trim($client_token_secret) : null;

// 1. Prioridade Máxima: Token enviado explicitamente na URL (Se for válido)
if (!empty($client_token_secret)) {
    $check = $pdo->prepare("SELECT secret FROM client_licenses WHERE secret = ?");
    $check->execute([$client_token_secret]);
    $found = $check->fetchColumn();
    if ($found) {
        $license_to_increment = $found;
    }
}

// 2. Segunda Prioridade: Licença que concedeu acesso (para plugins privados)
if (!$license_to_increment && !empty($license_used)) {
    $license_used = trim($license_used);
    $check = $pdo->prepare("SELECT secret FROM client_licenses WHERE secret = ?");
    $check->execute([$license_used]);
    $found = $check->fetchColumn();
    if ($found) {
        $license_to_increment = $found;
    }
}

// 3. Terceira Prioridade: Licença herdada do proprietário do API Token (Fallback)
if (!$license_to_increment && !empty($token['owner_license_secret'])) {
    $license_to_increment = trim($token['owner_license_secret']);
}

// --- 6. Incrementar Contadores ---
if ($license_to_increment) {
    $pdo->prepare("UPDATE client_licenses SET usage_count = usage_count + 1 WHERE secret = ?")->execute([$license_to_increment]);
}

// Incrementar contagem no API Token e Plugin (Sempre)
$pdo->prepare("UPDATE api_tokens SET usage_count = usage_count + 1 WHERE id = ?")->execute([$token['id']]);
$pdo->prepare("UPDATE plugins SET download_count = download_count + 1, last_activity = CURRENT_TIMESTAMP WHERE id = ?")->execute([$plugin_id]);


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
