<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/csrf.php';

Auth::requireLogin();

$user_id = $_SESSION['user_id'];
$is_admin = Auth::isAdmin();

// Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CSRF::verifyToken($_POST['csrf_token'] ?? '')) die("CSRF Error");

    if ($_POST['action'] === 'generate' || $_POST['action'] === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = htmlspecialchars($_POST['name']);
        $status = $_POST['status'];
        $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;
        $allowed_domains = htmlspecialchars($_POST['allowed_domains']);
        $allowed_plugins = htmlspecialchars($_POST['allowed_plugins']);
        $limit_per_site = (int)$_POST['limit_per_site'];
        $limit_total = (int)$_POST['limit_total'];
        $connection_limit = (int)$_POST['connection_limit']; // Max Sites
        
        // Admin optional fields
        $is_master = 0;
        $admin_plugins = '';
        if ($is_admin) {
            $is_master = isset($_POST['is_master']) ? 1 : 0;
            $admin_plugins = htmlspecialchars($_POST['admin_plugins'] ?? '');
        }

        if ($_POST['action'] === 'generate') {
            // Check Token Limit (non-admins only, or everyone? User said "when I create user I set limit". Admins manage users. Let's apply to non-admins or everyone. Applying to everyone is safer logic based on DB, but Admins usually bypass. Let's apply to all but maybe Admins set their own limit to high).
            // Actually, usually Admins are superusers. Let's exempt admins to avoid locking them out if I messed up the column update.
            if (!$is_admin) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM api_tokens WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $current_count = $stmt->fetchColumn();
                
                // Fetch limit from DB to be sure
                try {
                    $l_stmt = $pdo->prepare("SELECT token_limit FROM users WHERE id = ?");
                    $l_stmt->execute([$user_id]);
                    $limit = $l_stmt->fetchColumn();
                } catch (Exception $e) {
                    $limit = 1; // Default if column missing
                }
                if ($limit === false || $limit === null) $limit = 1;

                if ($current_count >= $limit) {
                    header("Location: tokens.php?msg=limit_exceeded&limit=$limit&tab=" . ($_POST['tab'] ?? 'meus'));
                    exit;
                }
            }

            $secret = bin2hex(random_bytes(32));
            $stmt = $pdo->prepare("INSERT INTO api_tokens (user_id, name, secret, is_master, admin_plugins, limit_total, limit_per_site, connection_limit, allowed_domains, allowed_plugins, status, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $name, $secret, $is_master, $admin_plugins, $limit_total, $limit_per_site, $connection_limit, $allowed_domains, $allowed_plugins, $status, $expires_at]);
            
            require_once APP_ROOT . '/includes/error_handler.php';
            logMessage("Token generated: $name by user $user_id", 'TOKEN_ACTION');
        } else {
            // Check ownership
            if ($is_admin) {
                $check = $pdo->prepare("SELECT id FROM api_tokens WHERE id = ?");
                $check->execute([$id]);
            } else {
                $check = $pdo->prepare("SELECT id FROM api_tokens WHERE id = ? AND user_id = ?");
                $check->execute([$id, $user_id]);
            }
            if (!$check->fetch()) die("Access Denied");

            $sql = "UPDATE api_tokens SET name=?, status=?, expires_at=?, allowed_domains=?, allowed_plugins=?, limit_total=?, limit_per_site=?, connection_limit=?";
            $params = [$name, $status, $expires_at, $allowed_domains, $allowed_plugins, $limit_total, $limit_per_site, $connection_limit];
            
            if ($is_admin) {
                $sql .= ", is_master=?, admin_plugins=?";
                $params[] = $is_master;
                $params[] = $admin_plugins;
            }
            
            $sql .= " WHERE id=?";
            $params[] = $id;
            
            $pdo->prepare($sql)->execute($params);
            
            require_once APP_ROOT . '/includes/error_handler.php';
            logMessage("Token updated: $name (ID: $id) by user $user_id", 'TOKEN_ACTION');
        }
        $tab = $_POST['tab'] ?? 'meus';
        $action_msg = ($_POST['action'] === 'generate') ? 'created' : 'updated';
        header("Location: tokens.php?msg=$action_msg&tab=" . $tab);
        exit;
    }

    // AJAX Action: Fetch Sites
    if ($_POST['action'] === 'fetch_sites') {
        $id = (int)$_POST['id'];
        
        // Ownership check
        if (!$is_admin) {
            $stmt = $pdo->prepare("SELECT id FROM api_tokens WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $user_id]);
            if (!$stmt->fetch()) {
                echo json_encode(['success' => false, 'error' => 'Permission denied']);
                exit;
            }
        }

        $stmt = $pdo->prepare("SELECT * FROM connected_sites WHERE token_id = ? ORDER BY last_access DESC");
        $stmt->execute([$id]);
        $sites = $stmt->fetchAll();
        
        echo json_encode(['success' => true, 'sites' => $sites]);
        exit;
    }

    // AJAX Action: Disconnect Site
    if ($_POST['action'] === 'disconnect_site') {
        $id = (int)$_POST['id'];
        $site_url = $_POST['site_url'];

        // Ownership check
        if (!$is_admin) {
            $stmt = $pdo->prepare("SELECT id FROM api_tokens WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $user_id]);
            if (!$stmt->fetch()) {
                echo json_encode(['success' => false, 'error' => 'Permission denied']);
                exit;
            }
        }

        $stmt = $pdo->prepare("DELETE FROM connected_sites WHERE token_id = ? AND site_url = ?");
        $stmt->execute([$id, $site_url]);
        
        echo json_encode(['success' => true]);
        exit;
    }
}

if ($_GET['action'] === 'delete') {
    if (!CSRF::verifyToken($_GET['csrf_token'] ?? '')) die("CSRF Error");
    $id = (int)$_GET['id'];
    $tab = $_GET['tab'] ?? 'meus';

    if ($is_admin) {
        $stmt = $pdo->prepare("DELETE FROM api_tokens WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("DELETE FROM api_tokens WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user_id]);
    }
    
    require_once APP_ROOT . '/includes/error_handler.php';
    logMessage("Token deleted (ID: $id) by user $user_id", 'TOKEN_ACTION');
    
    header("Location: tokens.php?msg=deleted&tab=" . $tab);
    exit;
}
