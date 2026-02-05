<?php
/**
 * Mercado Pago Webhook Handler
 * Processes payment notifications and updates invoices/user access
 */

require_once '../../includes/db.php';

// Get notification parameters
$id = $_GET['id'] ?? null;
$topic = $_GET['topic'] ?? null;

if ($topic === 'payment' && $id) {
    // 1. Get payment details from Mercado Pago
    $accessToken = MP_ACCESS_TOKEN;
    if (empty($accessToken)) {
        error_log("MP Webhook Error: MP_ACCESS_TOKEN not configured.");
        die("Config error");
    }

    $ch = curl_init("https://api.mercadopago.com/v1/payments/$id");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken"
    ]);
    
    $response = curl_exec($ch);
    $payment_data = json_decode($response, true);
    curl_close($ch);

    if (isset($payment_data['status']) && $payment_data['status'] === 'approved') {
        $invoice_id = $payment_data['external_reference']; // We pass invoice ID as external_reference
        
        if ($invoice_id) {
            try {
                // Check if invoice exists and is pending
                $stmt = $pdo->prepare("SELECT id, user_id, status, type, amount, due_date FROM invoices WHERE id = ?");
                $stmt->execute([$invoice_id]);
                $invoice = $stmt->fetch();

                if ($invoice && $invoice['status'] === 'pending') {
                    $pdo->beginTransaction();

                    // Update Invoice to Paid
                    $stmt = $pdo->prepare("UPDATE invoices SET status = 'paid', paid_at = NOW() WHERE id = ?");
                    $stmt->execute([$invoice_id]);

                    // Renew User Access
                    $stmt = $pdo->prepare("UPDATE users SET access_expires_at = 
                                            CASE 
                                                WHEN access_expires_at IS NULL OR access_expires_at < NOW() THEN DATE_ADD(NOW(), INTERVAL 30 DAY)
                                                ELSE DATE_ADD(access_expires_at, INTERVAL 30 DAY)
                                            END 
                                            WHERE id = ?");
                    $stmt->execute([$invoice['user_id']]);

                    // If recurring, generate next one
                    if ($invoice['type'] === 'recurring') {
                        $next_due = date('Y-m-d', strtotime($invoice['due_date'] . ' + 30 days'));
                        $stmt = $pdo->prepare("INSERT INTO invoices (user_id, amount, due_date, type, status) VALUES (?, ?, ?, 'recurring', 'pending')");
                        $stmt->execute([$invoice['user_id'], $invoice['amount'], $next_due]);
                    }

                    $pdo->commit();
                    error_log("MP Webhook: Payment $id approved for Invoice $invoice_id. Access renewed.");
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log("MP Webhook Database Error: " . $e->getMessage());
            }
        }
    }
}

// Always respond 200 to Mercado Pago
http_response_code(200);
echo "OK";
