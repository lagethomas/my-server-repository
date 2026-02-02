<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/csrf.php';

Auth::requireLogin();

$user_id = $_SESSION['user_id'];
$is_admin = Auth::isAdmin();

// Active Tab Logic
$active_tab = $_GET['tab'] ?? 'meus';

// Fetch settings for calculations
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('site_inactivity_days', 'site_deletion_grace_days')");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$inactivity_days = (int)($settings['site_inactivity_days'] ?? 7);
$grace_period = (int)($settings['site_deletion_grace_days'] ?? 30);

// Handle Actions
if (isset($_GET['action']) && $_GET['action'] === 'disconnect' && isset($_GET['id'])) {
    if (!CSRF::verifyToken($_GET['csrf_token'] ?? '')) die("CSRF Error");
    $id = (int)$_GET['id'];
    if ($is_admin) {
        $stmt = $pdo->prepare("DELETE FROM connected_sites WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("DELETE cs FROM connected_sites cs JOIN api_tokens t ON cs.token_id = t.id WHERE cs.id = ? AND t.user_id = ?");
        $stmt->execute([$id, $user_id]);
    }
    header("Location: connected_sites.php?success=1&tab=" . $active_tab);
    exit;
}

// Fetch Connected Sites based on tab
$query = "SELECT cs.*, t.name as token_name, t.secret as token_secret, u.name as owner_name 
          FROM connected_sites cs 
          JOIN api_tokens t ON cs.token_id = t.id 
          JOIN users u ON t.user_id = u.id";
$params = [];

if ($active_tab === 'meus') {
    $query .= " WHERE t.user_id = ?";
    $params[] = $user_id;
} else {
    if (!$is_admin) {
        header("Location: connected_sites.php?tab=meus");
        exit;
    }
    $query .= " WHERE t.user_id != ?";
    $params[] = $user_id;
}

$query .= " ORDER BY cs.last_access DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$sites = $stmt->fetchAll();

$csrf_token = CSRF::generateToken();
include '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/dashboard.css">

<?php 
// Calculate stats
$total_sites = count($sites);
$active_count = 0;
$expiring_count = 0;
$inactive_count = 0;
// stats already using $inactivity_days and $grace_period from above

foreach($sites as $s) {
    $last_ts = strtotime($s['last_access']);
    $days_since = floor((time() - $last_ts) / 86400);
    $days_remaining = max(0, $inactivity_days - $days_since);

    if ($days_since >= $inactivity_days) {
        $inactive_count++;
    } else {
        $active_count++;
        if ($days_remaining <= 2) {
            $expiring_count++;
        }
    }
}
?>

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

<div class="mb-4">
    <h2 class="h4 font-weight-bold mb-0">Sites Conectados</h2>
    <p class="text-muted small mb-0">Monitore todos os sites que estão consumindo a API do repositório.</p>
</div>

<!-- Tabs Navigation -->
<div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); background: #fff; margin-bottom: 30px; border-radius: 12px 12px 0 0; overflow: hidden; padding-right: 15px;">
    <div style="display: flex;">
        <a href="?tab=meus" class="tab-link <?php echo $active_tab === 'meus' ? 'active' : ''; ?>">
            <i class="fas fa-globe"></i> Meus sites
            <?php if ($active_tab === 'meus'): ?>
                <span class="count-badge" id="site-counter"><?php echo count($sites); ?></span>
            <?php endif; ?>
        </a>
        <?php if ($is_admin): ?>
        <a href="?tab=clientes" class="tab-link <?php echo $active_tab === 'clientes' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Clientes
            <?php if ($active_tab === 'clientes'): ?>
                <span class="count-badge" id="site-counter"><?php echo count($sites); ?></span>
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

<div class="alert-info">
    <i class="fas fa-info-circle"></i>
    <p>
        <strong>Sobre a desconexão automática:</strong> 
        Sites que não acessarem a API por <strong><?php echo $inactivity_days; ?> dias</strong> serão automaticamente desconectados. 
        Após a desconexão, há um período de carência de <strong><?php echo $grace_period; ?> dias</strong> antes da exclusão permanente.
    </p>
</div>

<div class="stats-grid">
    <div class="card-premium blue">
        <div class="card-header-premium">
            <h3>Total de Sites</h3>
        </div>
        <div class="card-value-premium"><?php echo $total_sites; ?></div>
        <div class="card-desc-premium">Sites conectados</div>
        <i class="fas fa-network-wired bg-icon-premium"></i>
    </div>
    
    <div class="card-premium green">
        <div class="card-header-premium">
            <h3>Sites Ativos</h3>
        </div>
        <div class="card-value-premium"><?php echo $active_count; ?></div>
        <div class="card-desc-premium">Em bom estado</div>
        <i class="fas fa-check-circle bg-icon-premium"></i>
    </div>
    
    <div class="card-premium orange">
        <div class="card-header-premium">
            <h3>Expirando em Breve</h3>
        </div>
        <div class="card-value-premium"><?php echo $expiring_count; ?></div>
        <div class="card-desc-premium">Menos de 2 dias</div>
        <i class="fas fa-exclamation-triangle bg-icon-premium"></i>
    </div>
    
    <div class="card-premium purple">
        <div class="card-header-premium">
            <h3>Inativos</h3>
        </div>
        <div class="card-value-premium"><?php echo $inactive_count; ?></div>
        <div class="card-desc-premium">Sem acesso recente</div>
        <i class="fas fa-times-circle bg-icon-premium"></i>
    </div>
</div>

<div class="card border-0 shadow-sm overflow-hidden mt-4">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th class="px-4 py-3">Site</th>
                        <th class="py-3">Proprietário</th>
                        <th class="py-3">Status</th>
                        <th class="py-3">Último Acesso</th>
                        <th class="py-3">Dias Restantes</th>
                        <th class="py-3 text-right px-4">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sites)): ?>
                        <tr><td colspan="6" class="text-center py-5 text-muted">Nenhum registro de conexão encontrado por enquanto.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sites as $site): 
                            $last_ts = strtotime($site['last_access']);
                            $days_since = floor((time() - $last_ts) / 86400);
                            $days_remaining = max(0, $inactivity_days - $days_since);
                            $is_inactive = $days_since >= $inactivity_days;
                            
                            // Progress bar calculation
                            $progress = ($days_remaining / $inactivity_days) * 100;
                            $progress_class = 'success';
                            if ($progress < 25) $progress_class = 'danger';
                            elseif ($progress < 50) $progress_class = 'warning';
                        ?>
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="bg-light text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                            <i class="fas fa-globe small"></i>
                                        </div>
                                        <div>
                                            <div class="font-weight-bold text-dark"><?php echo htmlspecialchars($site['site_host']); ?></div>
                                            <div class="x-small text-muted"><?php echo htmlspecialchars($site['site_url']); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3">
                                    <div class="font-weight-bold text-dark mb-1"><?php echo htmlspecialchars($site['owner_name']); ?></div>
                                    <div class="x-small text-muted d-flex align-items-center gap-2">
                                        <span class="badge badge-light border text-muted px-2"><?php echo htmlspecialchars($site['token_name']); ?></span>
                                    </div>
                                </td>
                                <td class="py-3">
                                    <?php if ($site['deleted_at']): ?>
                                        <span class="badge badge-dark">Desconectado</span>
                                    <?php elseif ($is_inactive): ?>
                                        <span class="badge badge-danger">Inativo</span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Ativo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3">
                                    <div class="small text-dark font-weight-medium"><?php echo time_elapsed_string($site['last_access']); ?></div>
                                    <div class="x-small text-muted">(<?php echo $days_since; ?> dias)</div>
                                </td>
                                <td class="py-3">
                                    <div class="d-flex align-items-center gap-3" style="min-width: 150px;">
                                        <?php if ($site['deleted_at']): 
                                            $del_ts = strtotime($site['deleted_at']);
                                            $perm_del_at = strtotime("+{$grace_period} days", $del_ts);
                                            $days_to_perm = max(0, ceil(($perm_del_at - time()) / 86400));
                                        ?>
                                            <div class="text-danger small font-weight-bold">
                                                <i class="fas fa-trash-alt mr-1"></i> Exclusão em <?php echo $days_to_perm; ?>d
                                            </div>
                                        <?php else: ?>
                                            <div class="mrs-progress-container">
                                                <div class="mrs-progress-bar <?php echo $progress_class; ?>" style="width: <?php echo $progress; ?>%;"></div>
                                            </div>
                                            <strong class="small text-dark" style="min-width: 50px; text-align: right;">
                                                <?php echo $days_remaining; ?> dias
                                            </strong>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="py-3 text-right px-4">
                                    <button onclick="disconnectSite(<?php echo $site['id']; ?>)" class="btn btn-sm btn-light text-danger border font-weight-bold">
                                        <i class="fas fa-times-circle mr-1"></i> Desconectar
                                    </button>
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
function disconnectSite(id) {
    if (confirm('Atenção: A desvinculação obrigará este site a validar o token novamente no próximo acesso. Deseja prosseguir?')) {
        window.location.href = '?action=disconnect&id=' + id + '&csrf_token=<?php echo $csrf_token; ?>';
    }
}

// Table filtering logic
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('tableSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const val = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('table tbody tr');
            
            rows.forEach(row => {
                if (row.cells.length <= 1 && row.textContent.includes('encontrado')) return;
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(val) ? '' : 'none';
            });

            // Update counter
            const visibleRows = Array.from(rows).filter(row => row.style.display !== 'none').length;
            const counter = document.getElementById('site-counter');
            if (counter) {
                counter.textContent = visibleRows;
                counter.style.transform = 'scale(1.1)';
                setTimeout(() => counter.style.transform = 'scale(1)', 200);
            }
        });
    }
});
</script>

<?php include '../includes/footer.php'; ?>
