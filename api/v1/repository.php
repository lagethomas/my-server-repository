<?php
/**
 * Standalone Plugin Repository API - V3
 * Fully implements "Meu Repositório Server" logic
 */

require_once __DIR__ . '/../../includes/db.php';

header('Content-Type: application/json');

// --- Main Inputs ---
$api_token_secret = $_GET['token'] ?? ''; // Primary connection token
$client_license_secret = $_GET['client_token'] ?? null; // Specific plugin license (null if not provided)
$requesting_site_url = $_GET['requesting_site_url'] ?? $_SERVER['HTTP_REFERER'] ?? '';

// --- SECURITY: Block Direct Browser Access ---
// Prevent viewing JSON in browser (reveal only to end client)
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$accept_header = $_SERVER['HTTP_ACCEPT'] ?? '';

// If looking like a standard browser request (Mozilla + asking for HTML), block it.
if (!empty($user_agent) && stripos($user_agent, 'Mozilla') !== false && stripos($accept_header, 'text/html') !== false) {
    http_response_code(403);
    die('<h1>Acesso Direto Bloqueado</h1><p>Este endpoint é exclusivo para atualizações via API.</p>');
}

if (empty($api_token_secret)) {
    http_response_code(403);
    echo json_encode(['error' => 'API Token required']);
    exit;
}

// 1. Fetch API Token & Check Owner Status
$stmt = $pdo->prepare("SELECT t.*, u.access_expires_at, l.secret as owner_license_secret 
                       FROM api_tokens t 
                       JOIN users u ON t.user_id = u.id 
                       LEFT JOIN client_licenses l ON u.client_license_id = l.id
                       WHERE t.secret = ? AND t.status = 'active'");
$stmt->execute([$api_token_secret]);
$token = $stmt->fetch();

if ($token && !empty($token['expires_at'])) {
    header('X-MRP-Token-Expires: ' . $token['expires_at']);
}

if (!$token) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid or inactive API Token']);
    exit;
}

// 1.0 Check Owner Account Expiration
if ($token['access_expires_at'] && strtotime($token['access_expires_at']) < time()) {
    http_response_code(403);
    echo json_encode(['error' => 'Account Expired', 'message' => 'The owner of this API Token has an expired account. Access denied.']);
    exit;
}

// 1.1 Check Expiration
if ($token['expires_at'] && strtotime($token['expires_at']) < time()) {
    http_response_code(403);
    echo json_encode(['error' => 'API Token Expired']);
    exit;
}

// 2. Domain Validation for API Token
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
        echo json_encode(['error' => 'Domain not authorized for this token']);
        exit;
    }
}

// 3. Update Token Usage & Connection Limit Check
// Check Max Active Sites Limit (connection_limit)
if ($token['connection_limit'] > 0) {
    // Count current active sites for this token
    $count = $pdo->prepare("SELECT COUNT(*) FROM connected_sites WHERE token_id = ?");
    $count->execute([$token['id']]);
    $current_sites = $count->fetchColumn();

    // Check if THIS site is already connected
    $is_connected = $pdo->prepare("SELECT id FROM connected_sites WHERE token_id = ? AND site_url = ?");
    $is_connected->execute([$token['id'], $requesting_site_url]);
    
    if (!$is_connected->fetch() && $current_sites >= $token['connection_limit']) {
         http_response_code(403);
         echo json_encode([
             'error' => 'Connection Limit Exceeded', 
             'message' => "Maximum active sites reached ({$current_sites}/{$token['connection_limit']}) for this token."
         ]);
         exit;
    }
}

// Register Connection
$host = parse_url($requesting_site_url, PHP_URL_HOST) ?: $requesting_site_url;
$stmt = $pdo->prepare("INSERT INTO connected_sites (token_id, site_url, site_host, last_access) 
                       VALUES (?, ?, ?, NOW()) 
                       ON DUPLICATE KEY UPDATE last_access = NOW()");
$stmt->execute([$token['id'], $requesting_site_url, $host]);


// 4. Fetch Active Plugins
require_once __DIR__ . '/../../includes/class-mrs-limiter.php';
$limiter = new MRS_Limiter();

// Load All Public/Active Plugins
$stmt = $pdo->query("SELECT * FROM plugins WHERE status = 'publish' AND deleted_at IS NULL ORDER BY version DESC");
$all_plugins = $stmt->fetchAll();

$filtered_plugins = [];
$is_master = (bool)$token['is_master'];

// Lists of allowed IDs
$admin_plugins = !empty($token['admin_plugins']) ? explode(',', $token['admin_plugins']) : [];
$allowed_plugins = !empty($token['allowed_plugins']) ? explode(',', $token['allowed_plugins']) : [];

// Normalize
$admin_plugins = array_map('trim', $admin_plugins);
$allowed_plugins = array_map('trim', $allowed_plugins);

$has_wildcard = in_array('*', $allowed_plugins);


$base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]";
// Use the rewrite path if possible to look nice
$download_base = "$base_url/api/v1/download.php"; 

foreach ($all_plugins as $plugin) {
    $plugin_id = (string)$plugin['id'];
    $allowed_tokens_str = $plugin['allowed_tokens'] ?? '';
    
    // --- ACCESS LOGIC ---
    $has_access = false;

    // 1. Check if explicitly allowed on Token (Admin or User list)
    if (in_array($plugin_id, $admin_plugins) || in_array($plugin_id, $allowed_plugins)) {
        $has_access = true;
    }

    // 2. Check Wildcard (*) on Token - Only includes owner's plugins
    if (!$has_access && $has_wildcard && $plugin['author_id'] == $token['user_id']) {
        $has_access = true;
    }

    // 3. Master Token Logic (Admin Only Feature)
    if ($is_master) {
        // Master sees ALL plugins.
        $has_access = true;
    }

    // If no access to listing via Token allow-list, skip immediately
    if (!$has_access) continue;


    // --- VISIBILITY / LICENSE CHECK ---
    // Public (*) plugins are always visible and downloadable without extra check
    // Restricted/Private plugins require the Client License Token check OR Token Direct Access
    
    $plugin_allowed_tokens = $plugin['allowed_tokens'] ?? '';
    $is_public_plugin = strpos($plugin_allowed_tokens, '*') !== false;
    
    if (!$is_public_plugin && !$is_master) { 
        // Logic: To see a private plugin, YOU MUST BE IN THE REPOSITORY LIST.
        // Even if the token says "I can see plugin X", if Plugin X says "I am not public", we must check if we are allowed.
        // Actually, if the Token explicitly allows it (step 1 above), that overrides visibility? 
        // NO. The User Request says: "Plugins independent if it has user associated or not, only enter the final client if it is IN THE REPOSITORY."
        // Meaning: The plugin's own "Allowed Tokens" list must permit this specific client/token.
        
        $normalized = str_replace([',', ' ', ';', "\r\n", "\n", "\r"], '|', $plugin_allowed_tokens);
        $allowed_licenses = array_map('trim', explode('|', $normalized));
        
        // Check if the provided License (client_token) OR the API Token itself is in the allowed list
        $license_valid = false;
        
        if ($client_license_secret && in_array($client_license_secret, $allowed_licenses)) {
            $license_valid = true;
        }
        if (in_array($api_token_secret, $allowed_licenses)) {
            $license_valid = true;
        }

        // Check if the owner of this API token has an associated license that allows this plugin (Inheritance)
        if (!$license_valid && !empty($token['owner_license_secret']) && in_array($token['owner_license_secret'], $allowed_licenses)) {
            $license_valid = true;
        }
        
        // If not valid, SKIP IT. Even if the API Token lists it. The Plugin is the source of truth for distribution.
        if (!$license_valid) continue;
    }

    // Version Deduplication logic (Latest Version Wins)
    $slug = $plugin['slug'];
    if (isset($filtered_plugins[$slug])) {
        if (version_compare($plugin['version'], $filtered_plugins[$slug]['meta']['mtf_versao'], '<=')) {
            continue; // We already have a newer version
        }
    }

    // Get Limit Info
    $limit_info = $limiter->get_limit_info($plugin['id'], $api_token_secret, $requesting_site_url);

    // Determine Visibility String
    $is_public_plugin = strpos($allowed_tokens_str, '*') !== false;
    $visibility = $is_public_plugin ? 'publico' : 'privado';

    $filtered_plugins[$slug] = [
        'id'        => (int)$plugin['id'],
        'slug'      => $plugin['slug'],
        'author'    => (string)$plugin['author_id'],
        'title'     => [
            'rendered' => $plugin['name']
        ],
        'visibility' => $visibility,
        'meta'      => [
            'mtf_versao' => $plugin['version'],
            'mtf_url'    => $download_base . '?' . http_build_query(array_filter([
                'token' => $api_token_secret,
                'plugin_id' => $plugin['id'],
                'client_token' => $client_license_secret, // Only included if not null
                'requesting_site_url' => $requesting_site_url
            ], function($value) { return $value !== null && $value !== ''; })),
            'author_name' => $plugin['author_name'],
            'author_url'  => $plugin['author_url'],
        ],
        'download_limits' => [
            'plugin_site_used'      => (int)$limit_info['plugin_site']['used'],
            'plugin_site_limit'     => (int)$limit_info['plugin_site']['limit'],
            'plugin_site_remaining' => (int)$limit_info['plugin_site']['remaining'],
            'token_used'            => (int)$limit_info['token']['used'],
            'token_limit'           => (int)$limit_info['token']['limit'],
            'token_remaining'       => (int)$limit_info['token']['remaining'],
            'can_download'          => (bool)($limit_info['plugin_site']['remaining'] > 0 && $limit_info['token']['remaining'] > 0)
        ]
    ];
}

$repository_name = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'repository_name'")->fetchColumn() ?: 'Plugin Repository';

// EXTREMELY IMPORTANT: Output MUST match the requested structure EXACTLY
echo json_encode([
    'repository_name'  => $repository_name,
    'token_name'       => $token['name'],
    'expires_at'       => $token['expires_at'],
    'plugins'          => array_values($filtered_plugins)
]);
