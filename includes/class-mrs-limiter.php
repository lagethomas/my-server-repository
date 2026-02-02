<?php
/**
 * Standalone Download Limiter
 * Ported from MRS_Download_Limiter (WordPress Version)
 */
require_once 'transients.php';

class MRS_Limiter {
    
    public function check_limit($plugin_id, $token_secret, $site_url) {
        global $pdo;
        
        // Fetch Token and Global Settings
        $stmt = $pdo->prepare("SELECT * FROM api_tokens WHERE secret = ? AND status = 'active'");
        $stmt->execute([$token_secret]);
        $token = $stmt->fetch();
        
        if (!$token) return ['allowed' => true]; 

        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'global_limit_%'");
        $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $max_site = (int)($token['limit_per_site'] ?: ($settings['global_limit_per_site'] ?? 10));
        $max_token = (int)($token['limit_total'] ?: ($settings['global_limit_per_token'] ?? 100));

        $today = date('Y-m-d');
        $site_host = parse_url($site_url, PHP_URL_HOST) ?: $site_url;

        // 1. Check Site/Plugin/Token limit
        $ps_key = "dl_limit_ps_" . md5($plugin_id . "_" . $site_host . "_" . $token_secret . "_" . $today);
        $ps_data = Transient::get($ps_key);
        $ps_count = is_array($ps_data) ? (int)($ps_data['count'] ?? 0) : (int)$ps_data;

        if ($ps_count >= $max_site) {
            return [
                'allowed' => false,
                'reason' => "Limite diário por site excedido ($ps_count/$max_site).",
                'type' => 'plugin_site'
            ];
        }

        // 2. Check Global Token limit
        $t_key = "dl_limit_token_" . md5($token_secret . "_" . $today);
        $t_data = Transient::get($t_key);
        $t_count = is_array($t_data) ? (int)($t_data['count'] ?? 0) : (int)$t_data;

        if ($t_count >= $max_token) {
            return [
                'allowed' => false,
                'reason' => "Limite diário do token excedido ($t_count/$max_token).",
                'type' => 'token'
            ];
        }

        return ['allowed' => true];
    }

    public function record_download($plugin_id, $token_secret, $site_url) {
        global $pdo;
        $today = date('Y-m-d');
        $site_host = parse_url($site_url, PHP_URL_HOST) ?: $site_url;
        $seconds_to_midnight = strtotime('tomorrow') - time();

        // 1. Get Token & Plugin Details for Metadata
        $stmt = $pdo->prepare("SELECT id, name FROM api_tokens WHERE secret = ?");
        $stmt->execute([$token_secret]);
        $token = $stmt->fetch();
        
        $stmt = $pdo->prepare("SELECT name FROM plugins WHERE id = ?");
        $stmt->execute([$plugin_id]);
        $plugin_name = $stmt->fetchColumn() ?: "Plugin #$plugin_id";

        if ($token) {
            // 2. Track Connected Site
            $stmt = $pdo->prepare("INSERT INTO connected_sites (token_id, site_url, site_host, last_access) 
                                   VALUES (?, ?, ?, NOW()) 
                                   ON DUPLICATE KEY UPDATE last_access = NOW()");
            $stmt->execute([$token['id'], $site_url, $site_host]);
        }

        // 3. Increment Transients (Daily Limits)
        $ps_key = "dl_limit_ps_" . md5($plugin_id . "_" . $site_host . "_" . $token_secret . "_" . $today);
        $ps_data = Transient::get($ps_key);
        $ps_count = is_array($ps_data) ? (int)($ps_data['count'] ?? 0) : (int)$ps_data;
        
        Transient::set($ps_key, [
            'count' => $ps_count + 1,
            'site'  => $site_url,
            'plugin'=> $plugin_name,
            'token' => $token['name'] ?? 'Desconhecido'
        ], $seconds_to_midnight);

        $t_key = "dl_limit_token_" . md5($token_secret . "_" . $today);
        $t_data = Transient::get($t_key);
        $t_count = is_array($t_data) ? (int)($t_data['count'] ?? 0) : (int)$t_data;

        Transient::set($t_key, [
            'count' => $t_count + 1,
            'token' => $token['name'] ?? 'Desconhecido'
        ], $seconds_to_midnight);
    }

    public function get_limit_info($plugin_id, $token_secret, $site_url) {
        global $pdo;
        
        // Fetch Token and Global Settings
        $stmt = $pdo->prepare("SELECT * FROM api_tokens WHERE secret = ?");
        $stmt->execute([$token_secret]);
        $token = $stmt->fetch();
        
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'global_limit_%'");
        $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $max_site = (int)($token['limit_per_site'] ?: ($settings['global_limit_per_site'] ?? 10));
        $max_token = (int)($token['limit_total'] ?: ($settings['global_limit_per_token'] ?? 100));

        $today = date('Y-m-d');
        $site_host = parse_url($site_url, PHP_URL_HOST) ?: $site_url;

        // Current counts
        $ps_key = "dl_limit_ps_" . md5($plugin_id . "_" . $site_host . "_" . $token_secret . "_" . $today);
        $ps_data = Transient::get($ps_key);
        $ps_count = is_array($ps_data) ? (int)($ps_data['count'] ?? 0) : (int)$ps_data;

        $t_key = "dl_limit_token_" . md5($token_secret . "_" . $today);
        $t_data = Transient::get($t_key);
        $t_count = is_array($t_data) ? (int)($t_data['count'] ?? 0) : (int)$t_data;

        return [
            'plugin_site' => [
                'used' => $ps_count,
                'limit' => $max_site,
                'remaining' => max(0, $max_site - $ps_count)
            ],
            'token' => [
                'used' => $t_count,
                'limit' => $max_token,
                'remaining' => max(0, $max_token - $t_count)
            ]
        ];
    }
}
