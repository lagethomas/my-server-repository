<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/csrf.php';

Auth::requireLogin();

$user_id = $_SESSION['user_id'];
$is_admin = Auth::isAdmin();

// Handle Actions
if (isset($_GET['action'])) {
    $id = (int)$_GET['id'];
    
    // Restore
    if ($_GET['action'] === 'restore') {
        $stmt = $pdo->prepare("UPDATE plugins SET deleted_at = NULL WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: plugin_trash.php?restored=1");
        exit;
    }
    
    // Permanent Delete
    if ($_GET['action'] === 'perm_delete') {
        // Fetch file path first
        $stmt = $pdo->prepare("SELECT file_path FROM plugins WHERE id = ?");
        $stmt->execute([$id]);
        $plugin = $stmt->fetch();
        
        if ($plugin && !empty($plugin['file_path'])) {
            @unlink(APP_ROOT . '/' . $plugin['file_path']);
        }
        
        $stmt = $pdo->prepare("DELETE FROM plugins WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: plugin_trash.php?deleted=1");
        exit;
    }
    
    // Empty Trash
    if ($_GET['action'] === 'empty_trash' && $is_admin) {
        $stmt = $pdo->query("SELECT file_path FROM plugins WHERE deleted_at IS NULL"); // Logic error here, should be IS NOT NULL
        // Fixed:
        $stmt = $pdo->query("SELECT file_path FROM plugins WHERE deleted_at IS NOT NULL");
        $files = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($files as $file) {
            if (!empty($file)) @unlink(APP_ROOT . '/' . $file);
        }
        $pdo->query("DELETE FROM plugins WHERE deleted_at IS NOT NULL");
        header("Location: plugin_trash.php?emptied=1");
        exit;
    }
}

// Fetch deleted plugins
if ($is_admin) {
    $stmt = $pdo->query("SELECT p.*, u.name as owner_name FROM plugins p JOIN users u ON p.author_id = u.id WHERE p.deleted_at IS NOT NULL ORDER BY p.deleted_at DESC");
} else {
    $stmt = $pdo->prepare("SELECT p.*, u.name as owner_name FROM plugins p JOIN users u ON p.author_id = u.id WHERE p.author_id = ? AND p.deleted_at IS NOT NULL ORDER BY p.deleted_at DESC");
    $stmt->execute([$user_id]);
}
$plugins = $stmt->fetchAll();

// Fetch settings
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('plugin_inactivity_days', 'cleanup_grace_period_days')");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$inactivity_days = (int)($settings['plugin_inactivity_days'] ?? 30);
$grace_period = (int)($settings['cleanup_grace_period_days'] ?? 15);

include APP_ROOT . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="h4 font-weight-bold text-dark mb-0"><i class="fas fa-trash-alt mr-2"></i> Lixeira de Plugins</h2>
    <?php if ($is_admin && !empty($plugins)): ?>
        <button onclick="emptyTrash()" class="btn btn-danger btn-sm">
            <i class="fas fa-eraser mr-1"></i> Esvaziar Lixeira
        </button>
    <?php endif; ?>
</div>

<div class="notice notice-warning inline" style="margin-bottom: 25px; border-left: 4px solid #fca5a5; background: #fff; padding: 15px; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
     <p class="mb-0">
        <i class="fas fa-exclamation-triangle text-danger mr-2"></i>
        <strong>Atenção:</strong> Plugins nesta lista não tiveram atividade (download ou update check) por mais de <strong><?php echo $inactivity_days; ?> dias</strong> e serão excluídos permanentemente (junto com o arquivo ZIP) após <strong><?php echo $grace_period; ?> dias</strong>, a menos que sejam prorrogados.
    </p>
</div>

<div class="mrs-content-card card border-0 shadow-sm">
    <div class="card-header bg-white py-3 px-4 border-bottom">
        <h5 class="mb-0 font-weight-bold">
            <i class="fas fa-list mr-2 text-muted"></i>
            Todos os Plugins Marcados
        </h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" id="mrs-trash-table">
                <thead>
                    <tr class="bg-light">
                        <th style="width: 35%;" class="px-4 py-3 border-0">Plugin</th>
                        <th class="py-3 border-0">Inativo desde (Marcação)</th>
                        <th class="py-3 border-0">Exclusão Permanente em</th>
                        <th style="width: 20%;" class="text-right px-4 py-3 border-0">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($plugins)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 50px; color: var(--text-light);">
                                <i class="fas fa-check-circle text-success h2 d-block mb-3"></i>
                                Parabéns! Nenhum plugin inativo encontrado para o seu repositório.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($plugins as $plugin): 
                            $deleted_at = strtotime($plugin['deleted_at']);
                            $exp_at = strtotime("+{$grace_period} days", $deleted_at);
                            $is_urgent = ($exp_at - time()) < (2 * 86400); // 2 days
                        ?>
                            <tr>
                                <td class="px-4 py-3 align-middle">
                                    <div class="font-weight-bold text-dark"><?php echo htmlspecialchars($plugin['name']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($plugin['slug']); ?> (v<?php echo $plugin['version']; ?>)</div>
                                </td>
                                <td class="py-3 align-middle">
                                    <span class="text-muted"><?php echo date('d/m/Y H:i', $deleted_at); ?></span>
                                </td>
                                <td class="py-3 align-middle">
                                    <span class="badge <?php echo $is_urgent ? 'badge-danger' : 'badge-light border'; ?>">
                                        <i class="far fa-clock mr-1"></i> <?php echo date('d/m/Y', $exp_at); ?>
                                    </span>
                                </td>
                                <td class="py-3 align-middle text-right px-4">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="?action=restore&id=<?php echo $plugin['id']; ?>" class="btn btn-sm btn-light border" title="Restaurar">
                                            <i class="fas fa-undo text-success mr-1"></i> Restaurar
                                        </a>
                                        <button onclick="permDelete(<?php echo $plugin['id']; ?>)" class="btn btn-sm btn-light border text-danger" title="Excluir Permanentemente">
                                            <i class="fas fa-times"></i>
                                        </button>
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

<script>
function permDelete(id) {
    if (confirm('ATENÇÃO: Este plugin e seu respectivo arquivo ZIP serão deletados PERMANENTEMENTE. Continuar?')) {
        window.location.href = 'plugin_trash.php?action=perm_delete&id=' + id;
    }
}
function emptyTrash() {
    if (confirm('Deseja deletar permanentemente TODOS os plugins da lixeira?')) {
        window.location.href = 'plugin_trash.php?action=empty_trash';
    }
}
</script>

<?php include APP_ROOT . '/includes/footer.php'; ?>
