<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';

$user_name = $_SESSION['user_name'] ?? 'Usuário';
$user_role = $_SESSION['user_role'] ?? 'user';

// Set session timeout duration (e.g., 30 minutes)
if (!defined('SESSION_TIMEOUT_SECONDS')) {
    define('SESSION_TIMEOUT_SECONDS', 1800); // 30 minutes
}

// Detect base path for assets and links
$is_subfolder = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false || strpos($_SERVER['PHP_SELF'], '/app/') !== false || strpos($_SERVER['PHP_SELF'], '/api/') !== false);
$path_prefix = $is_subfolder ? '../' : '';
$app_prefix = $path_prefix . 'app/';
$admin_prefix = $path_prefix . 'admin/';
$asset_version = defined('ASSET_VERSION')
    ? (string)ASSET_VERSION
    : (defined('SYSTEM_VERSION') ? (string)SYSTEM_VERSION : '1.0.0');
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Meu Repositório - Painel de Controle</title>
    <link rel="icon" href="data:;base64,iVBORw0KGgo=">
    <script>
        window.SITE_PATH = '<?php echo $path_prefix; ?>'.replace(/\/$/, '');
        
        function wamShowNotification(type, message) {
            let container = document.getElementById('notification-container');
            
            // If container doesn't exist yet, create it
            if (!container) {
                container = document.createElement('div');
                container.id = 'notification-container';
                container.style.cssText = 'position: fixed !important; top: 30px; right: 30px; z-index: 999999; display: flex; flex-direction: column; gap: 15px; pointer-events: none; width: max-content; height: max-content; max-width: 400px; margin: 0; padding: 0;';
                document.body.appendChild(container);
            }
            
            // Verify container position
            const computedStyle = window.getComputedStyle(container);
            if (computedStyle.position !== 'fixed') {
                container.style.position = 'fixed';
            }
            
            const notification = document.createElement('div');
            notification.className = `wam-notification ${type}`;
            
            const icons = {
                success: 'fa-check-circle',
                error: 'fa-exclamation-circle',
                warning: 'fa-exclamation-triangle',
                info: 'fa-info-circle'
            };
            
            notification.innerHTML = `
                <div class="notification-icon"><i class="fas ${icons[type] || 'fa-info-circle'}"></i></div>
                <div class="notification-message">${message}</div>
            `;
            container.appendChild(notification);
            
            // Trigger animation
            requestAnimationFrame(() => {
                notification.classList.add('show');
            });
            
            // Auto-remove after 5 seconds
            setTimeout(() => { 
                notification.classList.remove('show'); 
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, 5000);
        }
    </script>
    <link rel="stylesheet" href="<?php echo $path_prefix; ?>assets/css/style.css?v=<?php echo urlencode($asset_version); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="<?php echo $path_prefix; ?>assets/js/script.js?v=<?php echo urlencode($asset_version); ?>" defer></script>
</head>
<body class="app-layout">
    <div class="sidebar-overlay" id="sidebar-overlay"></div>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <i class="fas fa-server"></i>
            <span>Meu Repositório</span>
        </div>
        <nav class="sidebar-nav">
            <a href="<?php echo $path_prefix; ?>index.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
                <i class="fas fa-chart-line"></i><span class="nav-label">Dashboard</span>
            </a>
            
            <div class="sidebar-separator"><span>Repositório</span></div>
            
            <a href="<?php echo $app_prefix; ?>plugins.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'plugins.php' || basename($_SERVER['PHP_SELF']) == 'plugin_edit.php') ? 'active' : ''; ?>">
                <i class="fas fa-box"></i><span class="nav-label">Plugins</span>
            </a>
            <a href="<?php echo $app_prefix; ?>tokens.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'tokens.php' ? 'active' : ''; ?>">
                <i class="fas fa-key"></i><span class="nav-label">Endpoints API</span>
            </a>
            <?php if (Auth::isAdmin()): ?>
            <a href="<?php echo $app_prefix; ?>licenses.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'licenses.php' ? 'active' : ''; ?>">
                <i class="fas fa-certificate"></i><span class="nav-label">Tokens de Clientes</span>
            </a>
            <?php endif; ?>

            <div class="sidebar-separator"><span>Gestão</span></div>
            <a href="<?php echo $admin_prefix; ?>connected_sites.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'connected_sites.php' ? 'active' : ''; ?>">
                <i class="fas fa-globe"></i><span class="nav-label">Sites Conectados</span>
            </a>
            <a href="<?php echo $admin_prefix; ?>plugin_trash.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'plugin_trash.php' ? 'active' : ''; ?>">
                <i class="fas fa-trash-alt"></i><span class="nav-label">Lixeira de Plugins</span>
            </a>
            <?php if (Auth::isAdmin()): ?>
            <a href="<?php echo $admin_prefix; ?>download_limits.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'download_limits.php' ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i><span class="nav-label">Limites de Download</span>
            </a>
            <?php 
                $stmt_sidebar = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'client_plugin_path'");
                $client_path_sidebar = $stmt_sidebar->fetchColumn();
                if ($client_path_sidebar && Auth::isAdmin()): 
            ?>
            <a href="<?php echo $path_prefix . $client_path_sidebar; ?>" class="nav-item" download>
                <i class="fas fa-download"></i><span class="nav-label">Download Client</span>
            </a>
            <?php endif; ?>
            <?php endif; ?>
            
            <?php if (Auth::isAdmin()): ?>
            <div class="sidebar-separator"><span>Sistema</span></div>
            <a href="<?php echo $admin_prefix; ?>users.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i><span class="nav-label">Usuários</span>
            </a>
            <a href="<?php echo $admin_prefix; ?>settings.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'active' : ''; ?>">
                <i class="fas fa-cog"></i><span class="nav-label">Configurações</span>
            </a>
            <a href="<?php echo $admin_prefix; ?>cron_jobs.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'cron_jobs.php' ? 'active' : ''; ?>">
                <i class="fas fa-clock"></i><span class="nav-label">Cron Jobs</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                <div class="user-details">
                    <span class="u-name"><?php echo htmlspecialchars($user_name); ?></span>
                    <span class="u-role"><?php echo ucfirst($user_role); ?></span>
                </div>
            </div>
            <a href="<?php echo $path_prefix; ?>logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i><span class="logout-label">Sair do Sistema</span>
            </a>
        </div>
    </aside>

    <main class="main-content">
        <header class="top-bar">
            <button class="mobile-menu-toggle" id="mobile-menu-toggle">
                <i class="fas fa-bars"></i>
            </button>
            <button class="sidebar-collapse-toggle" id="sidebar-collapse-toggle" aria-label="Recolher menu lateral" title="Recolher menu lateral">
                <i class="fas fa-angle-left"></i>
                <span class="toggle-text">Menu</span>
            </button>
            <div class="page-title">
                <?php 
                $titles = [
                    'index.php' => 'Dashboard Principal',
                    'plugins.php' => 'Catálogo de Plugins',
                    'tokens.php' => 'Endpoint API',
                    'licenses.php' => 'Tokens de Clientes',
                    'connected_sites.php' => 'Sites Conectados',
                    'plugin_trash.php' => 'Lixeira de Plugins',
                    'download_limits.php' => 'Limites de Download',
                    'users.php' => 'Gerenciamento de Usuários',
                    'settings.php' => 'Configurações Globais',
                    'cron_jobs.php' => 'Cron Jobs'
                ];
                echo $titles[basename($_SERVER['PHP_SELF'])] ?? 'Sistema Repositório';
                ?>
            </div>
            <div class="top-bar-actions" style="display: flex; align-items: center; gap: 12px;">
                <span id="session-timer" style="color: #94a3b8; font-size: 12px; font-weight: 500; display: flex; align-items: center; gap: 6px; background: #f1f5f9; padding: 5px 10px; border-radius: 6px;">
                    <i class="fas fa-hourglass-half"></i> Sessão: <span id="timer-countdown">30:00</span>
                </span>
                <div class="version-badge">
                    <i class="fas fa-code-branch"></i>
                    v<?php echo APP_VERSION; ?>
                </div>
            </div>
            <script>
                // Session countdown logic
                (function() {
                    let timeLeft = <?php echo SESSION_TIMEOUT_SECONDS; ?>;
                    const timerDisplay = document.getElementById('timer-countdown');
                    const sessionContainer = document.getElementById('session-timer');
                    
                    if (!timerDisplay) return;

                    const timerInterval = setInterval(() => {
                        timeLeft--;
                        
                        if (timeLeft <= 0) {
                            clearInterval(timerInterval);
                            timerDisplay.textContent = "Expirada";
                            window.location.href = '<?php echo $path_prefix; ?>logout.php';
                            return;
                        }
                        
                        const m = Math.floor(timeLeft / 60);
                        const s = timeLeft % 60;
                        timerDisplay.textContent = `${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
                        
                        if (timeLeft < 300) { // Less than 5 mins
                            sessionContainer.style.color = '#ef4444';
                            sessionContainer.style.background = '#fef2f2';
                        }
                    }, 1000);
                })();

                // Sidebar collapse toggle with localStorage persistence.
                // Kept inline to work even when external JS is cached.
                (function () {
                    const collapseBtn = document.getElementById('sidebar-collapse-toggle');
                    if (!collapseBtn) return;

                    const desktopMedia = window.matchMedia('(max-width: 1024px)');
                    const icon = collapseBtn.querySelector('i');
                    const text = collapseBtn.querySelector('.toggle-text');

                    function syncButton() {
                        const collapsed = document.body.classList.contains('sidebar-collapsed');
                        if (icon) {
                            icon.className = collapsed ? 'fas fa-angle-right' : 'fas fa-angle-left';
                        }
                        if (text) {
                            text.textContent = collapsed ? 'Expandir' : 'Menu';
                        }
                        collapseBtn.setAttribute('aria-label', collapsed ? 'Expandir menu lateral' : 'Recolher menu lateral');
                        collapseBtn.setAttribute('title', collapsed ? 'Expandir menu lateral' : 'Recolher menu lateral');
                    }

                    function applyStoredState() {
                        if (desktopMedia.matches) {
                            document.body.classList.remove('sidebar-collapsed');
                            syncButton();
                            return;
                        }

                        const collapsed = localStorage.getItem('wamSidebarCollapsed') === '1';
                        document.body.classList.toggle('sidebar-collapsed', collapsed);
                        syncButton();
                    }

                    applyStoredState();

                    collapseBtn.addEventListener('click', function (e) {
                        e.preventDefault();
                        if (desktopMedia.matches) return;

                        const collapsed = document.body.classList.toggle('sidebar-collapsed');
                        localStorage.setItem('wamSidebarCollapsed', collapsed ? '1' : '0');
                        syncButton();
                    });

                    window.addEventListener('resize', applyStoredState);
                })();
            </script>
        </header>
        <div class="content-wrapper">
<?php // Content starts here ?>
