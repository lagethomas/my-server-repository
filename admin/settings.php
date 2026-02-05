<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/csrf.php';
require_once '../includes/backup_utils.php';

Auth::requireAdmin();

// 1. Fetch all settings FIRST to avoid undefined variable errors
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
$settings_raw = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// 2. Initialize crucial variables
$backupDir = '../backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0777, true);

$cronToken = $settings_raw['backup_cron_token'] ?? '';
$retentionLimit = (int)($settings_raw['backup_retention_limit'] ?? 0);
$active_tab = $_GET['tab'] ?? 'basic';
$csrf_token = CSRF::generateToken();

// 3. Handle POST Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CSRF::verifyToken($_POST['csrf_token'] ?? '')) {
        die("CSRF Error");
    }

    if (isset($_POST['settings']) || isset($_POST['save_smtp'])) {
        // Handle standard settings
        if (isset($_POST['settings'])) {
            // Handle checkboxes in settings array
            if ($active_tab === 'security') {
                if (!isset($_POST['settings']['recaptcha_enabled'])) {
                    $_POST['settings']['recaptcha_enabled'] = '0';
                }
            }
            
            foreach ($_POST['settings'] as $key => $value) {
                $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$key, $value, $value]);
            }
        }

        // Handle SMTP settings if present
        if (isset($_POST['save_smtp'])) {
            $smtp_settings = [
                'smtp_enabled' => isset($_POST['smtp_enabled']) ? '1' : '0',
                'smtp_host' => $_POST['smtp_host'] ?? '',
                'smtp_port' => $_POST['smtp_port'] ?? '587',
                'smtp_username' => $_POST['smtp_username'] ?? '',
                'smtp_password' => !empty($_POST['smtp_password']) ? $_POST['smtp_password'] : null, // Handled below
                'smtp_encryption' => $_POST['smtp_encryption'] ?? 'tls',
                'smtp_from_email' => $_POST['smtp_from_email'] ?? '',
                'smtp_from_name' => $_POST['smtp_from_name'] ?? 'Meu Repositório'
            ];

            foreach ($smtp_settings as $key => $value) {
                if ($key === 'smtp_password') {
                    if ($value !== null) {
                        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                        $stmt->execute([$key, $value, $value]);
                    }
                } else {
                    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                    $stmt->execute([$key, $value, $value]);
                }
            }
        }

        $msg = isset($_POST['save_smtp']) ? 'smtp_saved' : 'success';
        header('Location: settings.php?msg='.$msg.'&tab=' . $active_tab);
        exit;
    }

    if (isset($_POST['save_mercadopago'])) {
        $mp_token = $_POST['mp_access_token'] ?? '';
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('mp_access_token', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$mp_token, $mp_token]);
        
        header('Location: settings.php?msg=success&tab=mercadopago');
        exit;
    }

    // Client Plugin Actions
    if (isset($_FILES['client_plugin']) && $_FILES['client_plugin']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/client-plugin/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $original_name = $_FILES['client_plugin']['name'];
        $version = 'Desconhecida';
        if (preg_match('/[v-]?(\d+(\.\d+)+)/i', $original_name, $matches)) {
            $version = $matches[1];
        }

        $dest = $upload_dir . 'meu-repositorio-client.zip';
        if (move_uploaded_file($_FILES['client_plugin']['tmp_name'], $dest)) {
            $path_for_db = 'uploads/client-plugin/meu-repositorio-client.zip';
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('client_plugin_path', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$path_for_db, $path_for_db]);
            
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('client_plugin_version', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$version, $version]);

            header('Location: settings.php?msg=plugin_uploaded&tab=client');
            exit;
        }
    }

    if (isset($_POST['delete_client_plugin'])) {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'client_plugin_path'");
        $stmt->execute();
        $path = $stmt->fetchColumn();
        if ($path && file_exists('../' . $path)) {
            unlink('../' . $path);
        }
        $stmt = $pdo->prepare("DELETE FROM settings WHERE setting_key IN ('client_plugin_path', 'client_plugin_version')");
        $stmt->execute();
        header('Location: settings.php?msg=plugin_deleted&tab=client');
        exit;
    }

    // Backup Actions
    if (isset($_POST['backup_action'])) {
        $action = $_POST['backup_action'];
        try {
            if ($action === 'create') {
                createBackup($pdo, $backupDir, $retentionLimit);
                header('Location: settings.php?tab=backup&msg=backup_created');
                exit;
            }
            if ($action === 'restore') {
                $file = $_POST['file'];
                if (preg_match('/^backup_.*\.sql$/', $file) && file_exists($backupDir . '/' . $file)) {
                    restoreBackup($pdo, $backupDir . '/' . $file);
                    header('Location: settings.php?tab=backup&msg=restore_success');
                    exit;
                }
            }
            if ($action === 'delete') {
                $file = $_POST['file'];
                if (preg_match('/^backup_.*\.sql$/', $file) && file_exists($backupDir . '/' . $file)) {
                    unlink($backupDir . '/' . $file);
                    header('Location: settings.php?tab=backup&msg=backup_deleted');
                    exit;
                }
            }
            if ($action === 'import') {
                if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($_FILES['backup_file']['name'], PATHINFO_EXTENSION);
                    if (strtolower($ext) === 'sql') {
                        $filename = 'backup_imported_' . date('Y-m-d_H-i-s') . '.sql';
                        move_uploaded_file($_FILES['backup_file']['tmp_name'], $backupDir . '/' . $filename);
                        header('Location: settings.php?tab=backup&msg=import_success');
                        exit;
                    }
                }
            }
            if ($action === 'generate_cron_token') {
                $newToken = bin2hex(random_bytes(32));
                $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('backup_cron_token', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$newToken, $newToken]);
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    echo json_encode(['success' => true, 'token' => $newToken]);
                    exit;
                }
            }
            if ($action === 'save_retention') {
                $limit = (int)$_POST['retention_limit'];
                $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('backup_retention_limit', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$limit, $limit]);
                header('Location: settings.php?tab=backup&msg=retention_saved');
                exit;
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }

    // Refresh settings after POST
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings_raw = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Download logic
if (isset($_GET['download_backup'])) {
    $file = $_GET['download_backup'];
    if (preg_match('/^backup_.*\.sql$/', $file) && file_exists($backupDir . '/' . $file)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="'.basename($file).'"');
        readfile($backupDir . '/' . $file);
        exit;
    }
}

$backups_files = is_dir($backupDir) ? array_diff(scandir($backupDir), array('.', '..')) : [];
rsort($backups_files);

include '../includes/header.php';
?>

<div class="mb-4">
    <h2 class="h4 font-weight-bold">Configurações Globais</h2>
    <p class="text-muted small">Gerencie as opções de funcionamento do repositório.</p>
</div>



<style>
:root { --text-light: #64748b; }
.tab-link { padding: 15px 25px; border-bottom: 2px solid transparent; color: var(--text-light); font-weight: 600; text-decoration: none; display: flex; align-items: center; gap: 8px; transition: all 0.2s; }
.tab-link:hover { color: var(--primary); background: #f8fafc; }
.tab-link.active { border-bottom-color: var(--primary); color: var(--primary); background: #eff6ff; }
.domain-badge { 
    background: #e0f2fe; 
    color: #0369a1; 
    padding: 4px 10px; 
    border-radius: 16px; 
    font-size: 11px; 
    font-weight: 600; 
    display: inline-flex; 
    align-items: center; 
    margin-right: 6px; 
    margin-bottom: 6px; 
    border: 1px solid rgba(0, 0, 0, 0.05);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05); 
}
.domain-badge i { 
    margin-left: 8px; 
    cursor: pointer; 
    opacity: 0.6; 
    font-size: 0.9em; 
    transition: opacity 0.2s;
}
.domain-badge i:hover {
    opacity: 1;
}

/* SMTP Card Styles */
.smtp-card { background: white; border-radius: 12px; padding: 25px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid var(--border); }
.smtp-card h3 { margin-top: 0; margin-bottom: 20px; color: var(--text); font-size: 16px; display: flex; align-items: center; gap: 10px; padding-bottom: 15px; border-bottom: 2px solid var(--border); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; color: var(--text); }
.form-group .form-control, .form-group select.form-control { width: 100%; padding: 10px 14px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; transition: all 0.2s; }
.form-group .form-control:focus, .form-group select.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1); }
.form-group small { display: block; margin-top: 5px; font-size: 12px; color: var(--text-light); }
.test-section { background: #fefce8; border: 1px solid #fde047; border-radius: 8px; padding: 15px; }
.toggle-container { background: #f0f9ff; border-left: 4px solid #3b82f6; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; display: flex; align-items: center; gap: 15px; }
.email-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

/* Backup Specific Styles from Plantão System */
.btn-secondary { background: var(--dark); color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; }
.admin-table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; margin-top: 20px; border: 1px solid var(--border); }
.admin-table th { background: #f8fafc; padding: 15px; text-align: left; font-size: 12px; color: var(--text-light); text-transform: uppercase; border-bottom: 1px solid var(--border); }
.admin-table td { padding: 15px; border-bottom: 1px solid var(--border); }
.btn-xs { padding: 4px 8px; font-size: 11px; }

/* Segmented Control Styles */
.segmented-control {
    display: flex;
    background: #f1f5f9;
    padding: 4px;
    border-radius: 10px;
    margin-bottom: 25px;
    width: fit-content;
}
.seg-item {
    padding: 8px 20px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    color: #64748b;
    text-decoration: none;
    transition: all 0.2s;
}
.seg-item.active {
    background: white;
    color: var(--primary);
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}
</style>

<div style="display: flex; border-bottom: 1px solid var(--border); background: #fff; margin-bottom: 30px;">
    <a href="?tab=basic" class="tab-link <?php echo $active_tab === 'basic' ? 'active' : ''; ?>"><i class="fas fa-sliders-h"></i> Básico</a>
    <a href="?tab=security" class="tab-link <?php echo $active_tab === 'security' ? 'active' : ''; ?>"><i class="fas fa-shield-alt"></i> Segurança</a>
    <a href="?tab=smtp" class="tab-link <?php echo $active_tab === 'smtp' ? 'active' : ''; ?>"><i class="fas fa-envelope"></i> E-mail</a>
    <a href="?tab=client" class="tab-link <?php echo $active_tab === 'client' ? 'active' : ''; ?>"><i class="fas fa-plug"></i> Plugin Cliente</a>
    <a href="?tab=mercadopago" class="tab-link <?php echo $active_tab === 'mercadopago' ? 'active' : ''; ?>"><i class="fab fa-bitcoin"></i> Mercado Pago</a>
    <a href="?tab=backup" class="tab-link <?php echo $active_tab === 'backup' ? 'active' : ''; ?>"><i class="fas fa-database"></i> Backup & Restore</a>
</div>

<form action="?tab=<?php echo $active_tab; ?>" method="POST" id="settingsForm" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
    <input type="hidden" name="backup_action" id="backup_action_field" value="">

    <?php if ($active_tab === 'basic'): ?>
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-server mr-2 text-primary"></i> Identidade & Repositório</h5>
        </div>
        <div class="card-body p-4">
            <div class="wam-input-group mb-4">
                <label class="font-weight-bold mb-2 d-block">Nome do Repositório</label>
                <input type="text" name="settings[repository_name]" value="<?php echo htmlspecialchars($settings_raw['repository_name'] ?? 'Meu Repositório'); ?>" required class="form-control" style="max-width: 500px;">
            </div>
        </div>
    </div>
    
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-at mr-2 text-primary"></i> Domínios E-mail para Login</h5>
        </div>
        <div class="card-body p-4">
            <p style="color: var(--text-light); font-size: 14px; margin-bottom: 25px;">
                Cadastre os domínios da empresa (ex: <code>@wpmasters.com.br</code>). No login, ao digitar <code>@</code>, esses domínios aparecerão como sugestão.
            </p>

            <div class="wam-input-group">
                <label class="font-weight-bold mb-2 d-block">Domínios Sugeridos (@exemplo.com)</label>
                <div style="display: flex; gap: 10px; max-width: 600px; margin-bottom: 15px;">
                    <input type="text" id="domainInput" class="form-control" placeholder="@empresa.com.br">
                    <button type="button" class="btn btn-primary" onclick="addDomain()"><i class="fas fa-plus"></i></button>
                </div>
                <input type="hidden" name="settings[login_autocomplete_domains]" id="domainsHidden" value="<?php echo htmlspecialchars($settings_raw['login_autocomplete_domains'] ?? ''); ?>">
                <div id="domainList" class="p-3 border rounded bg-light" style="min-height: 80px; display: flex; flex-wrap: wrap; gap: 8px;">
                    <?php 
                    $current_domains_raw = $settings_raw['login_autocomplete_domains'] ?? '';
                    if (!empty($current_domains_raw)) {
                        $domains_list = array_filter(array_map('trim', explode(',', $current_domains_raw)));
                        foreach ($domains_list as $d) {
                            echo '<span class="domain-badge">' . htmlspecialchars($d) . ' <i class="fas fa-times" onclick="removeDomain(\'' . htmlspecialchars($d) . '\')"></i></span>';
                        }
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary btn-lg px-5">
            <i class="fas fa-save mr-2"></i> Salvar Configurações
        </button>
    </div>
    <?php endif; ?>

    <?php if ($active_tab === 'security'): ?>
    <!-- Card 1: Download Limits -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-lock mr-2 text-danger"></i> Segurança & Limites de Download</h5>
        </div>
        <div class="card-body p-4">
            <div class="row pt-2">
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Limite Global por Site (Dia)</label>
                        <input type="number" name="settings[global_limit_per_site]" value="<?php echo htmlspecialchars($settings_raw['global_limit_per_site'] ?? '10'); ?>" class="form-control">
                        <small class="text-muted">Número máximo de downloads permitidos por site individual em 24h.</small>
                    </div>
                </div>
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Limite Global por Token (Dia)</label>
                        <input type="number" name="settings[global_limit_per_token]" value="<?php echo htmlspecialchars($settings_raw['global_limit_per_token'] ?? '100'); ?>" class="form-control">
                        <small class="text-muted">Capacidade total de downloads diários permitida para cada token de cliente.</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 2: Site Disconnection -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-wifi mr-2 text-warning"></i> Desconexão Automática de Sites</h5>
        </div>
        <div class="card-body p-4">
            <div class="row pt-2">
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Inatividade de Sites (Dias)</label>
                        <div class="input-group">
                            <input type="number" name="settings[site_inactivity_days]" value="<?php echo htmlspecialchars($settings_raw['site_inactivity_days'] ?? '7'); ?>" class="form-control" min="1">
                            <div class="input-group-append"><span class="input-group-text">Dias</span></div>
                        </div>
                        <small class="text-muted">Dias sem acesso até o site ser movido para desconexão.</small>
                    </div>
                </div>
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Carência para Exclusão Definitiva (Dias)</label>
                        <div class="input-group">
                            <input type="number" name="settings[site_deletion_grace_days]" value="<?php echo htmlspecialchars($settings_raw['site_deletion_grace_days'] ?? '3'); ?>" class="form-control" min="0">
                            <div class="input-group-append"><span class="input-group-text">Dias</span></div>
                        </div>
                        <small class="text-muted">Tempo extra antes da remoção completa do banco de dados.</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 3: Plugin Cleanup -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-broom mr-2 text-primary"></i> Política de Limpeza de Plugins</h5>
        </div>
        <div class="card-body p-4">
            <div class="row pt-2">
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Inatividade de Plugins (Mover para Lixeira)</label>
                        <div class="input-group">
                            <input type="number" name="settings[plugin_inactivity_days]" value="<?php echo htmlspecialchars($settings_raw['plugin_inactivity_days'] ?? '30'); ?>" class="form-control" min="1">
                            <div class="input-group-append"><span class="input-group-text">Dias</span></div>
                        </div>
                        <small class="text-muted">Mover para lixeira se não houver downloads em X dias.</small>
                    </div>
                </div>
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Período de Carência na Lixeira (Dias)</label>
                        <div class="input-group">
                            <input type="number" name="settings[cleanup_grace_period_days]" value="<?php echo htmlspecialchars($settings_raw['cleanup_grace_period_days'] ?? '15'); ?>" class="form-control" min="0">
                            <div class="input-group-append"><span class="input-group-text">Dias</span></div>
                        </div>
                        <small class="text-muted">Tempo na lixeira antes da exclusão física permanente.</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 4: Google reCAPTCHA -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-shield-alt mr-2 text-info"></i> Proteção Google reCAPTCHA</h5>
        </div>
        <div class="card-body p-4">
            <div class="alert alert-light border mb-4">
                <i class="fas fa-info-circle mr-2 text-primary"></i> 
                 <a href="https://www.google.com/recaptcha/admin/create" target="_blank" class="font-weight-bold">Clique aqui para obter suas chaves reCAPTCHA v2 ou v3</a>
            </div>

            <div class="row pt-2">
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Versão do reCAPTCHA</label>
                        <select name="settings[recaptcha_version]" id="wam_recaptcha_version" class="form-control">
                            <option value="v2" <?php echo ($settings_raw['recaptcha_version'] ?? 'v2') === 'v2' ? 'selected' : ''; ?>>v2 Checkbox (Eu não sou um robô)</option>
                            <option value="v3" <?php echo ($settings_raw['recaptcha_version'] ?? 'v2') === 'v3' ? 'selected' : ''; ?>>v3 Invisível (Baseado em Score)</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Status da Proteção</label>
                        <div class="toggle-container m-0 p-2" style="border: none; background: #f8fafc; display: flex; align-items: center; gap: 10px; border-radius: 8px; height: 48px;">
                            <label class="wam-switch">
                                <input type="checkbox" name="settings[recaptcha_enabled]" value="1" <?php echo ($settings_raw['recaptcha_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
                                <span class="wam-slider"></span>
                            </label>
                            <span class="font-weight-bold small">Ativar reCAPTCHA</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row pt-2">
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Chave do Site (Site Key)</label>
                        <input type="text" name="settings[recaptcha_site_key]" value="<?php echo htmlspecialchars($settings_raw['recaptcha_site_key'] ?? ''); ?>" class="form-control" placeholder="6Ld...">
                    </div>
                </div>
                <div class="col-md-6 text-left">
                    <div class="wam-input-group mb-4">
                        <label class="font-weight-bold mb-2 d-block">Chave Secreta (Secret Key)</label>
                        <input type="password" name="settings[recaptcha_secret_key]" value="<?php echo htmlspecialchars($settings_raw['recaptcha_secret_key'] ?? ''); ?>" class="form-control" placeholder="••••••••">
                    </div>
                </div>
            </div>

            <div id="wam_score_row" style="<?php echo ($settings_raw['recaptcha_version'] ?? 'v2') === 'v3' ? '' : 'display:none;'; ?>">
                <div class="row pt-2">
                    <div class="col-md-6 text-left">
                        <div class="wam-input-group mb-4">
                            <label class="font-weight-bold mb-2 d-block">Score Mínimo (v3)</label>
                            <input type="number" name="settings[recaptcha_score]" value="<?php echo htmlspecialchars($settings_raw['recaptcha_score'] ?? '0.5'); ?>" step="0.1" min="0" max="1" class="form-control">
                            <small class="text-muted">De 0.0 (robô) a 1.0 (humano). Recomendado: 0.5</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary btn-lg px-5">
            <i class="fas fa-save mr-2"></i> Salvar Configurações de Segurança
        </button>
    </div>
    <?php endif; ?>

    <?php if ($active_tab === 'smtp'): ?>
    <div class="email-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="smtp-card">
            <h3><i class="fas fa-cog"></i> Configurações SMTP</h3>
            
            <div class="toggle-container">
                <label class="wam-switch">
                    <input type="checkbox" name="smtp_enabled" value="1" <?php echo ($settings_raw['smtp_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
                    <span class="wam-slider"></span>
                </label>
                <div>
                    <div style="font-weight: 700; font-size: 14px;">Habilitar Notificações por Email</div>
                    <div style="font-size: 12px; color: var(--text-light); margin-top: 2px;">Ative para enviar emails automáticos</div>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Servidor SMTP</label>
                    <input type="text" name="smtp_host" value="<?php echo htmlspecialchars($settings_raw['smtp_host'] ?? ''); ?>" placeholder="smtp.gmail.com" class="form-control">
                </div>
                <div class="form-group">
                    <label>Porta</label>
                    <input type="number" name="smtp_port" value="<?php echo htmlspecialchars($settings_raw['smtp_port'] ?? '587'); ?>" placeholder="587" class="form-control">
                </div>
            </div>
            
            <div class="form-group">
                <label>Criptografia</label>
                <select name="smtp_encryption" class="form-control">
                    <option value="tls" <?php echo ($settings_raw['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS (Recomendado)</option>
                    <option value="ssl" <?php echo ($settings_raw['smtp_encryption'] ?? 'tls') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Usuário SMTP (Email)</label>
                <input type="email" name="smtp_username" value="<?php echo htmlspecialchars($settings_raw['smtp_username'] ?? ''); ?>" placeholder="seu-email@exemplo.com" class="form-control">
            </div>
            
            <div class="form-group">
                <label>Senha SMTP</label>
                <input type="password" name="smtp_password" placeholder="••••••••" autocomplete="new-password" class="form-control">
                <small class="text-muted">Deixe em branco para manter a senha atual</small>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Email do Remetente</label>
                    <input type="email" name="smtp_from_email" value="<?php echo htmlspecialchars($settings_raw['smtp_from_email'] ?? ''); ?>" placeholder="noreply@exemplo.com" class="form-control">
                </div>
                <div class="form-group">
                    <label>Nome do Remetente</label>
                    <input type="text" name="smtp_from_name" value="<?php echo htmlspecialchars($settings_raw['smtp_from_name'] ?? 'Meu Repositório'); ?>" placeholder="Meu Repositório" class="form-control">
                </div>
            </div>
            
            <div class="mt-4">
                <button type="submit" name="save_smtp" class="btn btn-primary px-4">
                    <i class="fas fa-save mr-2"></i> Salvar Configurações SMTP
                </button>
            </div>
        </div>
        
        <div class="smtp-card">
            <h3><i class="fas fa-paper-plane"></i> Testar Configurações</h3>
            <div class="test-section">
                <h4 class="h6 font-weight-bold mb-2"><i class="fas fa-info-circle mr-1"></i> Envie um email de teste</h4>
                <p class="small text-muted mb-0">Verifique se as configurações SMTP estão corretas enviando um email de teste.</p>
            </div>
            <div class="mt-4">
                <div class="form-group">
                    <label>Email de Teste</label>
                    <input type="email" id="test_email" placeholder="seu-email@exemplo.com" class="form-control">
                </div>
                <button type="button" onclick="sendTestEmail()" class="btn btn-secondary px-4">
                    <i class="fas fa-paper-plane mr-2"></i> Enviar Teste
                </button>
            </div>
    </div>
    <?php endif; ?>

    <?php if ($active_tab === 'client'): ?>
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-plug mr-2 text-primary"></i> Plugin Cliente do Repositório</h5>
        </div>
        <div class="card-body p-4">
            <p class="text-muted mb-4">Faça o upload do arquivo <code>meu-repositorio-client.zip</code>. Este plugin é o que seus clientes instalam nos sites deles para conectar ao repositório.</p>
            
            <div class="wam-input-group mb-4">
                <label class="font-weight-bold mb-2 d-block">Arquivo do Plugin Cliente (.zip)</label>
                <div class="custom-file mb-3">
                    <input type="file" name="client_plugin" class="custom-file-input" id="clientPluginFile" accept=".zip" onchange="updateFileLabel(this)">
                    <label class="custom-file-label" id="clientPluginLabel" for="clientPluginFile">Escolher arquivo ZIP...</label>
                </div>

                <div class="mt-4 mb-4">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fas fa-upload mr-2"></i> Salvar Plugin Cliente
                    </button>
                </div>

                <?php if (!empty($settings_raw['client_plugin_path'])): ?>
                    <div class="mt-3 p-3 bg-light rounded d-flex align-items-center justify-content-between border">
                        <div class="d-flex align-items-center gap-3">
                            <i class="fas fa-file-archive fa-2x text-primary"></i>
                            <div>
                                <div class="font-weight-bold">
                                    Status: Plugin Disponível 
                                    <span class="badge badge-info ml-2" style="font-size: 11px; vertical-align: middle;">v<?php echo htmlspecialchars($settings_raw['client_plugin_version'] ?? '---'); ?></span>
                                </div>
                                <small class="text-muted"><?php echo basename($settings_raw['client_plugin_path']); ?></small>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="../<?php echo $settings_raw['client_plugin_path']; ?>" class="btn btn-sm btn-light border" download>
                                <i class="fas fa-download mr-1"></i> Baixar Atual
                            </a>
                            <button type="submit" name="delete_client_plugin" value="1" class="btn btn-sm btn-light text-danger border" onclick="return confirm('Tem certeza que deseja remover o plugin atual?')">
                                <i class="fas fa-trash-alt mr-1"></i> Remover
                            </button>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning mb-0">
                        <i class="fas fa-exclamation-circle mr-2"></i> Nenhum plugin carregado ainda.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($active_tab === 'mercadopago'): ?>
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-4 px-4 border-bottom">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fab fa-bitcoin mr-2 text-primary"></i> Configuração Mercado Pago</h5>
        </div>
        <div class="card-body p-4">
            <div class="alert alert-info border mb-4">
                <i class="fas fa-info-circle mr-2"></i> <strong>Atenção:</strong> Configure as credenciais de produção para receber pagamentos reais. A URL de Webhook deve ser configurada no painel do Mercado Pago.
            </div>

            <div class="wam-input-group mb-4">
                <label class="font-weight-bold mb-2 d-block">Access Token (Produção)</label>
                <input type="password" name="mp_access_token" value="<?php echo htmlspecialchars($settings_raw['mp_access_token'] ?? ''); ?>" class="form-control" placeholder="APP_USR-...">
                <small class="text-muted">Obtenha em: Suas Integrações > Credenciais</small>
            </div>

            <div class="wam-input-group mb-4">
                <label class="font-weight-bold mb-2 d-block">URL de Webhook (Copie e cole no painel MP)</label>
                <div class="input-group">
                    <?php 
                    $webhook_url_display = defined('MP_WEBHOOK_URL') ? MP_WEBHOOK_URL : '';
                    if (empty($webhook_url_display)) {
                        $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') $proto = 'https';
                        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                        $path = str_replace('/admin/settings.php', '', $_SERVER['SCRIPT_NAME'] ?? '');
                        $webhook_url_display = $proto . '://' . $host . rtrim($path, '/') . '/api/v1/webhook_mp.php';
                    }
                    ?>
                    <input type="text" readonly value="<?php echo $webhook_url_display; ?>" class="form-control bg-light" id="webhookUrl">
                    <div class="input-group-append">
                        <button type="button" class="btn btn-outline-secondary" onclick="copyWebhook()">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                </div>
                <small class="text-muted">No Mercado Pago, configure para receber notificações de "Pagamentos".</small>
            </div>

            <div class="mt-4">
                <button type="submit" name="save_mercadopago" class="btn btn-primary px-4">
                    <i class="fas fa-save mr-2"></i> Salvar Configurações Mercado Pago
                </button>
            </div>
        </div>
    </div>
    <script>
    function copyWebhook() {
        const copyText = document.getElementById("webhookUrl");
        copyText.select();
        copyText.setSelectionRange(0, 99999);
        document.execCommand("copy");
        wamShowNotification('success', 'URL copiada para a área de transferência!');
    }
    </script>
    <?php endif; ?>

    <?php if ($active_tab === 'backup'): ?>
    <div style="background: white; border-radius: 12px; border: 1px solid var(--border); overflow: hidden; box-shadow: var(--shadow-sm);">
        <div style="padding: 30px;">
            <div style="width: 100%;">
                <h3 style="font-size: 16px; margin-bottom: 20px;"><i class="fas fa-database"></i> Backup &amp; Restauração do Sistema</h3>
                
                <div style="display: flex; gap: 15px; margin-bottom: 30px; flex-wrap: wrap;">
                    <div>
                        <button type="button" onclick="document.getElementById('backup_action_field').value='create'; this.form.submit();" class="wam-submit-btn" style="width: auto; background: #6366f1; padding: 10px 20px;">
                            <i class="fas fa-plus"></i> Gerar Novo Backup
                        </button>
                    </div>

                    <div style="display: flex; gap: 10px;">
                        <input type="file" name="backup_file" accept=".sql" id="import-file" style="display: none;" onchange="document.getElementById('backup_action_field').value='import'; this.form.submit();">
                        <button type="button" onclick="document.getElementById('import-file').click()" class="btn-secondary" style="width: auto; background: #10b981; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer;">
                            <i class="fas fa-upload"></i> Importar Arquivo SQL
                        </button>
                    </div>
                </div>

                <!-- Cron Automation Section -->
                <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 20px; overflow: hidden;">
                    <button type="button" onclick="const sc=document.getElementById('cron-config'); const ic=document.getElementById('icon-cron-config'); if(sc.style.display==='none'){sc.style.display='block';ic.className='fas fa-chevron-up'}else{sc.style.display='none';ic.className='fas fa-chevron-down'}" style="width: 100%; text-align: left; padding: 15px; background: #f8fafc; border: none; font-weight: 600; cursor: pointer; display: flex; justify-content: space-between; align-items: center; color: #334155;">
                        <span style="font-size: 15px;"><i class="fas fa-robot" style="margin-right: 10px; color: #6366f1;"></i> Configuração de Backup Automático (Cron)</span>
                        <i class="fas fa-chevron-down" id="icon-cron-config" style="color: #cbd5e1;"></i>
                    </button>
                    <div id="cron-config" style="display: none; padding: 20px; border-top: 1px solid rgb(226, 232, 240);">
                        <!-- Retention Settings -->
                        <div style="margin-bottom: 25px; border-bottom: 1px solid #e2e8f0; padding-bottom: 20px;">
                            <div class="wam-input-group" style="margin-bottom: 0;">
                                <label>Retenção de Backups (Quantidade)</label>
                                <div style="display: flex; gap: 15px; align-items: flex-start;">
                                    <div style="flex: 1; max-width: 400px;">
                                        <input type="number" name="retention_limit" value="<?php echo $retentionLimit; ?>" min="0" placeholder="0 para ilimitado">
                                        <small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 5px;">Define quantos backups manter. (0 = Ilimitado)</small>
                                    </div>
                                    <button type="button" onclick="document.getElementById('backup_action_field').value='save_retention'; this.form.submit();" class="wam-submit-btn" style="width: auto; padding: 11px 25px;">Salvar</button>
                                </div>
                            </div>
                        </div>

                         <p style="margin-bottom: 20px; color: #64748b; font-size: 0.95rem; line-height: 1.5;">
                            Para agendar backups automáticos, configure uma tarefa <strong>Cron</strong> no seu servidor utilizando o comando abaixo.
                        </p>
                        
                        <div class="wam-input-group" style="margin-bottom: 25px;">
                            <label>URL Segura do Cron Job</label>
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <input id="cron-url-input" type="text" readonly="" value="<?php echo $cronToken ? (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . "://$_SERVER[HTTP_HOST]" . dirname($_SERVER['PHP_SELF']) . "/cron/perform_backup.php?token=$cronToken" : 'Nenhum token gerado'; ?>" style="flex: 1; background: #f8fafc; color: #334155; min-width: 250px;" onclick="this.select()">
                                
                                <button type="button" id="generate-token-btn" class="btn-secondary" style="height: auto; display: flex; align-items: center; cursor: pointer; background: #1e293b;">
                                    <i class="fas fa-sync" style="margin-right: 5px;"></i> <span id="btn-text"><?php echo $cronToken ? 'Regerar Token' : 'Gerar Token'; ?></span>
                                </button>
                            </div>
                        </div>

                        <!-- Cron Calculator -->
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin-bottom: 20px;">
                            <h4 style="margin: 0 0 15px 0; font-size: 0.95rem; color: #334155; font-weight: 600;">Calculadora de Cron</h4>
                            
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 15px;">
                                <div class="wam-input-group" style="margin: 0;">
                                    <label>Frequência</label>
                                    <select id="cron-freq" onchange="updateCronCalc()">
                                        <option value="daily">Diário</option>
                                        <option value="weekly">Semanal</option>
                                        <option value="monthly">Mensal</option>
                                        <option value="hourly">Horário</option>
                                    </select>
                                </div>
                                <div id="cron-hour-wrapper" class="wam-input-group" style="margin: 0px; display: block;">
                                    <label>Hora</label>
                                    <select id="cron-hour" onchange="updateCronCalc()">
                                        <?php for($i=0; $i<24; $i++) echo "<option value='$i'>".str_pad($i, 2, '0', STR_PAD_LEFT)."</option>"; ?>
                                    </select>
                                </div>
                                <div class="wam-input-group" style="margin: 0;">
                                    <label>Minuto</label>
                                    <select id="cron-min" onchange="updateCronCalc()">
                                        <?php for($i=0; $i<60; $i+=5) echo "<option value='$i'>".str_pad($i, 2, '0', STR_PAD_LEFT)."</option>"; ?>
                                    </select>
                                </div>
                                <div id="cron-dow-wrapper" class="wam-input-group" style="display: none; margin: 0;">
                                    <label>Dia da Semana</label>
                                    <select id="cron-dow" onchange="updateCronCalc()">
                                        <option value="1">Segunda</option>
                                        <option value="2">Terça</option>
                                        <option value="3">Quarta</option>
                                        <option value="4">Quinta</option>
                                        <option value="5">Sexta</option>
                                        <option value="6">Sábado</option>
                                        <option value="0">Domingo</option>
                                    </select>
                                </div>
                                <div id="cron-dom-wrapper" class="wam-input-group" style="display: none; margin: 0;">
                                    <label>Dia do Mês</label>
                                    <select id="cron-dom" onchange="updateCronCalc()">
                                        <?php for($i=1; $i<=31; $i++) echo "<option value='$i'>$i</option>"; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div style="background: #e0e7ff; padding: 15px; border-radius: 8px; color: #3730a3; font-family: monospace; font-weight: bold; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                <span id="cron-result" style="font-size: 1.1em;">0 0 * * *</span>
                                <span style="font-size: 0.9rem; font-weight: normal; color: #4338ca;" id="cron-human-readable">Todos os dias às 00:00</span>
                            </div>
                        </div>

                        <div style="background: #1e293b; color: #cbd5e1; padding: 15px; border-radius: 6px; font-family: 'Courier New', monospace; font-size: 0.85em; overflow-x: auto;">
                            <p style="margin-bottom: 10px; color: #94a3b8; user-select: none;"># Comando Completo para o Cron:</p>
                            <div style="display: flex; align-items: center;">
                                <span style="white-space: nowrap;"><span id="cron-command-time">0 0 * * *</span> wget -q -O - "<span id="cron-final-url"><?php echo $cronToken ? (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . "://$_SERVER[HTTP_HOST]" . dirname($_SERVER['PHP_SELF']) . "/cron/perform_backup.php?token=$cronToken" : '...'; ?></span>" &gt;/dev/null 2&gt;&amp;1</span>
                            </div>
                        </div>
                    </div>
                </div>

                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Nome do Arquivo</th>
                            <th>Data</th>
                            <th>Tamanho</th>
                            <th style="text-align: center;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($backups_files)): ?>
                            <tr>
                                <td colspan="4" style="padding: 30px; text-align: center; color: var(--text-light);">Nenhum backup encontrado.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($backups_files as $file): 
                                $filePath = $backupDir . '/' . $file;
                                $size = round(filesize($filePath) / 1024, 2) . ' KB';
                                if (filesize($filePath) > 1048576) $size = round(filesize($filePath) / 1048576, 2) . ' MB';
                                $date = date('d/m/Y H:i', filemtime($filePath));
                            ?>
                            <tr>
                                <td style="font-family: monospace; font-size: 0.9em;"><?php echo htmlspecialchars($file); ?></td>
                                <td><?php echo $date; ?></td>
                                <td><?php echo $size; ?></td>
                                <td style="text-align: center;">
                                    <div style="display: flex; justify-content: center; gap: 8px;">
                                        <a href="?tab=backup&download_backup=<?php echo urlencode($file); ?>" class="btn-secondary" style="padding: 6px 12px; font-size: 12px; background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0;" title="Baixar">
                                            <i class="fas fa-download"></i>
                                        </a>
                                        <button type="button" onclick="confirmRestore('<?php echo htmlspecialchars($file); ?>')" class="btn-secondary" style="padding: 6px 12px; font-size: 12px; background: #fffbeb; color: #92400e; border: 1px solid #fde68a;" title="Restaurar">
                                            <i class="fas fa-undo"></i>
                                        </button>
                                        <button type="button" onclick="confirmDeleteBackup('<?php echo htmlspecialchars($file); ?>')" class="btn-secondary" style="padding: 6px 12px; font-size: 12px; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca;" title="Excluir">
                                            <i class="fas fa-trash"></i>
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
    <?php endif; ?>
</form>

<script>
// Domain Management Functions
function addDomain() {
    const input = document.getElementById('domainInput');
    let val = input.value.trim();
    if (!val) return;
    if (val[0] !== '@') val = '@' + val;
    const hidden = document.getElementById('domainsHidden');
    let current = hidden.value.split(',').filter(s => s.trim());
    if (!current.includes(val)) {
        current.push(val);
        hidden.value = current.join(',');
        renderDomains();
    }
    input.value = '';
}

function removeDomain(d) {
    const hidden = document.getElementById('domainsHidden');
    hidden.value = hidden.value.split(',').filter(x => x.trim() !== d).join(',');
    renderDomains();
}

function renderDomains() {
    const list = document.getElementById('domainList');
    if (!list) return;
    const current = document.getElementById('domainsHidden').value.split(',').filter(s => s.trim());
    list.innerHTML = current.map(d => `<span class="domain-badge">${d} <i class="fas fa-times" onclick="removeDomain('${d}')"></i></span>`).join('');
}

function confirmRestore(f) { if(confirm('ATENÇÃO: Isso irá substituir TODOS os dados atuais pelo conteúdo deste backup. Continuar?')) { document.getElementById('backup_action_field').value='restore'; const i=document.createElement('input'); i.type='hidden'; i.name='file'; i.value=f; document.getElementById('settingsForm').appendChild(i); document.getElementById('settingsForm').submit(); } }
function confirmDeleteBackup(f) { if(confirm('Excluir este backup?')) { document.getElementById('backup_action_field').value='delete'; const i=document.createElement('input'); i.type='hidden'; i.name='file'; i.value=f; document.getElementById('settingsForm').appendChild(i); document.getElementById('settingsForm').submit(); } }

function sendTestEmail() {
    const email = document.getElementById('test_email').value;
    if (!email) {
        alert('Por favor, informe um email para o teste.');
        return;
    }
    // Implement test email AJAX here if needed, or simply submit a hidden form
    alert('Funcionalidade de teste de email em desenvolvimento. Use a página emails.php do sistema de referência para inspiração.');
}

// Backup Specific JS
function updateCronCalc() {
    const freqEl = document.getElementById('cron-freq');
    if (!freqEl) return;

    const freq = freqEl.value;
    const min = document.getElementById('cron-min').value;
    const hour = document.getElementById('cron-hour').value;
    const dow = document.getElementById('cron-dow').value;
    const dom = document.getElementById('cron-dom').value;

    const hourWrapper = document.getElementById('cron-hour-wrapper');
    const weekWrapper = document.getElementById('cron-dow-wrapper');
    const dayWrapper = document.getElementById('cron-dom-wrapper');

    weekWrapper.style.display = 'none';
    dayWrapper.style.display = 'none';
    hourWrapper.style.display = 'block';

    let cronExpression = '';
    let humanReadable = '';

    if (freq === 'daily') {
        cronExpression = `${min} ${hour} * * *`;
        humanReadable = `Todos os dias às ${hour.padStart(2,'0')}:${min.padStart(2,'0')}`;
    } else if (freq === 'weekly') {
        weekWrapper.style.display = 'block';
        cronExpression = `${min} ${hour} * * ${dow}`;
        const days = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
        humanReadable = `Toda ${days[dow]} às ${hour.padStart(2,'0')}:${min.padStart(2,'0')}`;
    } else if (freq === 'monthly') {
        dayWrapper.style.display = 'block';
        cronExpression = `${min} ${hour} ${dom} * *`;
        humanReadable = `Dia ${dom} de todo mês às ${hour.padStart(2,'0')}:${min.padStart(2,'0')}`;
    } else if (freq === 'hourly') {
        hourWrapper.style.display = 'none';
        cronExpression = `${min} * * * *`;
        humanReadable = `Toda hora, no minuto ${min}`;
    }
    
    document.getElementById('cron-result').innerText = cronExpression;
    document.getElementById('cron-command-time').innerText = cronExpression;
    document.getElementById('cron-human-readable').innerText = humanReadable;
}

document.addEventListener('DOMContentLoaded', () => {
    // Notification system
    const urlParams = new URLSearchParams(window.location.search);
    const msg = urlParams.get('msg');
    
    if (msg && typeof wamShowNotification === 'function') {
        const messages = {
            'success': 'Configurações salvas com sucesso!',
            'domain_added': 'Domínio adicionado com sucesso!',
            'domain_deleted': 'Domínio excluído com sucesso!',
            'smtp_saved': 'Configurações SMTP salvas com sucesso!',
            'plugin_uploaded': 'Plugin cliente enviado com sucesso!',
            'backup_created': 'Backup gerado com sucesso!',
            'backup_deleted': 'Arquivo de backup removido!',
            'restore_success': 'Sistema restaurado com sucesso!',
            'import_success': 'Backup importado com sucesso!',
            'retention_saved': 'Retenção de backups atualizada!',
            'token_generated': 'Token de segurança gerado!'
        };
        if (messages[msg]) {
            setTimeout(() => wamShowNotification('success', messages[msg]), 100);
            window.history.replaceState({}, document.title, window.location.pathname + (urlParams.get('tab') ? '?tab=' + urlParams.get('tab') : ''));
        }
    }

    // Toggle Score Row for reCAPTCHA
    const recaptchaVersion = document.getElementById('wam_recaptcha_version');
    const scoreRow = document.getElementById('wam_score_row');
    if (recaptchaVersion && scoreRow) {
        recaptchaVersion.addEventListener('change', function() {
            scoreRow.style.display = this.value === 'v3' ? 'block' : 'none';
        });
    }

    // File Label Update
    window.updateFileLabel = function(input) {
        const label = document.getElementById('clientPluginLabel');
        if (input.files && input.files.length > 0) {
            label.innerText = input.files[0].name;
        } else {
            label.innerText = 'Escolher arquivo ZIP...';
        }
    };
    
    // Render domains on page load
    renderDomains();
    
    // Cron Calc initialization
    if (document.getElementById('cron-freq')) {
        updateCronCalc();
    }

    const genBtn = document.getElementById('generate-token-btn');
    if (genBtn) {
        genBtn.onclick = () => {
            const btn = genBtn;
            const btnText = document.getElementById('btn-text');
            const originalText = btnText.innerText;
            
            btn.disabled = true;
            btnText.innerText = 'Gerando...';
            
            const fd = new FormData();
            fd.append('csrf_token', '<?php echo $csrf_token; ?>');
            fd.append('backup_action', 'generate_cron_token');
            
            fetch('settings.php?tab=backup', { 
                method: 'POST', 
                body: fd, 
                headers: {'X-Requested-With': 'XMLHttpRequest'} 
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const baseUrl = '<?php echo (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . "://$_SERVER[HTTP_HOST]" . dirname($_SERVER['PHP_SELF']) . "/cron/perform_backup.php?token="; ?>';
                    const fullUrl = baseUrl + data.token;
                    document.getElementById('cron-url-input').value = fullUrl;
                    document.getElementById('cron-final-url').innerText = fullUrl;
                    btnText.innerText = 'Regerar Token';
                }
            })
            .catch(err => {
                console.error(err);
                alert('Erro ao gerar token.');
                btnText.innerText = originalText;
            })
            .finally(() => {
                btn.disabled = false;
            });
        };
    }
});
</script>

<?php include '../includes/footer.php'; ?>
