<?php
/**
 * Authentication management
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Auth {
    /**
     * Check if user is logged in
     */
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }

    /**
     * Check if user is an administrator
     */
    public static function isAdmin() {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'Administrador';
    }

    /**
     * Redirect if not logged in
     */
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            $is_subfolder = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false || strpos($_SERVER['PHP_SELF'], '/api/') !== false || strpos($_SERVER['PHP_SELF'], '/app/') !== false);
            $prefix = $is_subfolder ? '../' : '';
            header("Location: {$prefix}login.php");
            exit;
        }

        // Refresh session data
        global $pdo;
        if (isset($pdo) && isset($_SESSION['user_id'])) {
            try {
                $stmt = $pdo->prepare("SELECT id, name, email, role, site_url, token_limit, access_expires_at FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
            } catch (Exception $e) {
                // If columns missing, fallback
                $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
            }
            
            if ($user) {
                // Check Expiration
                if ($user['role'] !== 'Administrador') {
                    $is_expired = (!empty($user['access_expires_at']) && strtotime($user['access_expires_at']) < time());
                    if ($is_expired) {
                        $_SESSION['user_expired'] = true;
                        
                        $allowed_pages = ['invoices.php', 'pay_invoice.php'];
                        $current_page = basename($_SERVER['PHP_SELF']);
                        
                        if (!in_array($current_page, $allowed_pages)) {
                            $is_subfolder = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false || strpos($_SERVER['PHP_SELF'], '/api/') !== false || strpos($_SERVER['PHP_SELF'], '/app/') !== false);
                            $prefix = $is_subfolder ? '../' : '';
                            header("Location: {$prefix}app/invoices.php");
                            exit;
                        }
                    } else {
                        unset($_SESSION['user_expired']);
                    }
                } else {
                    unset($_SESSION['user_expired']);
                }

                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_site_url'] = $user['site_url'] ?? '';
                $_SESSION['user_token_limit'] = $user['token_limit'] ?? 1;
            } else {
                self::logout();
            }
        }
    }

    /**
     * Redirect if not admin
     */
    public static function requireAdmin() {
        self::requireLogin();
        if (!self::isAdmin()) {
            header("Location: index.php");
            exit;
        }
    }

    /**
     * Login user
     */
    public static function login($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'] ?? 'Repository Manager';
    }

    /**
     * Logout user
     */
    public static function logout($reason = null) {
        session_unset();
        session_destroy();
        $is_subfolder = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false || strpos($_SERVER['PHP_SELF'], '/api/') !== false || strpos($_SERVER['PHP_SELF'], '/app/') !== false);
        $prefix = $is_subfolder ? '../' : '';
        
        $url = "{$prefix}login.php";
        if ($reason === 'expired') {
            $url .= "?expired=1";
        }
        
        header("Location: $url");
        exit;
    }
}
