<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';

Auth::requireLogin();

if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $user_id = $_SESSION['user_id'];

    if (Auth::isAdmin()) {
        $stmt = $pdo->prepare("DELETE FROM client_licenses WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("DELETE FROM client_licenses WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user_id]);
    }
}

header("Location: licenses.php");
exit;
