<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/csrf.php';

Auth::requireAdmin();

$action = $_REQUEST['action'] ?? '';
$csrf_token = $_REQUEST['csrf_token'] ?? '';

if (!CSRF::verifyToken($csrf_token)) {
    header("Location: subscriptions.php?msg=error&reason=csrf");
    exit;
}

try {
    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $user_id = (int)$_POST['user_id'];
        $amount = (float)$_POST['amount'];
        $due_date = $_POST['due_date'];
        $type = $_POST['type'];

        $stmt = $pdo->prepare("INSERT INTO invoices (user_id, amount, due_date, type, status) VALUES (?, ?, ?, ?, 'pending')");
        $stmt->execute([$user_id, $amount, $due_date, $type]);

        header("Location: subscriptions.php?msg=created");
        exit;
    }

    if ($action === 'pay') {
        $id = (int)$_GET['id'];
        
        // Start transaction
        $pdo->beginTransaction();

        // Get invoice details
        $stmt = $pdo->prepare("SELECT user_id, status FROM invoices WHERE id = ?");
        $stmt->execute([$id]);
        $invoice = $stmt->fetch();

        if ($invoice && $invoice['status'] === 'pending') {
            // Update Invoice
            $stmt = $pdo->prepare("UPDATE invoices SET status = 'paid', paid_at = NOW() WHERE id = ?");
            $stmt->execute([$id]);

            // Update User Expiration
            $stmt = $pdo->prepare("UPDATE users SET access_expires_at = 
                                    CASE 
                                        WHEN access_expires_at IS NULL OR access_expires_at < NOW() THEN DATE_ADD(NOW(), INTERVAL 30 DAY)
                                        ELSE DATE_ADD(access_expires_at, INTERVAL 30 DAY)
                                    END 
                                    WHERE id = ?");
            $stmt->execute([$invoice['user_id']]);

            // If recurring, generate next one for 30 days after due_date
            $stmt = $pdo->prepare("SELECT type, amount, due_date, user_id FROM invoices WHERE id = ?");
            $stmt->execute([$id]);
            $current = $stmt->fetch();

            if ($current['type'] === 'recurring') {
                $next_due = date('Y-m-d', strtotime($current['due_date'] . ' + 30 days'));
                $stmt = $pdo->prepare("INSERT INTO invoices (user_id, amount, due_date, type, status) VALUES (?, ?, ?, 'recurring', 'pending')");
                $stmt->execute([$current['user_id'], $current['amount'], $next_due]);
            }

            $pdo->commit();
            header("Location: subscriptions.php?msg=paid");
        } else {
            $pdo->rollBack();
            header("Location: subscriptions.php?msg=error");
        }
        exit;
    }

    if ($action === 'cancel') {
        $id = (int)$_GET['id'];
        $stmt = $pdo->prepare("UPDATE invoices SET status = 'cancelled' WHERE id = ? AND status = 'pending'");
        $stmt->execute([$id]);
        header("Location: subscriptions.php?msg=cancelled");
        exit;
    }

    if ($action === 'delete') {
        $id = (int)$_GET['id'];
        $stmt = $pdo->prepare("DELETE FROM invoices WHERE id = ? AND status != 'paid'");
        $stmt->execute([$id]);
        header("Location: subscriptions.php?msg=deleted");
        exit;
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header("Location: subscriptions.php?msg=error&detail=" . urlencode($e->getMessage()));
    exit;
}
