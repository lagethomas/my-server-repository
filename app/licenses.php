<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/csrf.php';

Auth::requireLogin();

$user_id = $_SESSION['user_id'];
$is_admin = Auth::isAdmin();

// Active Tab Logic
$active_tab = $_GET['tab'] ?? 'meus';

// Fetch Client Licenses based on tab
if ($active_tab === 'meus') {
    $stmt = $pdo->prepare("SELECT l.*, u.name as owner_name FROM client_licenses l JOIN users u ON l.user_id = u.id WHERE l.user_id = ? ORDER BY l.created_at DESC");
    $stmt->execute([$user_id]);
} else {
    if (!$is_admin) {
        header("Location: licenses.php?tab=meus");
        exit;
    }
    $stmt = $pdo->prepare("SELECT l.*, u.name as owner_name FROM client_licenses l JOIN users u ON l.user_id = u.id WHERE l.user_id != ? ORDER BY l.created_at DESC");
    $stmt->execute([$user_id]);
}
$licenses = $stmt->fetchAll();

// Handle Actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!CSRF::verifyToken($_POST['csrf_token'])) die("CSRF Error");
    
    if ($_POST['action'] === 'generate') {
        $name = htmlspecialchars($_POST['name'] ?? 'Licença de Cliente');
        $secret = 'L-' . bin2hex(random_bytes(16));
        
        $stmt = $pdo->prepare("INSERT INTO client_licenses (user_id, name, secret) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $name, $secret]);
        header("Location: licenses.php?success=1&tab=meus");
        exit;
    }
    
    if ($_POST['action'] === 'update') {
        $id = (int)$_POST['id'];
        $name = htmlspecialchars($_POST['name']);
        
        if ($is_admin) {
            $stmt = $pdo->prepare("UPDATE client_licenses SET name = ? WHERE id = ?");
            $stmt->execute([$name, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE client_licenses SET name = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$name, $id, $user_id]);
        }
        header("Location: licenses.php?updated=1&tab=" . $active_tab);
        exit;
    }
}

// Handle Deletion (GET)
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    if (!CSRF::verifyToken($_GET['csrf_token'] ?? '')) die("CSRF Error");
    $id = (int)$_GET['id'];
    if ($is_admin) {
        $stmt = $pdo->prepare("DELETE FROM client_licenses WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("DELETE FROM client_licenses WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user_id]);
    }
    header("Location: licenses.php?deleted=1&tab=" . $active_tab);
    exit;
}

$csrf_token = CSRF::generateToken();
include '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<style>
.tab-link {
    padding: 15px 25px;
    border-bottom: 2px solid transparent;
    color: var(--text-light);
    font-weight: 600;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}
.tab-link:hover {
    color: var(--primary);
    background: #f8fafc;
}
.tab-link.active {
    border-bottom-color: var(--primary);
    color: var(--primary);
    background: #eff6ff;
}
.count-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f1f5f9;
    color: #64748b;
    font-size: 0.7rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 20px;
    margin-left: 8px;
    transition: all 0.3s ease;
    border: 1px solid #e2e8f0;
}
.tab-link.active .count-badge {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="h4 font-weight-bold mb-0">Tokens do Cliente</h2>
        <p class="text-muted small mb-0">Gerencie as licenças individuais para acesso aos plugins.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openLicenseModal()">
        <i class="fas fa-plus"></i> Novo Cliente
    </button>
</div>

<!-- Tabs Navigation -->
<div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); background: #fff; margin-bottom: 30px; border-radius: 12px 12px 0 0; overflow: hidden; padding-right: 15px;">
    <div style="display: flex;">
        <a href="?tab=meus" class="tab-link <?php echo $active_tab === 'meus' ? 'active' : ''; ?>">
            <i class="fas fa-user"></i> Meus clientes
            <?php if ($active_tab === 'meus'): ?>
                <span class="count-badge" id="license-counter"><?php echo count($licenses); ?></span>
            <?php endif; ?>
        </a>
        <?php if ($is_admin): ?>
        <a href="?tab=clientes" class="tab-link <?php echo $active_tab === 'clientes' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Clientes
            <?php if ($active_tab === 'clientes'): ?>
                <span class="count-badge" id="license-counter"><?php echo count($licenses); ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
    </div>
    <div style="position: relative; width: 250px;">
        <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.9rem;"></i>
        <input type="text" id="tableSearch" placeholder="Buscar nesta lista..." 
               style="width: 100%; padding: 8px 12px 8px 35px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 0.85rem; outline: none; transition: all 0.2s;">
    </div>
</div>

<div class="alert alert-info border-0 shadow-sm mb-4 small d-flex align-items-center gap-3" style="background: rgba(99, 102, 241, 0.05);">
    <i class="fas fa-info-circle text-primary h5 mb-0"></i>
    <div>
        <strong>Como utilizar:</strong> Copie o token do cliente abaixo e adicione na lista de "Tokens Permitidos" ao editar um plugin específico.
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th class="px-5 py-4"><?php echo $active_tab === 'meus' ? 'Identificação do Cliente' : 'Cliente / Proprietário'; ?></th>
                        <th class="py-4">Chave da Licença (Secret)</th>
                        <th class="py-4">Utilização (Downloads)</th>
                        <th class="py-4 text-right px-5">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($licenses)): ?>
                        <tr><td colspan="4" class="text-center py-5 text-muted">Ainda não foram gerados tokens nesta categoria.</td></tr>
                    <?php else: ?>
                        <?php foreach ($licenses as $license): ?>
                            <tr>
                                <td class="px-5 py-4 align-middle">
                                    <div class="font-weight-bold text-dark"><?php echo htmlspecialchars($license['name']); ?></div>
                                    <div class="x-small text-muted"><?php echo htmlspecialchars($license['owner_name']); ?></div>
                                </td>
                                <td class="py-4 align-middle">
                                    <div class="d-flex align-items-center gap-2">
                                        <code class="small" style="background: #f1f5f9; padding: 4px 8px; border-radius: 4px; border: 1px solid #e2e8f0;"><?php echo $license['secret']; ?></code>
                                        <button class="btn btn-sm btn-light border px-2 py-1" onclick="copyValue('<?php echo $license['secret']; ?>')">
                                            <i class="fas fa-copy text-muted"></i>
                                        </button>
                                    </div>
                                </td>
                                <td class="py-4 align-middle">
                                    <span class="badge badge-secondary">
                                        <i class="fas fa-download mr-1"></i> <?php echo $license['usage_count']; ?>
                                    </span>
                                </td>
                                <td class="py-4 text-right px-5 align-middle">
                                    <div class="d-flex justify-content-end gap-2">
                                        <button class="btn btn-sm btn-light border" onclick='openLicenseModal(<?php echo json_encode($license); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <a href="?action=delete&id=<?php echo $license['id']; ?>&csrf_token=<?php echo $csrf_token; ?>&tab=<?php echo $active_tab; ?>" 
                                           class="btn btn-sm btn-light border text-danger" 
                                           onclick="return confirm('Tem certeza? A exclusão impedirá o acesso deste cliente.')">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div id="licenseModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 800px;">
        <div class="modal-header">
            <h2 id="modalTitle">Novo Cliente</h2>
            <button type="button" class="modal-close" onclick="closeModal('licenseModal')">&times;</button>
        </div>
        <form action="" method="POST" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
            <div class="modal-body">
                <input type="hidden" name="action" id="license_action" value="generate">
                <input type="hidden" name="id" id="license_id" value="0">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                
                <div class="wam-input-group">
                    <label>Nome do Cliente / Identificador</label>
                    <input type="text" name="name" id="license_name" placeholder="Ex: Agência Digital X" required>
                    <small class="text-muted">Este nome serve apenas para sua organização interna no painel.</small>
                </div>

                <div class="mrs-success-box mt-3">
                    ℹ️ <strong>Informação:</strong> Ao salvar, um token (secret) único será gerado para este cliente. Você poderá vinculá-lo a novos usuários para que eles herdem plugins.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('licenseModal')">Cancelar</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-2"></i> Salvar Cliente
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openLicenseModal(data = null) {
    const title = document.getElementById('modalTitle');
    const action = document.getElementById('license_action');
    const id = document.getElementById('license_id');
    const name = document.getElementById('license_name');

    if (data) {
        title.textContent = 'Editar Cliente';
        action.value = 'update';
        id.value = data.id;
        name.value = data.name;
    } else {
        title.textContent = 'Novo Cliente';
        action.value = 'generate';
        id.value = '0';
        name.value = '';
    }
    openModal('licenseModal');
}

function copyValue(val) {
    navigator.clipboard.writeText(val).then(() => {
        showSuccess('Licença copiada com sucesso!');
    }).catch(() => {
        showError('Erro ao copiar. Tente novamente.');
    });
}
    // Table filtering logic
    const searchInput = document.getElementById('tableSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const val = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('table tbody tr');
            
            rows.forEach(row => {
                if (row.cells.length <= 1 && row.textContent.includes('gerados')) return;
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(val) ? '' : 'none';
            });

            // Update counter
            const visibleRows = Array.from(rows).filter(row => row.style.display !== 'none').length;
            const counter = document.getElementById('license-counter');
            if (counter) {
                counter.textContent = visibleRows;
                counter.style.transform = 'scale(1.1)';
                setTimeout(() => counter.style.transform = 'scale(1)', 200);
            }
        });
    }
</script>

<?php include '../includes/footer.php'; ?>
