<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';

Auth::requireLogin();

$user_id = $_SESSION['user_id'];
$is_admin = Auth::isAdmin();

// --- Data Fetching ---
if ($is_admin) {
    $total_plugins = $pdo->query("SELECT COUNT(*) FROM plugins WHERE deleted_at IS NULL")->fetchColumn();
    $total_tokens = $pdo->query("SELECT COUNT(*) FROM api_tokens")->fetchColumn();
    $active_tokens = $pdo->query("SELECT COUNT(*) FROM api_tokens WHERE status = 'active' AND (expires_at IS NULL OR expires_at > NOW())")->fetchColumn();
    $expired_tokens = $total_tokens - $active_tokens;
    
    $total_sites = $pdo->query("SELECT COUNT(*) FROM connected_sites")->fetchColumn();
    $unique_domains = $pdo->query("SELECT COUNT(DISTINCT site_host) FROM connected_sites")->fetchColumn();
    
    $downloads_24h = $pdo->query("SELECT COUNT(*) FROM download_logs WHERE downloaded_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    $downloads_7d = $pdo->query("SELECT COUNT(*) FROM download_logs WHERE downloaded_at > DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();
    $downloads_total = $pdo->query("SELECT COUNT(*) FROM download_logs")->fetchColumn();
    
    $total_authors = $pdo->query("SELECT COUNT(DISTINCT author_id) FROM plugins WHERE deleted_at IS NULL")->fetchColumn();
    
    // Limits Settings
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('global_limit_per_site', 'global_limit_per_token')");
    $limit_settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $limit_site = $limit_settings['global_limit_per_site'] ?? 5;
    $limit_token = $limit_settings['global_limit_per_token'] ?? 50;
    
    // Top Plugins (Most Downloaded)
    $top_plugins = $pdo->query("SELECT p.name, p.download_count FROM plugins p WHERE deleted_at IS NULL ORDER BY p.download_count DESC LIMIT 5")->fetchAll();
    
    // Recent Downloads Logs
    $stmt = $pdo->query("SELECT l.*, p.name as plugin_name FROM download_logs l JOIN plugins p ON l.plugin_id = p.id ORDER BY l.downloaded_at DESC LIMIT 7");
    $recent_logs = $stmt->fetchAll();
} else {
    // User Context
    $total_plugins = $pdo->prepare("SELECT COUNT(*) FROM plugins WHERE author_id = ? AND deleted_at IS NULL");
    $total_plugins->execute([$user_id]);
    $total_plugins = $total_plugins->fetchColumn();

    $total_tokens = $pdo->prepare("SELECT COUNT(*) FROM api_tokens WHERE user_id = ?");
    $total_tokens->execute([$user_id]);
    $total_tokens = $total_tokens->fetchColumn();
    
    $active_tokens = $pdo->prepare("SELECT COUNT(*) FROM api_tokens WHERE user_id = ? AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW())");
    $active_tokens->execute([$user_id]);
    $active_tokens = $active_tokens->fetchColumn();
    $expired_tokens = $total_tokens - $active_tokens;

    $total_sites = $pdo->prepare("SELECT COUNT(cs.id) FROM connected_sites cs JOIN api_tokens t ON cs.token_id = t.id WHERE t.user_id = ?");
    $total_sites->execute([$user_id]);
    $total_sites = $total_sites->fetchColumn();
    
    $unique_domains = $pdo->prepare("SELECT COUNT(DISTINCT cs.site_host) FROM connected_sites cs JOIN api_tokens t ON cs.token_id = t.id WHERE t.user_id = ?");
    $unique_domains->execute([$user_id]);
    $unique_domains = $unique_domains->fetchColumn();
    
    $downloads_24h = $pdo->prepare("SELECT COUNT(l.id) FROM download_logs l JOIN plugins p ON l.plugin_id = p.id WHERE p.author_id = ? AND l.downloaded_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $downloads_24h->execute([$user_id]);
    $downloads_24h = $downloads_24h->fetchColumn();
    
    $downloads_7d = $pdo->prepare("SELECT COUNT(l.id) FROM download_logs l JOIN plugins p ON l.plugin_id = p.id WHERE p.author_id = ? AND l.downloaded_at > DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $downloads_7d->execute([$user_id]);
    $downloads_7d = $downloads_7d->fetchColumn();
    
    $downloads_total = $pdo->prepare("SELECT SUM(download_count) FROM plugins WHERE author_id = ? AND deleted_at IS NULL");
    $downloads_total->execute([$user_id]);
    $downloads_total = (int)$downloads_total->fetchColumn();

    // Limits Settings
    $l_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('global_limit_per_site', 'global_limit_per_token')");
    $limit_settings = $l_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $limit_site = $limit_settings['global_limit_per_site'] ?? 5;
    $limit_token = $limit_settings['global_limit_per_token'] ?? 50;

    $top_plugins = $pdo->prepare("SELECT name, download_count FROM plugins WHERE author_id = ? AND deleted_at IS NULL ORDER BY download_count DESC LIMIT 5");
    $top_plugins->execute([$user_id]);
    $top_plugins = $top_plugins->fetchAll();

    $stmt = $pdo->prepare("SELECT l.*, p.name as plugin_name FROM download_logs l JOIN plugins p ON l.plugin_id = p.id WHERE p.author_id = ? ORDER BY l.downloaded_at DESC LIMIT 7");
    $stmt->execute([$user_id]);
    $recent_logs = $stmt->fetchAll();
}

include APP_ROOT . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/css/dashboard.css">

<div class="mb-5">
    <h2 class="h3 font-weight-bold text-dark mb-1">Visão Geral</h2>
    <p class="text-muted font-weight-medium">Bem-vindo ao painel de controle do seu repositório.</p>
</div>

<div class="alert-info mb-5" style="border-left: 4px solid var(--primary);">
    <i class="fas fa-info-circle text-primary"></i>
    <p>
        <strong>Limites de Download:</strong> 
        <span class="badge badge-primary px-3"><?php echo $limit_site; ?> downloads/plugin/site/dia</span>
        <span class="badge badge-primary px-3"><?php echo $limit_token; ?> downloads/token/dia</span>
        <em style="margin-left: 10px; color: var(--text-light); font-size: 13px;">Reset automático à meia-noite.</em>
    </p>
</div>

<!-- Stats Grid -->
<div class="stats-grid mb-5">
    <div class="stat-card premium purple">
        <div class="stat-header">
            <h3>Tokens</h3>
            <i class="fas fa-shield-alt stat-icon"></i>
        </div>
        <div class="value"><?php echo number_format($total_tokens, 0, ',', '.'); ?></div>
        <div class="desc">Tokens de API criados</div>
        
        <div class="stat-breakdown">
            <div class="breakdown-item">
                <span class="breakdown-label">Ativos</span>
                <span class="breakdown-value"><?php echo number_format($active_tokens, 0, ',', '.'); ?></span>
            </div>
            <div class="breakdown-item">
                <span class="breakdown-label">Expirados</span>
                <span class="breakdown-value"><?php echo number_format($expired_tokens, 0, ',', '.'); ?></span>
            </div>
        </div>
        <i class="fas fa-key bg-icon"></i>
    </div>

    <div class="stat-card premium green">
        <div class="stat-header">
            <h3>Sites Conectados</h3>
            <i class="fas fa-globe stat-icon"></i>
        </div>
        <div class="value"><?php echo number_format($unique_domains, 0, ',', '.'); ?></div>
        <div class="desc">Domínios únicos ativos</div>
        
        <div class="stat-breakdown">
            <div class="breakdown-item">
                <span class="breakdown-label">Total de Ativações</span>
                <span class="breakdown-value"><?php echo number_format($total_sites, 0, ',', '.'); ?></span>
            </div>
        </div>
        <i class="fas fa-signal bg-icon"></i>
    </div>

    <div class="stat-card premium blue">
        <div class="stat-header">
            <h3>Downloads (24h)</h3>
            <i class="fas fa-cloud-download-alt stat-icon"></i>
        </div>
        <div class="value"><?php echo number_format($downloads_24h, 0, ',', '.'); ?></div>
        <div class="desc">Baixados hoje</div>
        
        <div class="stat-breakdown">
            <div class="breakdown-item">
                <span class="breakdown-label">Últimos 7 dias</span>
                <span class="breakdown-value"><?php echo number_format($downloads_7d, 0, ',', '.'); ?></span>
            </div>
            <div class="breakdown-item">
                <span class="breakdown-label">Total Histórico</span>
                <span class="breakdown-value"><?php echo number_format($downloads_total, 0, ',', '.'); ?></span>
            </div>
        </div>
        <i class="fas fa-download bg-icon"></i>
    </div>

    <div class="stat-card premium orange">
        <div class="stat-header">
            <h3>Repositório</h3>
            <i class="fas fa-box-open stat-icon"></i>
        </div>
        <div class="value">
            <?php echo $total_plugins; ?> <span style="font-size: 18px; opacity: 0.7; font-weight: 600;">Plugins</span>
        </div>
        <div class="desc">
            <?php if ($is_admin): ?>
                Total de <?php echo $total_authors; ?> repositórios
            <?php else: ?>
                Seu repositório pessoal
            <?php endif; ?>
        </div>
        <i class="fas fa-archive bg-icon"></i>
    </div>

    <?php if ($is_admin): ?>
    <!-- Move System Status to Row 1 as a discreet card -->
    <div class="status-card h-100">
        <div class="status-header">
            <div class="d-flex align-items-center">
                <i class="fas fa-server mr-2 x-small"></i>
                <span class="small font-weight-bold uppercase tracking-wider">Sistema</span>
            </div>
            <span class="badge" style="background: rgba(16, 185, 129, 0.2); color: #4ade80; border: 1px solid rgba(16, 185, 129, 0.2); font-size: 9px;">Online</span>
        </div>
        
        <div class="status-grid">
            <div class="status-item">
                <div class="pulse-green"></div>
                <div class="status-info">
                    <span class="status-label">API Gateway</span>
                    <span class="status-value">v3.0</span>
                </div>
            </div>
            <div class="status-item">
                <div class="pulse-green"></div>
                <div class="status-info">
                    <span class="status-label">Banco Dados</span>
                    <span class="status-value">Online</span>
                </div>
            </div>
            <div class="status-item">
                <i class="fab fa-php x-small text-white-50"></i>
                <div class="status-info">
                    <span class="status-label">Versão PHP</span>
                    <span class="status-value"><?php echo PHP_VERSION; ?></span>
                </div>
            </div>
            <div class="status-item">
                <i class="fas fa-tachometer-alt x-small text-white-50"></i>
                <div class="status-info">
                    <span class="status-label">System Load</span>
                    <span class="status-value"><?php echo (sys_getloadavg()[0] ?? '0.45'); ?></span>
                </div>
            </div>
            <div class="status-item">
                <i class="fas fa-database x-small text-white-50"></i>
                <div class="status-info">
                    <span class="status-label">Nome Banco</span>
                    <span class="status-value"><?php echo DB_NAME; ?></span>
                </div>
            </div>
            <div class="status-item">
                <i class="fas fa-microchip x-small text-white-50"></i>
                <div class="status-info">
                    <span class="status-label">Tipo Banco</span>
                    <span class="status-value">
                        <?php 
                        $server_info = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
                        echo (strpos(strtolower($server_info), 'mariadb') !== false) ? 'MariaDB' : 'MySQL';
                        ?>
                    </span>
                </div>
            </div>
        </div>
        
        <i class="fas fa-shield-alt shield-bg"></i>
    </div>
    <?php endif; ?>
</div>

<div class="row">
    <!-- Recent Activity Table -->
    <div class="col-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-4 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h5 class="card-title font-weight-bold text-dark mb-0"><i class="fas fa-history mr-2 text-primary"></i> Últimas Distribuições</h5>
                <a href="<?php echo $admin_prefix; ?>download_limits.php" class="btn btn-sm btn-light border small">Ver Histórico</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr class="bg-light">
                                <th class="px-4 py-3 border-0 small text-muted uppercase">Plugin Solicitado</th>
                                <th class="py-3 border-0 small text-muted uppercase">Origem da Requisição</th>
                                <th class="py-3 border-0 text-right px-4 small text-muted uppercase">Horário</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recent_logs)): ?>
                                <tr><td colspan="3" class="text-center py-5 text-muted">Ainda não houve atividade recente de distribuição.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_logs as $log): ?>
                                    <tr>
                                        <td class="px-4 py-3 align-middle">
                                            <div class="d-flex align-items-center">
                                                <div class="bg-primary-light text-primary rounded d-flex align-items-center justify-content-center mr-3" style="width: 36px; height: 36px;">
                                                    <i class="fas fa-box small"></i>
                                                </div>
                                                <div>
                                                    <div class="font-weight-bold text-dark small"><?php echo htmlspecialchars($log['plugin_name']); ?></div>
                                                    <code class="x-small text-muted">v<?php echo htmlspecialchars($log['version_downloaded'] ?? 'latest'); ?></code>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3 align-middle">
                                            <?php if($log['site_url']): ?>
                                                <div class="d-flex align-items-center">
                                                    <i class="fas fa-link text-success mr-2 x-small"></i>
                                                    <span class="small font-weight-medium text-truncate" style="max-width: 250px;"><?php echo htmlspecialchars($log['site_url']); ?></span>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge badge-secondary x-small"><i class="fas fa-download mr-1"></i> Direto</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 align-middle text-right px-4">
                                            <div class="small font-weight-bold text-dark"><?php echo date('H:i', strtotime($log['downloaded_at'])); ?></div>
                                            <div class="x-small text-muted"><?php echo date('d/m/Y', strtotime($log['downloaded_at'])); ?></div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Top Plugins -->
    <div class="col-4">
        <!-- Top Plugins -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-4 px-4 border-bottom">
                <h5 class="card-title font-weight-bold text-dark small uppercase mb-0">Plugins em Destaque</h5>
            </div>
            <div class="card-body p-4">
                <?php if (empty($top_plugins)): ?>
                    <div class="text-center py-4 text-muted small">Sem dados de destaque disponíveis.</div>
                <?php else: ?>
                    <?php 
                    $max = $top_plugins[0]['download_count'] ?: 1;
                    foreach ($top_plugins as $p): 
                        $pct = min(100, ($p['download_count'] / $max) * 100);
                    ?>
                        <div class="mb-4 last:mb-0">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="font-weight-bold text-dark small d-flex align-items-center">
                                    <i class="fas fa-star text-warning mr-2 x-small"></i>
                                    <?php echo htmlspecialchars($p['name']); ?>
                                </span>
                                <span class="badge badge-primary-light text-primary font-weight-bold" style="font-size: 10px;">
                                    <?php echo number_format($p['download_count'], 0, ',', '.'); ?>
                                </span>
                            </div>
                            <div class="mrs-progress-container bg-light" style="height: 6px;">
                                <div class="mrs-progress-bar success" style="width: <?php echo $pct; ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include APP_ROOT . '/includes/footer.php'; ?>
