<?php
try {
    require_once '../includes/db.php';
    require_once '../includes/auth.php';
    require_once '../includes/csrf.php';
    require_once '../includes/helpers.php';

    Auth::requireAdmin();

    // Fetch invoices with user info
    $stmt = $pdo->query("SELECT i.*, u.name as user_name, u.email as user_email 
                         FROM invoices i 
                         JOIN users u ON i.user_id = u.id 
                         ORDER BY i.created_at DESC");
    $invoices = $stmt->fetchAll();

    // Fetch all users for the "New Invoice" dropdown
    $stmt = $pdo->query("SELECT id, name, email FROM users WHERE role != 'Administrador' ORDER BY name ASC");
    $clients = $stmt->fetchAll();

    $csrf_token = CSRF::generateToken();
} catch (Exception $e) {
    die("Erro: " . $e->getMessage());
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="h4 font-weight-bold mb-0">Gestão de Assinaturas e Faturas</h2>
        <p class="text-muted small mb-0">Controle cobranças e expiração de acesso dos clientes.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openInvoiceModal()">
        <i class="fas fa-plus-circle"></i> Nova Fatura
    </button>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th class="px-4">ID</th>
                        <th>Cliente</th>
                        <th>Valor</th>
                        <th>Vencimento</th>
                        <th>Tipo</th>
                        <th>Status</th>
                        <th>Data de Pagamento</th>
                        <th class="text-right">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="8" class="text-center py-5">Nenhuma fatura encontrada.</td></tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr>
                                <td class="px-4 text-muted">#<?php echo $invoice['id']; ?></td>
                                <td>
                                    <div class="font-weight-bold"><?php echo htmlspecialchars($invoice['user_name']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($invoice['user_email']); ?></div>
                                </td>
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
                                        <button type="button" onclick="markAsPaid(<?php echo $invoice['id']; ?>)" class="btn btn-sm btn-success" title="Marcar como Pago">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button type="button" onclick="cancelInvoice(<?php echo $invoice['id']; ?>)" class="btn btn-sm btn-light border text-danger" title="Cancelar Fatura">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($invoice['status'] != 'paid'): ?>
                                        <button type="button" onclick="deleteInvoice(<?php echo $invoice['id']; ?>)" class="btn btn-sm btn-light border text-muted" title="Excluir Registro">
                                            <i class="fas fa-trash"></i>
                                        </button>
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

<!-- Invoice Modal -->
<div id="invoiceModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Criar Nova Fatura</h2>
            <button type="button" class="modal-close" onclick="closeModal('invoiceModal')">&times;</button>
        </div>
        <form action="subscription_process.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                
                <div class="wam-input-group">
                    <label>Cliente / Usuário</label>
                    <select name="user_id" required>
                        <option value="">Selecione um cliente...</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?php echo $client['id']; ?>">
                                <?php echo htmlspecialchars($client['name']); ?> (<?php echo htmlspecialchars($client['email']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Valor (R$)</label>
                            <input type="number" name="amount" step="0.01" value="0.00" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Vencimento</label>
                            <input type="date" name="due_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                </div>

                <div class="wam-input-group">
                    <label>Tipo de Fatura</label>
                    <div class="d-flex gap-4 mt-2">
                        <label class="d-flex align-items-center gap-2" style="cursor: pointer;">
                            <input type="radio" name="type" value="single" checked> Fatura Única
                        </label>
                        <label class="d-flex align-items-center gap-2" style="cursor: pointer;">
                            <input type="radio" name="type" value="recurring"> Recorrência (Mensal)
                        </label>
                    </div>
                    <small class="text-muted mt-2 d-block">Faturas recorrentes facilitarão a renovação futura.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('invoiceModal')">Cancelar</button>
                <button type="submit" class="btn btn-primary">Gerar Fatura</button>
            </div>
        </form>
    </div>
</div>

<script>
function openInvoiceModal() {
    openModal('invoiceModal');
}

function markAsPaid(id) {
    if (confirm('Marcar esta fatura como paga e renovar 30 dias de acesso do cliente?')) {
        window.location.href = 'subscription_process.php?action=pay&id=' + id + '&csrf_token=<?php echo $csrf_token; ?>';
    }
}

function cancelInvoice(id) {
    if (confirm('Deseja cancelar esta fatura?')) {
        window.location.href = 'subscription_process.php?action=cancel&id=' + id + '&csrf_token=<?php echo $csrf_token; ?>';
    }
}

function deleteInvoice(id) {
    if (confirm('Tem certeza que deseja excluir permanentemente este registro de fatura?')) {
        window.location.href = 'subscription_process.php?action=delete&id=' + id + '&csrf_token=<?php echo $csrf_token; ?>';
    }
}

// Notification system
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const msg = urlParams.get('msg');
    
    if (msg && typeof wamShowNotification === 'function') {
        const messages = {
            'created': 'Fatura criada com sucesso!',
            'paid': 'Fatura marcada como paga e acesso renovado!',
            'cancelled': 'Fatura cancelada.',
            'deleted': 'Registro de fatura removido.',
            'error': 'Ocorreu um erro ao processar a solicitação.'
        };
        if (messages[msg]) {
            wamShowNotification(msg === 'error' ? 'error' : 'success', messages[msg]);
            window.history.replaceState({}, document.title, window.location.pathname);
        }
    }
});
</script>

<?php include '../includes/footer.php'; ?>
