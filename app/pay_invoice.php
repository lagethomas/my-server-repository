<?php
/**
 * Mercado Pago Payment Link Generator
 * Creates a preference and returns the init_point
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';

Auth::requireLogin();

header('Content-Type: application/json');

// Safety Check for SITE_URL and MP Constants
if (!defined('SITE_URL')) {
    $proto = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') $proto = 'https';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = str_replace('/app/pay_invoice.php', '', $_SERVER['SCRIPT_NAME'] ?? '');
    define('SITE_URL', $proto . '://' . $host . rtrim($path, '/'));
}

if (!defined('MP_WEBHOOK_URL')) {
    define('MP_WEBHOOK_URL', SITE_URL . '/api/v1/webhook_mp.php');
}

$invoice_id = $_GET['invoice_id'] ?? null;
$user_id = $_SESSION['user_id'];

if (!$invoice_id) {
    echo json_encode(['error' => 'Fatura não informada']);
    exit;
}

try {
    // 1. Validate invoice belongs to user
    $stmt = $pdo->prepare("SELECT i.*, u.email, u.name FROM invoices i JOIN users u ON i.user_id = u.id WHERE i.id = ? AND i.user_id = ? AND i.status = 'pending'");
    $stmt->execute([$invoice_id, $user_id]);
    $invoice = $stmt->fetch();

    if (!$invoice) {
        echo json_encode(['error' => 'Fatura não encontrada ou já paga']);
        exit;
    }

    $accessToken = MP_ACCESS_TOKEN;
    if (empty($accessToken)) {
        error_log("MP Auth Error: Access Token is empty.");
        echo json_encode(['error' => 'Sistema de pagamento não configurado.']);
        exit;
    }

    // 2. Create Marketplace Preference
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') $protocol = 'https';
    
    $base_url = $protocol . "://" . $_SERVER['HTTP_HOST'];
    $webhook_url = MP_WEBHOOK_URL;
    
    if ($protocol !== 'https' && strpos($webhook_url, 'https://') === false) {
        $webhook_url = null;
    }

    // Split name for MP
    $name_parts = explode(' ', trim($invoice['name']), 2);
    $first_name = $name_parts[0];
    $last_name = $name_parts[1] ?? ' ';

    $data = [
        "items" => [
            [
                "title" => "Assinatura - Fatura #" . $invoice['id'],
                "quantity" => 1,
                "unit_price" => round((float)$invoice['amount'], 2),
                "currency_id" => "BRL"
            ]
        ],
        "payer" => [
            "name" => $first_name,
            "surname" => $last_name,
            "email" => $invoice['email']
        ],
        "external_reference" => (string)$invoice['id'],
        "back_urls" => [
            "success" => $base_url . "/app/invoices.php?msg=paid",
            "failure" => $base_url . "/app/invoices.php?msg=error",
            "pending" => $base_url . "/app/invoices.php"
        ],
        "auto_return" => "approved",
        "binary_mode" => true,
        "payment_methods" => [
            "excluded_payment_methods" => [
                ["id" => "amex"],
                ["id" => "diners"]
            ],
            "excluded_payment_types" => [
                ["id" => "ticket"]
            ],
            "installments" => 1
        ]
    ];

    if ($webhook_url) {
        $data["notification_url"] = $webhook_url;
    }

    $ch = curl_init("https://api.mercadopago.com/checkout/preferences");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "Authorization: Bearer $accessToken"
    ]);

    $response = curl_exec($ch);
    $preference = json_decode($response, true);
    curl_close($ch);

    if (isset($preference['init_point'])) {
        echo json_encode(['url' => $preference['init_point']]);
    } else {
        error_log("MP Preference Error: " . $response);
        echo json_encode(['error' => 'Erro ao gerar link de pagamento.']);
    }

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
