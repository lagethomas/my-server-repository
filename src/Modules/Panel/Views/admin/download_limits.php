<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/csrf.php';
require_once APP_ROOT . '/includes/transients.php';

Auth::requireLogin();
Auth::requireAdmin();

// Process Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CSRF::verifyToken($_POST['csrf_token'])) die("CSRF Error");

    if (isset($_POST['reset_all'])) {
        $pdo->query("DELETE FROM transients WHERE transient_key LIKE 'dl_limit_%'");
        $message = "Todos os limites foram zerados com sucesso.";
    }

    if (isset($_POST['reset_key'])) {
        Transient::delete($_POST['key']);
        $message = "Contador específico removido.";
    }

    if (isset($_POST['action'])) {
        $today = date('Y-m-d');
        if ($_POST['action'] === 'reset_token_limit') {
            $token = trim($_POST['token']);
            $key = "dl_limit_token_" . md5($token . "_" . $today);
            Transient::delete($key);
            $message = "Limite diário do token resetado com sucesso.";
        }
        
        if ($_POST['action'] === 'reset_site_limit') {
            $plugin_id = (int)$_POST['plugin_id'];
            $site_url = trim($_POST['site_url']);
            $site_host = parse_url($site_url, PHP_URL_HOST) ?: $site_url;
            
            // Note: Since site limits are tied to tokens (per class-mrs-limiter),
            // we search for any transient matching this plugin/site combo
            $search = "dl_limit_ps_" . md5($plugin_id . "_" . $site_host . "_%") . "%"; // This won't work with MD5 partials
            
            // Practical approach: find in existing transients or tell user to use table
            $message = "Para liberar um site específico, localize-o na tabela de 'Contadores Ativos' e clique no botão Resetar.";
        }
    }
}

// Fetch Settings
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'global_limit_%'");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch Plugins for dropdown
$stmt = $pdo->query("SELECT id, name FROM plugins WHERE deleted_at IS NULL ORDER BY name ASC");
$plugins = $stmt->fetchAll();

// Fetch Active Transients for Limits
$stmt = $pdo->query("SELECT * FROM transients WHERE transient_key LIKE 'dl_limit_%' AND expires_at > NOW() ORDER BY transient_value DESC LIMIT 100");
$active_limits = $stmt->fetchAll();

$csrf_token = CSRF::generateToken();
include APP_ROOT . '/includes/header.php';
?>

<?php
$asset_version = defined('ASSET_VERSION')
    ? (string)ASSET_VERSION
    : (defined('SYSTEM_VERSION') ? (string)SYSTEM_VERSION : '1.0.0');
?>
<link rel="stylesheet" href="../assets/css/limits.css?v=<?php echo urlencode($asset_version); ?>">

<div class="mrs-stats-cards">
    <div class="card-premium blue flex-row-layout">
        <div class="mrs-stat-icon" style="background: rgba(255,255,255,0.1); border-radius: 12px; width: 50px; height: 50px; display: flex; align-items: center; justify-content: center;">
            <i class="fas fa-laptop-code" style="color: white; font-size: 20px;"></i>
        </div>
        <div class="mrs-stat-content">
            <div class="mrs-stat-label" style="color: rgba(255,255,255,0.7); font-size: 11px; font-weight: 700; text-transform: uppercase;">Limite por Plugin/Site</div>
            <div class="mrs-stat-value" style="color: white; font-size: 24px; font-weight: 800;">
                <?php echo $settings['global_limit_per_site'] ?? 10; ?> 
                <span style="color: rgba(255,255,255,0.5); font-size: 12px;">downloads/dia</span>
            </div>
        </div>
        <i class="fas fa-laptop-code bg-icon-premium"></i>
    </div>
    
    <div class="card-premium purple flex-row-layout">
        <div class="mrs-stat-icon" style="background: rgba(255,255,255,0.1); border-radius: 12px; width: 50px; height: 50px; display: flex; align-items: center; justify-content: center;">
            <i class="fas fa-key" style="color: white; font-size: 20px;"></i>
        </div>
        <div class="mrs-stat-content">
            <div class="mrs-stat-label" style="color: rgba(255,255,255,0.7); font-size: 11px; font-weight: 700; text-transform: uppercase;">Limite por Token</div>
            <div class="mrs-stat-value" style="color: white; font-size: 24px; font-weight: 800;">
                <?php echo $settings['global_limit_per_token'] ?? 100; ?> 
                <span style="color: rgba(255,255,255,0.5); font-size: 12px;">downloads/dia</span>
            </div>
        </div>
        <i class="fas fa-key bg-icon-premium"></i>
    </div>
    
    <div class="card-premium teal flex-row-layout">
        <div class="mrs-stat-icon" style="background: rgba(255,255,255,0.1); border-radius: 12px; width: 50px; height: 50px; display: flex; align-items: center; justify-content: center;">
            <i class="fas fa-chart-line" style="color: white; font-size: 20px;"></i>
        </div>
        <div class="mrs-stat-content">
            <div class="mrs-stat-label" style="color: rgba(255,255,255,0.7); font-size: 11px; font-weight: 700; text-transform: uppercase;">Contadores Ativos</div>
            <div class="mrs-stat-value" style="color: white; font-size: 24px; font-weight: 800;">
                <?php echo count($active_limits); ?> 
                <span style="color: rgba(255,255,255,0.5); font-size: 12px;">em uso hoje</span>
            </div>
        </div>
        <i class="fas fa-chart-line bg-icon-premium"></i>
    </div>
</div>

<?php if (isset($message)): ?>
    <div class="alert alert-info border-0 shadow-sm mb-4"><?php echo $message; ?></div>
<?php endif; ?>

<div class="mrs-section mb-5">
    <div class="mrs-section-header">
        <h2><i class="fas fa-tools mr-2 text-primary"></i> Ações de Gestão</h2>
        <p>Resete limites individuais ou libere sites bloqueados manualmente</p>
    </div>
    
    <div class="mrs-actions-grid">
        <!-- Resetar Token Específico -->
        <div class="mrs-action-card">
            <div class="mrs-action-icon" style="background: #e3f2fd;">
                <i class="fas fa-key" style="color: #1976d2;"></i>
            </div>
            <h3>Resetar Token</h3>
            <p>Zera o contador de downloads de um token específico</p>
            <form method="post" class="mrs-action-form mt-auto">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action" value="reset_token_limit">
                <input type="text" name="token" placeholder="Cole o Secret do Token aqui..." class="mrs-input" required>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-sync-alt mr-2"></i> Resetar Token
                </button>
            </form>
        </div>
        
        <!-- Resetar Site/Plugin -->
        <div class="mrs-action-card">
            <div class="mrs-action-icon" style="background: #f3e5f5;">
                <i class="fas fa-globe" style="color: #7b1fa2;"></i>
            </div>
            <h3>Resetar Site/Plugin</h3>
            <p>Libera downloads para um site/plugin específico</p>
            <form method="post" class="mrs-action-form mt-auto">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action" value="reset_site_limit">
                <select name="plugin_id" class="mrs-input" required>
                    <option value="">Selecione o Plugin</option>
                    <?php foreach ($plugins as $p): ?>
                        <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="url" name="site_url" placeholder="https://exemplo.com.br" class="mrs-input" required>
                <button type="submit" class="btn btn-light border w-100">
                    <i class="fas fa-undo mr-2"></i> Resetar Limite
                </button>
            </form>
        </div>

        <!-- Reset Geral -->
        <div class="mrs-action-card">
            <div class="mrs-action-icon" style="background: #fff7ed;">
                <i class="fas fa-broom" style="color: #ea580c;"></i>
            </div>
            <h3>Limpeza Geral</h3>
            <p>Zera todos os bloqueios de hoje para todos os usuários</p>
            <form action="" method="POST" class="w-100 mt-auto" onsubmit="return confirm('Isso irá liberar TODOS os bloqueios de hoje. Continuar?')">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <button type="submit" name="reset_all" class="btn btn-danger w-100">
                    <i class="fas fa-trash-alt mr-2"></i> Resetar Tudo
                </button>
            </form>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 rounded-lg">
    <div class="card-header bg-white py-4 px-4 border-bottom d-flex justify-content-between align-items-center">
        <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-list-ol mr-2 text-primary"></i> Contadores Ativos (Hoje)</h5>
        <a href="settings.php" class="btn btn-sm btn-light border"><i class="fas fa-cog mr-1"></i> Configurar Limites</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr class="bg-light">
                        <th class="px-5 py-3 border-0 small text-muted uppercase" style="letter-spacing: 1px;">Identificação</th>
                        <th class="py-3 border-0 small text-muted uppercase" style="letter-spacing: 1px;">Status de Uso</th>
                        <th class="py-3 border-0 small text-muted uppercase" style="letter-spacing: 1px;">Expira em</th>
                        <th class="py-3 border-0 text-right px-5 small text-muted uppercase" style="letter-spacing: 1px;">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($active_limits)): ?>
                        <tr><td colspan="4" class="text-center py-5 text-muted">Nenhum limite ativo encontrado no momento.</td></tr>
                    <?php else: ?>
                        <?php foreach ($active_limits as $limit): 
                            $is_token = strpos($limit['transient_key'], 'dl_limit_token') !== false;
                            
                            // Decode metadata if available
                            $data = json_decode($limit['transient_value'], true);
                            $current_val = is_array($data) ? (int)$data['count'] : (int)$limit['transient_value'];
                            
                            $max_val = $is_token ? ($settings['global_limit_per_token'] ?? 100) : ($settings['global_limit_per_site'] ?? 10);
                            $percent = min(100, ($current_val / $max_val) * 100);
                            
                            $status_class = 'success';
                            if ($percent >= 90) $status_class = 'danger';
                            elseif ($percent >= 60) $status_class = 'warning';
                        ?>
                            <tr>
                                <td class="px-5 py-3 align-middle">
                                    <div class="font-weight-bold text-dark" style="font-size: 14px;">
                                        <?php if ($is_token): ?>
                                            <span class="text-muted font-weight-normal">Token:</span> 
                                            <?php echo htmlspecialchars($data['token'] ?? 'Global'); ?>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($data['plugin'] ?? 'Plugin Desconhecido'); ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted d-flex align-items-center flex-wrap" style="gap: 12px; margin-top: 2px;">
                                        <?php if (!$is_token && is_array($data)): ?>
                                            <span>
                                                <strong class="text-primary">Site:</strong> 
                                                <?php echo htmlspecialchars(parse_url($data['site'], PHP_URL_HOST) ?: $data['site']); ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <span class="text-nowrap" style="opacity: 0.7;">
                                            <strong>ID:</strong> 
                                            <code class="p-0 bg-transparent text-muted" style="font-size: 10px; font-family: inherit;">
                                                <?php echo $limit['transient_key']; ?>
                                            </code>
                                        </span>
                                    </div>
                                </td>
                                <td class="py-4 align-middle">
                                    <div class="mrs-progress-group" style="min-width: 140px; margin-right: 30px;">
                                        <div class="mrs-progress-meta mb-1 d-flex justify-content-between align-items-end">
                                            <span class="text-dark font-weight-bold" style="font-size: 13px; line-height: 1;"><?php echo $current_val; ?> <small class="text-muted">/ <?php echo $max_val; ?></small></span>
                                            <span class="text-muted font-weight-bold" style="font-size: 11px; line-height: 1;"><?php echo round($percent); ?>%</span>
                                        </div>
                                        <div class="mrs-progress-bg" style="height: 6px; background: #eee; border-radius: 10px; overflow: hidden;">
                                            <div class="mrs-progress-fill <?php echo $status_class; ?>" style="width: <?php echo $percent; ?>%; height: 100%; border-radius: 10px; transition: width 0.3s ease;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 align-middle small text-muted font-weight-bold">
                                    <div class="d-flex align-items-center">
                                        <i class="far fa-clock mr-2 opacity-50"></i>
                                        <?php 
                                        $diff = strtotime($limit['expires_at']) - time();
                                        echo round($diff / 3600, 1) . 'h';
                                        ?>
                                    </div>
                                </td>
                                <td class="py-4 align-middle px-5">
                                    <form action="" method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        <input type="hidden" name="key" value="<?php echo $limit['transient_key']; ?>">
                                        <button type="submit" name="reset_key" class="btn btn-sm btn-light border text-danger shadow-xs" title="Zerar este limite" style="width: 32px; height: 32px; padding: 0; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                            <i class="fas fa-undo" style="font-size: 12px;"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include APP_ROOT . '/includes/footer.php'; ?>
