<?php
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/csrf.php';

Auth::requireAdmin();

// Handle Actions
Auth::requireAdmin();

// Fetch settings
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('cron_secret_key', 'last_cron_execution', 'last_cleanup_execution', 'last_disconnect_execution', 'last_auto_backup_execution', 'backup_cron_token', 'site_inactivity_days', 'cleanup_grace_period_days')");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$cron_secret = $settings['cron_secret_key'] ?? 'repo-default-secret';
$last_cleanup = (int)($settings['last_cleanup_execution'] ?? 0);
$last_disconnect = (int)($settings['last_disconnect_execution'] ?? 0);
$last_backup = (int)($settings['last_auto_backup_execution'] ?? 0);
$backup_token = $settings['backup_cron_token'] ?? '';
$inactivity_days = (int)($settings['site_inactivity_days'] ?? 7);
$grace_days = (int)($settings['cleanup_grace_period_days'] ?? 15);

// Stats
$stmt = $pdo->query("SELECT COUNT(*) FROM plugins WHERE deleted_at IS NOT NULL");
$plugins_in_trash = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM connected_sites WHERE last_access < DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt->execute([$inactivity_days]);
$sites_to_disconnect = $stmt->fetchColumn();

// Construct URLs
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$domain = $_SERVER['HTTP_HOST'];
$base_path = str_replace('/admin/cron_jobs.php', '', $_SERVER['PHP_SELF']); 
$cron_url = $protocol . $domain . $base_path . "/api/v1/cron.php?secret=" . urlencode($cron_secret);
$backup_cron_url = $protocol . $domain . $base_path . "/admin/cron/perform_backup.php?token=" . urlencode($backup_token);

$csrf_token = CSRF::generateToken();
include APP_ROOT . '/includes/header.php';
?>

<link rel="stylesheet" href="../assets/css/dashboard.css">
<style>
    .cron-code-block {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        color: #f8fafc;
        padding: 20px;
        border-radius: 10px;
        font-family: 'Fira Code', 'Courier New', monospace;
        font-size: 13px;
        position: relative;
        overflow: hidden;
        border: 1px solid rgba(255,255,255,0.05);
        display: flex;
        align-items: center;
        gap: 15px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        margin-bottom: 10px;
    }
    .cron-code-text {
        flex: 1;
        overflow-x: auto;
        white-space: nowrap;
        font-weight: 500;
    }
    .mrs-badge-premium {
        background: rgba(99, 102, 241, 0.1);
        color: var(--primary);
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        border: 1px solid rgba(99, 102, 241, 0.2);
    }
    .btn-copy-code {
        background: rgba(255,255,255,0.1);
        color: white;
        border: none;
        padding: 8px 12px;
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .btn-copy-code:hover {
        background: var(--primary);
        transform: scale(1.05);
    }
    .system-code-box {
        background: #0f172a;
        color: #94a3b8;
        padding: 20px;
        border-radius: 8px;
        background: #f8fafc;
        color: #475569;
        padding: 20px;
        border-radius: 8px;
        font-size: 13px;
        line-height: 1.6;
        border: 1px solid #e2e8f0;
        font-family: 'Fira Code', monospace;
    }
    /* GitHub Style Guide */
    .github-guide-card {
        background: white;
        border: 1px solid #d0d7de;
        border-radius: 8px;
        overflow: hidden;
    }
    .github-guide-header {
        background: #f6f8fa;
        padding: 16px 24px;
        border-bottom: 1px solid #d0d7de;
    }
</style>

<div class="d-flex justify-content-between align-items-center mb-5">
    <div>
        <h2 class="h3 font-weight-bold text-dark mb-0"><i class="fas fa-clock mr-2 text-primary"></i> Automations & Cron Tasks</h2>
        <p class="text-muted mb-0">Comandos e logs para as rotinas agendadas do sistema.</p>
    </div>
</div>

<div class="alert alert-info border-0 shadow-sm mb-5 p-4" style="background: white; border-left: 4px solid var(--primary) !important;">
    <div class="d-flex align-items-center gap-3">
        <i class="fas fa-info-circle text-primary fa-2x"></i>
        <div>
            <strong class="d-block text-dark h6 mb-1">Central de Comandos</strong>
            <p class="mb-0 text-muted">Abaixo você encontra os links de gatilho para as rotinas automáticas. As configurações de prazos foram movidas para a página de <strong>Configurações > Segurança</strong>.</p>
        </div>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid mb-5">
    <!-- Plugins Trash -->
    <div class="stat-card premium blue">
        <div class="stat-header">
            <h3 class="mb-0">Plugins na Fila</h3>
            <i class="fas fa-trash-alt stat-icon"></i>
        </div>
        <div class="value"><?php echo $plugins_in_trash; ?></div>
        <div class="desc">Aguardando exclusão permanente</div>
        <div class="stat-breakdown">
            <div class="breakdown-item">
                <span class="breakdown-label">Último Purge</span>
                <span class="breakdown-value text-white"><?php echo $last_cleanup ? date('d/m H:i', $last_cleanup) : 'Nunca'; ?></span>
            </div>
        </div>
        <i class="fas fa-broom bg-icon"></i>
    </div>

    <!-- Sites to Disconnect -->
    <div class="stat-card premium orange">
        <div class="stat-header">
            <h3 class="mb-0">Sites na Fila</h3>
            <i class="fas fa-unlink stat-icon"></i>
        </div>
        <div class="value"><?php echo $sites_to_disconnect; ?></div>
        <div class="desc">Inativos há mais de <?php echo $inactivity_days; ?> dias</div>
        <div class="stat-breakdown">
            <div class="breakdown-item">
                <span class="breakdown-label">Última Desconexão</span>
                <span class="breakdown-value text-white"><?php echo $last_disconnect ? date('d/m H:i', $last_disconnect) : 'Nunca'; ?></span>
            </div>
        </div>
        <i class="fas fa-wifi bg-icon"></i>
    </div>

    <!-- Threshold Alert -->
    <div class="card-premium teal">
        <div class="stat-header-premium">
            <h3 class="mb-0">Configuração Ativa</h3>
            <i class="fas fa-shield-alt"></i>
        </div>
        <div class="card-value-premium">Segurança</div>
        <div class="card-desc-premium">Gestão de prazos e acessos</div>
        <div class="mt-2">
            <a href="settings.php?tab=security" class="btn btn-sm btn-light border text-primary font-weight-bold px-3">
                <i class="fas fa-cog mr-1"></i> Ajustar Prazos
            </a>
        </div>
        <i class="fas fa-lock bg-icon-premium"></i>
    </div>
</div>

<!-- Main Content Grid -->
<div class="row">
    <div class="col-lg-12">
        <!-- Cron Secret Key Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom">
                <h6 class="mb-0 font-weight-bold text-dark"><i class="fas fa-key mr-2 text-primary"></i> Chave Secreta dos Cron Jobs</h6>
            </div>
            <div class="card-body p-3">
                <p class="text-muted small mb-3">Esta chave é obrigatória para autenticar as requisições de manutenção automática via API.</p>
                <div class="cron-code-block mb-3">
                    <div class="cron-code-text" id="cron_secret_val"><?php echo htmlspecialchars($cron_secret); ?></div>
                    <button class="btn-copy-code" onclick="copyValue(document.getElementById('cron_secret_val').innerText)">
                        <i class="fas fa-copy"></i>
                    </button>
                </div>
                <div class="d-flex justify-content-end">
                    <a href="settings.php?tab=security" class="btn btn-sm btn-light border text-primary px-3">
                        <i class="fas fa-cog mr-1"></i> Gerenciar Chave & Regenerar
                    </a>
                </div>
            </div>
        </div>

        <!-- Task Integration Cards - Stacked 100% -->
        <!-- Disconnect Sites -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold text-dark"><i class="fas fa-unlink mr-2 text-warning"></i> Desconexão de Sites</h6>
                <a href="<?php echo $cron_url; ?>&action=disconnect_sites" target="_blank" class="btn btn-sm btn-light border text-primary px-3">
                    <i class="fas fa-play mr-1"></i> Executar Agora
                </a>
            </div>
            <div class="card-body p-3">
                <label class="small text-muted font-weight-bold uppercase mb-2">Comando cURL para Agendador</label>
                <div class="cron-code-block mb-3">
                    <div class="cron-code-text"><?php echo "curl -X POST \"{$cron_url}&action=disconnect_sites\""; ?></div>
                    <button class="btn-copy-code" onclick="copyValue('<?php echo "curl -X POST \"{$cron_url}&action=disconnect_sites\""; ?>')">
                        <i class="fas fa-copy"></i>
                    </button>
                </div>
                <p class="small text-muted mb-0"><i class="far fa-clock mr-1"></i> Sugestão: A cada 6 horas (<code>0 */6 * * *</code>).</p>
            </div>
        </div>

        <!-- Purge Trash -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold text-dark"><i class="fas fa-trash mr-2 text-danger"></i> Limpeza de Lixeira</h6>
                <a href="<?php echo $cron_url; ?>&action=purge_trash" target="_blank" class="btn btn-sm btn-light border text-primary px-3">
                    <i class="fas fa-play mr-1"></i> Executar Agora
                </a>
            </div>
            <div class="card-body p-3">
                <label class="small text-muted font-weight-bold uppercase mb-2">Comando cURL para Agendador</label>
                <div class="cron-code-block mb-3">
                    <div class="cron-code-text"><?php echo "curl -X POST \"{$cron_url}&action=purge_trash\""; ?></div>
                    <button class="btn-copy-code" onclick="copyValue('<?php echo "curl -X POST \"{$cron_url}&action=purge_trash\""; ?>')">
                        <i class="fas fa-copy"></i>
                    </button>
                </div>
                <p class="small text-muted mb-0">
                    <i class="far fa-clock mr-1"></i> Sugestão: Diariamente às 3h (<code>0 3 * * *</code>).
                    <span class="ml-2 badge badge-light border"><?php echo $last_cleanup ? 'Último: ' . date('d/m H:i', $last_cleanup) : 'Nunca executado'; ?></span>
                </p>
            </div>
        </div>

        <!-- Automatic Backup -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold text-dark"><i class="fas fa-database mr-2 text-indigo"></i> Backup Automático do Banco</h6>
                <?php if ($backup_token): ?>
                <a href="<?php echo $backup_cron_url; ?>" target="_blank" class="btn btn-sm btn-light border text-primary px-3">
                    <i class="fas fa-play mr-1"></i> Executar Agora
                </a>
                <?php else: ?>
                    <span class="badge badge-warning">Token não gerado</span>
                <?php endif; ?>
            </div>
            <div class="card-body p-3">
                <label class="small text-muted font-weight-bold uppercase mb-2">Comando cURL para Agendador</label>
                <div class="cron-code-block mb-3">
                    <div class="cron-code-text"><?php echo $backup_token ? "wget -q -O - \"{$backup_cron_url}\" >/dev/null 2>&1" : "Gere o token na página de configurações para visualizar o comando."; ?></div>
                    <?php if ($backup_token): ?>
                    <button class="btn-copy-code" onclick="copyValue('wget -q -O - \"<?php echo $backup_cron_url; ?>\" >/dev/null 2>&1')">
                        <i class="fas fa-copy"></i>
                    </button>
                    <?php endif; ?>
                </div>
                <p class="small text-muted mb-0">
                    <i class="far fa-clock mr-1"></i> Sugestão: Diariamente (<code>0 0 * * *</code>) ou Semanal (<code>0 0 * * 0</code>).
                    <span class="ml-2 badge badge-light border"><?php echo $last_backup ? 'Último: ' . date('d/m H:i', $last_backup) : 'Nunca executado'; ?></span>
                </p>
            </div>
        </div>

        <!-- Integration Guide - Premium Style -->
        <div class="card-premium dark mb-5" style="min-height: auto;">
            <div class="card-header-premium mb-4">
                <h3 class="mb-0 text-white"><i class="fas fa-terminal mr-2"></i> Guia de Configuração do Servidor</h3>
                <i class="fas fa-server opacity-20"></i>
            </div>
            
            <div class="row align-items-center">
                <div class="col-md-8">
                    <p class="text-white-50 mb-4" style="font-size: 14px;">Para automatizar estas rotinas, acesse o gerenciador de Cron Jobs do seu servidor (cPanel, Plesk ou crontab) e adicione os comandos desejados.</p>
                    
                    <div class="mb-0">
                        <h6 class="font-weight-bold text-primary mb-2 small uppercase" style="letter-spacing: 1px;">Sintaxe Completa recomendada:</h6>
                        <pre class="system-code-box mb-0" style="background: rgba(0,0,0,0.3); border-color: rgba(255,255,255,0.1); color: #e2e8f0;"><?php 
                            echo "# Manutenção de Plugins e Sites\n0 3 * * * curl -s \"{$cron_url}&action=purge_trash\" > /dev/null 2>&1\n";
                            echo "0 */6 * * * curl -s \"{$cron_url}&action=disconnect_sites\" > /dev/null 2>&1\n";
                            if ($backup_token) echo "# Backup Automático do Banco\n0 0 * * * wget -q -O - \"{$backup_cron_url}\" > /dev/null 2>&1";
                        ?></pre>
                    </div>
                </div>
                <div class="col-md-4 text-center d-none d-md-block">
                    <i class="fas fa-cogs fa-6x text-white opacity-10"></i>
                </div>
            </div>
            <i class="fas fa-code bg-icon-premium"></i>
        </div>
    </div>
</div>
    </div>
</div>

<script>
function copyValue(text) {
    navigator.clipboard.writeText(text).then(() => {
        if (typeof showSuccess === 'function') {
            showSuccess("Comando copiado!");
        } else {
            alert("Copiado!");
        }
    });
}
</script>

<?php include APP_ROOT . '/includes/footer.php'; ?>
