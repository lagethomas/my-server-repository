<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/csrf.php';

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CSRF::verifyToken($_POST['csrf_token'])) {
        die("CSRF Error");
    }

    $id = (int)$_POST['id'];
    $name = htmlspecialchars($_POST['name'] ?? '');
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $role = $_POST['role']; // From select enum
    $password = $_POST['password'] ?? ''; // Add password extraction
    // New Fields
    $token_limit = (int)($_POST['token_limit'] ?? 1);
    $site_url = htmlspecialchars($_POST['site_url'] ?? '');
    $access_expires_at = $_POST['access_expires_at'] ?? null;
    if (empty($access_expires_at)) $access_expires_at = null; // Ensure null if empty string
    $client_license_id = $_POST['client_license_id'] ?? null;
    if (empty($client_license_id)) $client_license_id = null;

    // Function to run query with auto-migration retry
    function execute_with_migration($pdo, $sql, $params) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        } catch (PDOException $e) {
            // Check for "Unknown column" error (Code: 42S22)
            if ($e->getCode() == '42S22') {
                // Auto-Migrate: Add missing columns
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN token_limit INT DEFAULT 1");
                } catch(Exception $ex) {}
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN site_url VARCHAR(255)");
                } catch(Exception $ex) {}
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN access_expires_at DATETIME NULL");
                } catch(Exception $ex) {}
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN client_license_id INT DEFAULT NULL");
                } catch(Exception $ex) {}
                
                // Retry the original query
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
            } else {
                throw $e;
            }
        }
    }

    if ($id > 0) {
        // Update user
        $sql = "UPDATE users SET name = ?, email = ?, role = ?, token_limit = ?, site_url = ?, access_expires_at = ?, client_license_id = ? WHERE id = ?";
        $params = [$name, $email, $role, $token_limit, $site_url, $access_expires_at, $client_license_id, $id];
        
        execute_with_migration($pdo, $sql, $params);

        if (!empty($password)) {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashedPassword, $id]);
        }
    } else {
        // New user
        if (empty($password)) {
            die("Senha é obrigatória para novos usuários.");
        }
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        try {
            $sql = "INSERT INTO users (name, email, role, password, token_limit, site_url, access_expires_at, client_license_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $params = [$name, $email, $role, $hashedPassword, $token_limit, $site_url, $access_expires_at, $client_license_id];
            execute_with_migration($pdo, $sql, $params);
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                die("Este e-mail já está sendo utilizado.");
            }
            throw $e;
        }
    }

    $action_msg = ($id > 0) ? 'updated' : 'created';
    header("Location: users.php?msg=$action_msg");
    exit;

} elseif (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    if (!CSRF::verifyToken($_GET['csrf_token'] ?? '')) die("CSRF Error");
    
    $id = (int)$_GET['id'];

    // Avoid self-deletion
    if ($id === $_SESSION['user_id']) {
        die("Você não pode excluir o seu próprio usuário.");
    }

    // Check if user is Administrator
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    
    if ($user && $user['role'] === 'Administrador') {
        die("Administradores não podem ser deletados.");
    }

    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$id]);

    header("Location: users.php?msg=deleted");
    exit;
}

header("Location: users.php");
exit;
