<?php
try {
    require_once '../includes/db.php';
    require_once '../includes/auth.php';
    require_once '../includes/csrf.php';
    require_once '../includes/helpers.php';

    Auth::requireLogin();
    
    $user_id = $_SESSION['user_id'];

    // Fetch user's invoices
    $stmt = $pdo->prepare("SELECT * FROM invoices WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $invoices = $stmt->fetchAll();

} catch (Exception $e) {
    die("Erro: " . $e->getMessage());
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="h4 font-weight-bold mb-0">Minhas Faturas</h2>
        <p class="text-muted small mb-0">Visualize seu histórico de pagamentos e faturas em aberto.</p>
    </div>
</div>

<?php
// Check for expiration alert
$stmt = $pdo->prepare("SELECT access_expires_at FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$access_expires_at = $stmt->fetchColumn();

if ($access_expires_at) {
    $exp_time = strtotime($access_expires_at);
    $is_expired = $exp_time < time();
    $days_left = ceil(($exp_time - time()) / 86400);
    
    if ($is_expired) {
        echo '<div class="alert alert-danger mb-4" style="background: #fef2f2; border: 1px solid #fee2e2; color: #991b1b; padding: 15px; border-radius: 8px; display: flex; align-items: center; gap: 12px;">
                <i class="fas fa-exclamation-triangle" style="font-size: 20px;"></i>
                <div>
                    <strong>Sua assinatura expirou!</strong> Pague uma fatura pendente para reativar seu acesso total.
                </div>
              </div>';
    } elseif ($days_left <= 7) {
        echo '<div class="alert alert-warning mb-4" style="background: #fffbeb; border: 1px solid #fef3c7; color: #92400e; padding: 15px; border-radius: 8px; display: flex; align-items: center; gap: 12px;">
                <i class="fas fa-clock" style="font-size: 20px;"></i>
                <div>
                    <strong>Atenção:</strong> Seu acesso expira em ' . $days_left . ' dias. Certifique-se de quitar suas faturas para evitar interrupções.
                </div>
              </div>';
    }
}
?>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th class="px-4">ID</th>
                        <th>Valor</th>
                        <th>Vencimento</th>
                        <th>Tipo</th>
                        <th>Status</th>
                        <th>Data de Pagamento</th>
                        <th class="text-right">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="7" class="text-center py-5">Nenhuma fatura encontrada.</td></tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr>
                                <td class="px-4 text-muted">#<?php echo $invoice['id']; ?></td>
                                <td class="font-weight-bold">R$ <?php echo number_format($invoice['amount'], 2, ',', '.'); ?></td>
                                <td>
                                    <?php 
                                    $due = strtotime($invoice['due_date']);
                                    $class = ($invoice['status'] == 'pending' && $due < time()) ? 'text-danger font-weight-bold' : '';
                                    echo "<span class='$class'>" . date('d/m/Y', $due) . "</span>";
                                    ?>
                                </td>
                                <td>
                                    <?php if($invoice['type'] == 'recurring'): ?>
                                        <span class="badge badge-info"><i class="fas fa-sync-alt mr-1"></i> Recorrente</span>
                                    <?php else: ?>
                                        <span class="badge badge-light">Único</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php 
                                    $status_map = [
                                        'pending' => ['badge-warning', 'Pendente'],
                                        'paid' => ['badge-success', 'Pago'],
                                        'cancelled' => ['badge-secondary', 'Cancelado'],
                                        'expired' => ['badge-danger', 'Expirado']
                                    ];
                                    $s = $status_map[$invoice['status']] ?? ['badge-light', 'Desconhecido'];
                                    ?>
                                    <span class="badge <?php echo $s[0]; ?>"><?php echo $s[1]; ?></span>
                                </td>
                                <td class="small text-muted">
                                    <?php echo $invoice['paid_at'] ? date('d/m/Y H:i', strtotime($invoice['paid_at'])) : '-'; ?>
                                </td>
                                <td class="text-right">
                                    <?php if ($invoice['status'] == 'pending'): ?>
                                        <button type="button" onclick="payWithMercadoPago(<?php echo $invoice['id']; ?>)" class="btn btn-sm btn-primary" id="btn-pay-<?php echo $invoice['id']; ?>">
                                            <i class="fas fa-credit-card mr-1"></i> Pagar Agora
                                        </button>
                                    <?php elseif ($invoice['status'] == 'paid'): ?>
                                        <button class="btn btn-sm btn-success" disabled style="cursor: default; opacity: 1;">
                                            <i class="fas fa-check-circle mr-1"></i> Pago
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted small">---</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
async function payWithMercadoPago(invoiceId) {
    const btn = document.getElementById('btn-pay-' + invoiceId);
    const originalHtml = btn.innerHTML;
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Processando...';

    try {
        const response = await fetch('pay_invoice.php?invoice_id=' + invoiceId);
        const data = await response.json();

        if (data.url) {
            window.location.href = data.url;
        } else {
            alert('Erro: ' + (data.error || 'Não foi possível gerar o link de pagamento.'));
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    } catch (e) {
        alert('Erro ao conectar com o servidor.');
        btn.disabled = false;
        btn.innerHTML = originalHtml;
    }
}
</script>

<?php include '../includes/footer.php'; ?>
