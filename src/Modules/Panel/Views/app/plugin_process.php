<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/csrf.php';

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CSRF::verifyToken($_POST['csrf_token'])) {
        die("Token CSRF inválido.");
    }

    $id = (int)$_POST['id'];
    $name = sanitize_text_field($_POST['name'] ?? '');
    $slug = sanitize_text_field($_POST['slug'] ?? '');
    $version = sanitize_text_field($_POST['version'] ?? '');
    $author_name = sanitize_text_field($_POST['author_name'] ?? '');
    $author_url = sanitize_text_field($_POST['author_url'] ?? '');
    $status = $_POST['status'] === 'publish' ? 'publish' : 'draft';
    $allowed_tokens = sanitize_text_field($_POST['allowed_tokens'] ?? '');
    $user_id = $_SESSION['user_id'];

    // Basic validation
    if (empty($name) || empty($slug) || empty($version)) {
        die("Campos obrigatórios faltando.");
    }

    // Handle File Upload
    $file_path = null;
    if (isset($_FILES['plugin_file']) && $_FILES['plugin_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = APP_ROOT . '/uploads/plugins/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $tmp_name = $_FILES['plugin_file']['tmp_name'];
        $original_name = $_FILES['plugin_file']['name'];
        $ext = pathinfo($original_name, PATHINFO_EXTENSION);

        if (strtolower($ext) !== 'zip') {
            die("Apenas arquivos .zip são permitidos.");
        }

        // Secure file name: slug-version-hash.zip
        $hash = bin2hex(random_bytes(4));
        $new_name = $slug . '-' . str_replace('.', '-', $version) . '-' . $hash . '.zip';
        $dest = $upload_dir . $new_name;

        if (move_uploaded_file($tmp_name, $dest)) {
            $file_path = 'uploads/plugins/' . $new_name;
            
            // Handle Old Version: Move to Trash (Lixeira) instead of immediate deletion
            if ($id > 0) {
                $stmt = $pdo->prepare("SELECT * FROM plugins WHERE id = ?");
                $stmt->execute([$id]);
                $old = $stmt->fetch();
                if ($old && $old['file_path'] && file_exists(APP_ROOT . '/' . $old['file_path'])) {
                    // Create a 'discarded' version in the plugins table marked as deleted
                    // This allows it to show up in the Trash and be cleaned up after 15 days by cron
                    $stmt_trash = $pdo->prepare("INSERT INTO plugins (name, slug, version, file_path, author_id, author_name, author_url, allowed_tokens, status, deleted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                    $stmt_trash->execute([
                        $old['name'] . ' (v' . $old['version'] . ' - Substituído)',
                        $old['slug'] . '-old-' . time(),
                        $old['version'],
                        $old['file_path'],
                        $old['author_id'],
                        $old['author_name'],
                        $old['author_url'],
                        $old['allowed_tokens'],
                        'draft' // Mark as draft so it doesn't show in API
                    ]);
                }
            }
        }
    }

    try {
        if ($id > 0) {
            // Update
            $sql = "UPDATE plugins SET name = ?, slug = ?, version = ?, author_name = ?, author_url = ?, status = ?, allowed_tokens = ?";
            $params = [$name, $slug, $version, $author_name, $author_url, $status, $allowed_tokens];
            
            if ($file_path) {
                $sql .= ", file_path = ?";
                $params[] = $file_path;
            }
            
            $sql .= " WHERE id = ?";
            if (!Auth::isAdmin()) {
                $sql .= " AND author_id = ?";
                $params[] = $id;
                $params[] = $user_id;
            } else {
                $params[] = $id;
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            header("Location: plugins.php?msg=updated&tab=" . ($_GET['tab'] ?? 'meus'));
            exit;
        } else {
            // Insert
            $stmt = $pdo->prepare("INSERT INTO plugins (name, slug, version, file_path, author_id, author_name, author_url, allowed_tokens, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $slug, $version, $file_path, $user_id, $author_name, $author_url, $allowed_tokens, $status]);
            header("Location: plugins.php?msg=created&tab=" . ($_GET['tab'] ?? 'meus'));
            exit;
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            header("Location: plugins.php?msg=error_duplicate&tab=" . ($_GET['tab'] ?? 'meus'));
            exit;
        }
        die("Erro ao processar plugin: " . $e->getMessage());
    }

} elseif (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    if (!CSRF::verifyToken($_GET['csrf_token'] ?? '')) die("CSRF Error");
    
    $id = (int)$_GET['id'];
    $user_id = $_SESSION['user_id'];

    // Verify ownership
    if (Auth::isAdmin()) {
        $stmt = $pdo->prepare("SELECT file_path FROM plugins WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("SELECT file_path FROM plugins WHERE id = ? AND author_id = ?");
        $stmt->execute([$id, $user_id]);
    }
    
    $plugin = $stmt->fetch();
    if ($plugin) {
        // Delete file
        if ($plugin['file_path'] && file_exists(APP_ROOT . '/' . $plugin['file_path'])) {
            @unlink(APP_ROOT . '/' . $plugin['file_path']);
        }
        
        // Excluir Plugin (Soft Delete)
        $stmt = $pdo->prepare("UPDATE plugins SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$id]);
        
        header("Location: plugins.php?msg=deleted");
        exit;
    }
}

function sanitize_text_field($str) {
    return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

header("Location: plugins.php");
exit;
