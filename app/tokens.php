<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/csrf.php';

Auth::requireLogin();

$user_id = $_SESSION['user_id'];
$is_admin = Auth::isAdmin();

// Active Tab Logic
$active_tab = $_GET['tab'] ?? 'meus';

// Fetch current user Details including associated license secret
$u_stmt = $pdo->prepare("SELECT u.*, l.secret as license_secret 
                       FROM users u 
                       LEFT JOIN client_licenses l ON u.client_license_id = l.id 
                       WHERE u.id = ?");
$u_stmt->execute([$user_id]);
$user_data = $u_stmt->fetch();
$license_secret = $user_data['license_secret'] ?? null;

// Fetch global plugin count for '*' tokens
$total_plugins_count = $pdo->query("SELECT COUNT(*) FROM plugins WHERE deleted_at IS NULL AND status = 'publish'")->fetchColumn();

// Fetch Tokens based on tab with count of active sites and license inheritance
$query_base = "SELECT t.*, u.name as owner_name, l.secret as owner_license_secret,
               (SELECT COUNT(*) FROM connected_sites WHERE token_id = t.id) as active_sites_count 
               FROM api_tokens t 
               JOIN users u ON t.user_id = u.id 
               LEFT JOIN client_licenses l ON u.client_license_id = l.id";

if ($active_tab === 'meus') {
    $stmt = $pdo->prepare("$query_base WHERE t.user_id = ? ORDER BY t.created_at DESC");
    $stmt->execute([$user_id]);
} else {
    if (!$is_admin) {
        header("Location: tokens.php?tab=meus");
        exit;
    }
    $stmt = $pdo->prepare("$query_base WHERE t.user_id != ? ORDER BY t.created_at DESC");
    $stmt->execute([$user_id]);
}
$tokens = $stmt->fetchAll();

// Fetch plugins for calculation and autocomplete
// We fetch everything for the count calculation, but JS will filter for autocomplete
$stmt = $pdo->query("SELECT id, name, slug, allowed_tokens, author_id FROM plugins WHERE deleted_at IS NULL AND status = 'publish' ORDER BY name ASC");
$available_plugins = $stmt->fetchAll();
$available_plugins = array_map(function($p) {
    $allowed = $p['allowed_tokens'] ?? '';
    if (empty($allowed)) $status = 'Privado';
    elseif ($allowed === '*') $status = 'Público';
    else $status = 'Restrito';
    $p['status_label'] = $status;
    return $p;
}, $available_plugins);
$plugins_json = json_encode($available_plugins);

$csrf_token = CSRF::generateToken();
include '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/plugins.css">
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

/* Reference Design Support */
.font-mono { font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace; }
.mrs-input-copy { font-size: 11px !important; background: #f8fafc !important; border: 1px solid var(--border) !important; padding: 6px 10px !important; border-radius: 6px 0 0 6px !important; flex: 1; }
.mrs-copy-btn { padding: 6px 12px !important; border-radius: 0 6px 6px 0 !important; border-left: none !important; }
.sites-popup { position: absolute; bottom: 100%; left: 0; background: #fff; border: 1px solid var(--border); padding: 15px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); z-index: 100; min-width: 280px; display: none; margin-bottom: 10px; }
.sites-popup.show { display: block; }
.sites-list { margin: 0; padding: 0; list-style: none; max-height: 200px; overflow-y: auto; }
.sites-list li { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px dashed #edf2f7; font-size: 12px; }
.sites-list li:last-child { border-bottom: none; }
.border-bottom-dashed { border-bottom: 1px dashed var(--primary); }
</style>
<?php

// Construct base endpoint URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'];
$api_base = $protocol . $host . "/wp-json/wp/v2/wpm_updater";
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="h4 font-weight-bold mb-0">Endpoint API</h2>
        <p class="text-muted small mb-0">Gerencie o acesso externo ao seu repositório de plugins.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openTokenModal()">
        <i class="fas fa-plus"></i> Novo Token
    </button>
</div>

<!-- Tabs Navigation -->
<div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); background: #fff; margin-bottom: 30px; border-radius: 12px 12px 0 0; overflow: hidden; padding-right: 15px;">
    <div style="display: flex;">
        <a href="?tab=meus" class="tab-link <?php echo $active_tab === 'meus' ? 'active' : ''; ?>">
            <i class="fas fa-link"></i> Meus endpoints
            <?php if ($active_tab === 'meus'): ?>
                <span class="count-badge" id="token-counter"><?php echo count($tokens); ?></span>
            <?php endif; ?>
        </a>
        <?php if ($is_admin): ?>
        <a href="?tab=clientes" class="tab-link <?php echo $active_tab === 'clientes' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Clientes
            <?php if ($active_tab === 'clientes'): ?>
                <span class="count-badge" id="token-counter"><?php echo count($tokens); ?></span>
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

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th class="px-4" style="width: 25%;">Token / Nome</th>
                        <th>Proprietário</th>
                        <th>Status</th>
                        <th>Plugins</th>
                        <th>Ativações</th>
                        <th>Detalhes</th>
                        <th class="text-right px-4">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tokens)): ?>
                        <tr><td colspan="7" class="text-center py-5">Nenhum token encontrado nesta categoria.</td></tr>
                    <?php else: ?>
                        <?php foreach ($tokens as $t): 
                            $is_expired = $t['expires_at'] && strtotime($t['expires_at']) < time();
                            $status_label = ($t['status'] === 'active' && !$is_expired) ? 'Ativo' : 'Inativo';
                            $status_class = ($t['status'] === 'active' && !$is_expired) ? 'success' : 'secondary';
                            if ($is_expired) {
                                $status_label = 'Expirado';
                                $status_class = 'danger';
                            }
                            
                            $full_endpoint = $api_base . "?token=" . $t['secret'];

                            // Calculate Plugins Count accurately based on ownership and master status
                            $p_count = 0;
                            $allowed_arr = array_filter(explode(',', $t['allowed_plugins'] ?? ''));
                            $admin_arr = array_filter(explode(',', $t['admin_plugins'] ?? ''));
                            $has_wildcard = in_array('*', $allowed_arr);

                            foreach ($available_plugins as $p) {
                                if ($t['is_master']) {
                                    $p_count++;
                                    continue;
                                }

                                $has_access = false;
                                $p_id = (string)$p['id'];
                                $p_allowed_tokens = $p['allowed_tokens'] ?? '';
                                
                                // 1. Check if explicitly allowed on Token (Admin or User list)
                                $is_explicitly_allowed = (in_array($p_id, $allowed_arr) || in_array($p_id, $admin_arr));
                                if ($is_explicitly_allowed) {
                                    $has_access = true;
                                }

                                // 2. Check Wildcard (*) on Token - Includes owner's plugins
                                if (!$has_access && $has_wildcard && $p['author_id'] == $t['user_id']) {
                                    $has_access = true;
                                }

                                if (!$has_access) continue;

                                // 3. Check Visibility/License
                                // If explicitly allowed in the token settings, we count it.
                                // Otherwise (wildcard), we check if it's public or if the token has a specific license.
                                if ($is_explicitly_allowed) {
                                    $p_count++;
                                } else {
                                    // Robust check for public status (matching repository.php)
                                    $is_public_plugin = (strpos($p_allowed_tokens, '*') !== false);
                                    
                                    if ($is_public_plugin) {
                                        $p_count++;
                                    } else {
                                        // Private plugin via wildcard - requires token secret OR owner's license secret
                                        // Robust expansion of allowed tokens (matching repository.php)
                                        $normalized = str_replace([',', ' ', ';', "\r\n", "\n", "\r"], '|', $p_allowed_tokens);
                                        $p_allowed_arr = array_map('trim', explode('|', $normalized));
                                        
                                        if (in_array($t['secret'], $p_allowed_arr) || (!empty($t['owner_license_secret']) && in_array($t['owner_license_secret'], $p_allowed_arr))) {
                                            $p_count++;
                                        }
                                    }
                                }
                            }
                        ?>
                             <tr>
                                <td class="px-4 py-3">
                                    <div class="font-weight-bold text-dark mb-1" style="font-size: 15px;"><?php echo htmlspecialchars($t['name']); ?></div>
                                    <div class="d-flex">
                                        <input type="text" value="<?php echo $t['secret']; ?>" 
                                               class="mrs-input-copy font-mono text-muted" readonly 
                                               id="token-<?php echo $t['id']; ?>">
                                        <button class="btn btn-light border mrs-copy-btn" 
                                                onclick="copySpecificToken('<?php echo $full_endpoint; ?>')" 
                                                title="Copiar URL Completa">
                                            <i class="far fa-copy"></i>
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-dark font-weight-medium"><?php echo htmlspecialchars($t['owner_name']); ?></div>
                                    <?php if ($t['is_master']): ?>
                                        <span class="badge badge-primary x-small">MASTER TOKEN</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $status_class; ?>">
                                        <?php echo $status_label; ?>
                                    </span>
                                </td>
                                <td class="text-primary font-weight-bold" style="font-size: 15px;">
                                    <?php echo $p_count; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 700; font-size: 16px;">
                                        <?php echo $t['active_sites_count']; ?> 
                                        <span class="text-muted" style="font-size: 12px; font-weight: 400;">/ <?php echo $t['connection_limit'] > 0 ? $t['connection_limit'] : '∞'; ?></span>
                                    </div>
                                    <div class="position-relative mt-1">
                                        <div id="popup-<?php echo $t['id']; ?>" class="sites-popup">
                                            <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                                <span class="font-weight-bold small text-muted">SITES ATIVOS</span>
                                                <i class="fas fa-times cursor-pointer text-muted" onclick="toggleSitesPopup(<?php echo $t['id']; ?>)"></i>
                                            </div>
                                            <ul class="sites-list" id="list-<?php echo $t['id']; ?>">
                                                <li class="text-muted small py-3 justify-content-center">Carregando...</li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="small" style="line-height: 1.6;">
                                        <div><i class="far fa-calendar-alt mr-1 text-muted"></i> <strong><?php echo $t['expires_at'] ? date('d/m/Y', strtotime($t['expires_at'])) : 'Vitalício'; ?></strong></div>
                                        <div title="<?php echo htmlspecialchars($t['allowed_domains']); ?>"><i class="fas fa-globe mr-1 text-muted"></i> <strong>Domínios:</strong> <?php echo $t['allowed_domains'] === '*' ? 'Público' : 'Restrito'; ?></div>
                                    </div>
                                </td>
                                <td class="text-right px-4">
                                    <div class="d-flex justify-content-end gap-1">
                                        <button class="btn btn-sm btn-light border" onclick='openTokenModal(<?php echo json_encode($t); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <a href="token_process.php?action=delete&id=<?php echo $t['id']; ?>&csrf_token=<?php echo $csrf_token; ?>&tab=<?php echo $active_tab; ?>" 
                                           class="btn btn-sm btn-light border text-danger" 
                                           onclick="return confirm('Excluir este token?')">
                                            <i class="fas fa-trash"></i>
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

<!-- Token Modal -->
<div id="tokenModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 800px;">
        <div class="modal-header">
            <h2 id="modalTitle">Configurações do Token de API</h2>
            <button type="button" class="modal-close" onclick="closeModal('tokenModal')">&times;</button>
        </div>
        <form action="token_process.php" method="POST" id="tokenForm" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
            <div class="modal-body">
                <input type="hidden" name="action" id="tokenAction" value="generate">
                <input type="hidden" name="id" id="tokenId" value="0">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="tab" value="<?php echo $active_tab; ?>">

                <!-- Endpoint URL -->
                <div class="wam-input-group d-none" id="endpointVisibility">
                    <label>URL do Endpoint (Copie para o Plugin Cliente)</label>
                    <div class="mrs-plugin-search-container d-flex">
                        <div class="flex-1">
                            <input type="text" readonly id="endpointUrl" class="bg-light font-mono" style="font-size: 13px; height: 52px;">
                        </div>
                        <button type="button" class="btn btn-primary ml-2 px-4" onclick="copyText(document.getElementById('endpointUrl').value)" style="height: 52px;">
                            <i class="fas fa-copy mr-1"></i> Copiar URL
                        </button>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Nome identificador do Token</label>
                            <input type="text" name="name" id="tokenName" placeholder="Ex: Cliente Alpha" required>
                        </div>
                        <div class="wam-input-group">
                            <label>Validade (Quando expira o Token)</label>
                            <input type="date" name="expires_at" id="tokenExpires" onchange="updateStatusReadonly()">
                        </div>
                        <div class="wam-input-group">
                            <label>Status</label>
                            <input type="text" id="tokenStatusDisplay" readonly class="bg-light font-weight-bold">
                            <input type="hidden" name="status" id="tokenStatus">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Limite (Total de Downloads do Token)</label>
                            <input type="number" name="limit_total" id="tokenLimitTotal" placeholder="0 = Ilimitado">
                        </div>
                        <div class="wam-input-group">
                            <label>Limite Plugins\Site (Downloads p/ Site/Dia)</label>
                            <input type="number" name="limit_per_site" id="tokenLimitSite" placeholder="0 = Ilimitado">
                        </div>
                        <div class="wam-input-group">
                            <label>Limite total Toke (Total de Sites Conectados)</label>
                            <input type="number" name="connection_limit" id="tokenConnection" placeholder="0 = Ilimitado">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="wam-input-group">
                            <label>Domínios Permitidos (* para todos ou separados por vírgula)</label>
                            <textarea name="allowed_domains" id="tokenDomains" placeholder="Ex: *.wpmasters.com.br, meu-cliente.com" style="min-height: 100px;"></textarea>
                        </div>

                        <!-- Plugins Permitidos (User List) -->
                        <div class="wam-input-group">
                            <label>Plugins Permitidos</label>
                            <div class="mrs-plugin-search-container d-flex">
                                <div class="plugin-results-list flex-1">
                                    <input type="text" id="allowedSearch" placeholder="Busque plugins por nome ou slug..." autocomplete="off">
                                    <div id="allowedDropdown" class="plugin-autocomplete-dropdown"></div>
                                </div>
                                <button type="button" class="btn btn-light border px-4 ml-2" style="height: 52px;" onclick="addAllAllowed()"><i class="fas fa-globe mr-1"></i> Todos (*)</button>
                            </div>
                            
                            <input type="hidden" name="allowed_plugins" id="tokenAllowedPlugins">
                            <div id="allowedChips" class="d-flex flex-wrap gap-2 p-3 bg-light rounded border min-height-80">
                                <div class="w-100 text-center text-muted small py-3">Nenhum plugin selecionado.</div>
                            </div>
                        </div>

                        <!-- Plugins Extras -->
                        <div id="adminPluginsSection" class="mt-4 pt-4 border-top" style="display: none;">
                            <?php if ($is_admin): ?>
                                <div class="d-flex align-items-center mb-4 bg-light p-3 rounded border">
                                    <div class="mr-3">
                                        <label class="wam-switch">
                                            <input type="checkbox" id="tokenIsMaster" name="is_master">
                                            <span class="wam-slider"></span>
                                        </label>
                                    </div>
                                    <div>
                                        <label for="tokenIsMaster" class="mb-0 font-weight-bold text-primary cursor-pointer">Token Master (Acesso a TODO o repositório)</label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="wam-input-group mb-2">
                                <label>Plugins Extras (Adicionados pelo Admin)</label>
                                <?php if ($is_admin): ?>
                                    <div class="mrs-plugin-search-container d-flex">
                                        <div class="plugin-results-list flex-1">
                                            <input type="text" id="adminSearch" placeholder="Busque plugins extras..." autocomplete="off">
                                            <div id="adminDropdown" class="plugin-autocomplete-dropdown"></div>
                                        </div>
                                        <button type="button" class="btn btn-light border ml-2" style="height: 52px;" onclick="addAllAdmin()"><i class="fas fa-plus mr-1"></i> Todos</button>
                                    </div>
                                <?php endif; ?>

                                <input type="hidden" name="admin_plugins" id="tokenAdminPlugins">
                                <div id="adminChips" class="d-flex flex-wrap gap-2 p-3 bg-light rounded border min-height-80 mb-2"></div>
                                
                                <div class="mrs-success-box">
                                    ℹ️ <strong>Plugins Extras:</strong> Estes plugins são adicionados pelo administrador e estão disponíveis para este token. <?php echo $is_admin ? 'O usuário não pode removê-los.' : 'Você não pode removê-los.'; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div> <!-- End modal-body -->

            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('tokenModal')">Cancelar</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-2"></i> Salvar Configurações do Token
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const isAdmin = <?php echo $is_admin ? 'true' : 'false'; ?>;
const userLicenseSecret = <?php echo json_encode($license_secret); ?>;
const allPlugins = <?php echo $plugins_json; ?>;
const apiBaseUrl = "<?php echo $api_base; ?>";

function updateStatusReadonly() {
    const expiresInput = document.getElementById('tokenExpires');
    const display = document.getElementById('tokenStatusDisplay');
    const hidden = document.getElementById('tokenStatus');
    
    if (!expiresInput.value) {
        display.value = 'Ativo (Vitalício)';
        display.style.color = '#059669';
        hidden.value = 'active';
        return;
    }

    const expires = new Date(expiresInput.value + 'T23:59:59');
    const now = new Date();

    if (expires < now) {
        display.value = 'Inativo (Expirado)';
        display.style.color = '#dc2626';
        hidden.value = 'inactive';
    } else {
        display.value = 'Ativo (Dentro do prazo)';
        display.style.color = '#059669';
        hidden.value = 'active';
    }
}

/**
 * Renders a MRS style badge
 */
function renderBadge(id, listType) {
    const canRemove = isAdmin || listType !== 'admin';
    
    if (id === '*') {
        return `
            <span class="mrs-plugin-badge">
                Todos os Plugins (*) 
                <span class="mrs-vis-mini-badge">Público</span>
                ${canRemove ? `<span class="fas fa-times-circle remove-plugin ml-2" onclick="removePluginId('${id}', '${listType}')"></span>` : ''}
            </span>`;
    }

    const plugin = allPlugins.find(p => p.id == id);
    if (!plugin) return `<span class="mrs-plugin-badge">ID ${id} ${canRemove ? `<span class="fas fa-times-circle remove-plugin ml-2" onclick="removePluginId('${id}', '${listType}')"></span>` : ''}</span>`;

    const isPublic = plugin.allowed_tokens === '*';
    const visLabel = isPublic ? 'Público' : 'Privado';
    const visClass = isPublic ? '' : 'private';

    return `
        <span class="mrs-plugin-badge">
            ${plugin.name}
            <span class="mrs-vis-mini-badge ${visClass}">${visLabel}</span>
            ${canRemove ? `<span class="fas fa-times-circle remove-plugin ml-2" onclick="removePluginId('${id}', '${listType}')"></span>` : ''}
        </span>`;
}

function updateChips(listType) {
    const inputId = listType === 'allowed' ? 'tokenAllowedPlugins' : 'tokenAdminPlugins';
    const containerId = listType === 'allowed' ? 'allowedChips' : 'adminChips';
    
    const input = document.getElementById(inputId);
    const container = document.getElementById(containerId);
    if (!input || !container) return;

    const ids = input.value.split(',').filter(x => x.trim() !== '');
    
    container.innerHTML = '';
    if (ids.length === 0) {
        if (listType === 'allowed') container.innerHTML = '<div class="w-100 text-center text-muted small py-3">Nenhum plugin selecionado.</div>';
        return;
    }

    ids.forEach(id => {
        container.insertAdjacentHTML('beforeend', renderBadge(id, listType));
    });
}

function addPluginId(id, listType) {
    const inputId = listType === 'allowed' ? 'tokenAllowedPlugins' : 'tokenAdminPlugins';
    const input = document.getElementById(inputId);
    let ids = input.value.split(',').filter(x => x.trim() !== '');
    
    if (!ids.includes(id.toString())) {
        ids.push(id.toString());
        input.value = ids.join(',');
        updateChips(listType);
    }
}

function removePluginId(id, listType) {
    const inputId = listType === 'allowed' ? 'tokenAllowedPlugins' : 'tokenAdminPlugins';
    const input = document.getElementById(inputId);
    let ids = input.value.split(',').filter(x => x.trim() !== '');
    
    ids = ids.filter(x => x !== id.toString());
    input.value = ids.join(',');
    updateChips(listType);
}

function addAllAllowed() { addPluginId('*', 'allowed'); }
function addAllAdmin() { addPluginId('*', 'admin'); }

// Autocomplete Logic
function initAutocomplete(inputId, dropdownId, listType) {
    const input = document.getElementById(inputId);
    const dropdown = document.getElementById(dropdownId);
    if (!input || !dropdown) return;

    input.addEventListener('input', function() {
        const val = this.value.toLowerCase().trim();
        dropdown.innerHTML = '';
        
        if (val.length < 1) {
            dropdown.style.display = 'none';
            return;
        }

        const matches = allPlugins.filter(p => {
            // Admin sees all
            if (<?php echo $is_admin ? 'true' : 'false'; ?>) return true;

            // Regular user:
            // 1. Owns the plugin
            if (p.author_id == <?php echo $user_id; ?>) return true;

            // 2. Plugin is inherited (via license_secret)
            const userLicenseSecret = <?php echo json_encode($license_secret); ?>;
            if (userLicenseSecret) {
                const allowedStr = p.allowed_tokens || '';
                const allowedArr = allowedStr.split(',').map(s => s.trim());
                if (allowedArr.includes(userLicenseSecret)) return true;
            }
            
            return false;
        }).filter(p => {
            // After access filter, apply search text filter
            return p.name.toLowerCase().includes(val) || 
                   p.slug.toLowerCase().includes(val);
        }).slice(0, 10);

        if (matches.length > 0) {
            matches.forEach(p => {
                const item = document.createElement('div');
                item.className = 'plugin-autocomplete-item';
                
                let badgeClass = 'badge-secondary';
                if (p.status_label === 'Público') badgeClass = 'badge-success';
                else if (p.status_label === 'Restrito') badgeClass = 'badge-warning';
                else if (p.status_label === 'Privado') badgeClass = 'badge-danger';

                item.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <div>
                            <strong>${p.name}</strong>
                            <div class="text-muted x-small">${p.slug}</div>
                        </div>
                        <span class="badge ${badgeClass}" style="transform: scale(0.8); transform-origin: right;">${p.status_label}</span>
                    </div>
                `;
                item.onclick = function() {
                    addPluginId(p.id, listType);
                    input.value = '';
                    dropdown.style.display = 'none';
                };
                dropdown.appendChild(item);
            });
            dropdown.style.display = 'block';
        } else {
            dropdown.style.display = 'none';
        }
    });

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.style.display = 'none';
        }
    });
}

function openTokenModal(data = null) {
    const form = document.getElementById('tokenForm');
    form.reset();
    
    document.getElementById('tokenAction').value = 'generate';
    document.getElementById('tokenId').value = 0;
    document.getElementById('modalTitle').innerText = 'Adicionar Novo Token de API';
    document.getElementById('endpointVisibility').classList.add('d-none');
    document.getElementById('tokenAllowedPlugins').value = '';
    if (document.getElementById('tokenAdminPlugins')) document.getElementById('tokenAdminPlugins').value = '';

    if (data) {
        document.getElementById('tokenAction').value = 'update';
        document.getElementById('tokenId').value = data.id;
        document.getElementById('modalTitle').innerText = 'Editar Token: ' + (data.name || 'Token'); 
        document.getElementById('tokenName').value = data.name;
        document.getElementById('tokenExpires').value = data.expires_at ? data.expires_at.split(' ')[0] : '';
        document.getElementById('tokenLimitTotal').value = data.limit_total;
        document.getElementById('tokenLimitSite').value = data.limit_per_site;
        document.getElementById('tokenConnection').value = data.connection_limit;
        document.getElementById('tokenDomains').value = data.allowed_domains;
        document.getElementById('tokenAllowedPlugins').value = data.allowed_plugins || '';
        
        if (document.getElementById('tokenAdminPlugins')) {
            document.getElementById('tokenAdminPlugins').value = data.admin_plugins || '';
            const isMasterEl = document.getElementById('tokenIsMaster');
            if (isMasterEl) isMasterEl.checked = (data.is_master == 1);
        }

        // Show endpoint
        document.getElementById('endpointVisibility').classList.remove('d-none');
        document.getElementById('endpointUrl').value = apiBaseUrl + '?token=' + data.secret;
    }
    
    updateStatusReadonly();
    updateChips('allowed');
    
    // Manage Admin Plugins visibility for non-admins
    const adminPluginsValue = data ? (data.admin_plugins || '') : '';
    const hasAdminPlugins = adminPluginsValue.trim().length > 0;
    
    if (isAdmin || hasAdminPlugins) {
        document.getElementById('adminPluginsSection').style.display = 'block';
        updateChips('admin');
    } else {
        document.getElementById('adminPluginsSection').style.display = 'none';
    }
    
    openModal('tokenModal');
}

function copySpecificToken(val) {
    navigator.clipboard.writeText(val).then(() => {
        if (typeof wamShowNotification === 'function') {
            wamShowNotification('success', 'URL do Endpoint copiada!');
        } else {
            alert('URL copiada!');
        }
    });
}

const activePopups = new Set();

function toggleSitesPopup(id) {
    const popup = document.getElementById('popup-' + id);
    const list = document.getElementById('list-' + id);
    
    if (popup.classList.contains('show')) {
        popup.classList.remove('show');
        activePopups.delete(id);
        return;
    }

    // Close others
    activePopups.forEach(openId => {
        document.getElementById('popup-' + openId).classList.remove('show');
        activePopups.delete(openId);
    });

    popup.classList.add('show');
    activePopups.add(id);

    // Fetch sites
    const fd = new FormData();
    fd.append('action', 'fetch_sites');
    fd.append('id', id);
    fd.append('csrf_token', '<?php echo $csrf_token; ?>');

    fetch('token_process.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            if (data.sites.length === 0) {
                list.innerHTML = '<li class="text-muted small py-3 justify-content-center">Nenhum site conectado</li>';
            } else {
                list.innerHTML = data.sites.map(s => `
                    <li>
                        <span title="${s.site_url}">${s.site_host || new URL(s.site_url).hostname}</span>
                        <i class="fas fa-unlink text-danger cursor-pointer ml-2" 
                           title="Desconectar Site" 
                           onclick="disconnectSite(${id}, '${s.site_url}')"></i>
                    </li>
                `).join('');
            }
        }
    })
    .catch(e => {
        list.innerHTML = '<li class="text-danger small py-3 justify-content-center">Erro ao carregar</li>';
    });
}

function disconnectSite(tokenId, siteUrl) {
    if (!confirm('Deseja desconectar este site?')) return;

    const fd = new FormData();
    fd.append('action', 'disconnect_site');
    fd.append('id', tokenId);
    fd.append('site_url', siteUrl);
    fd.append('csrf_token', '<?php echo $csrf_token; ?>');

    fetch('token_process.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            toggleSitesPopup(tokenId); // Refresh
            // Optional: location.reload() or decrement counter in UI
        }
    });
}

function copyText(val) {
    navigator.clipboard.writeText(val).then(() => {
        if (typeof wamShowNotification === 'function') {
            wamShowNotification('success', 'Token copiado!');
        } else {
            alert('Copiado com sucesso!');
        }
    }).catch(() => {
        alert('Erro ao copiar.');
    });
}

document.addEventListener('DOMContentLoaded', function() {
    initAutocomplete('allowedSearch', 'allowedDropdown', 'allowed');
    if (<?php echo $is_admin ? 'true' : 'false'; ?>) {
        initAutocomplete('adminSearch', 'adminDropdown', 'admin');
    }

    // Notification system
    const urlParams = new URLSearchParams(window.location.search);
    const msg = urlParams.get('msg');
    
    if (msg && typeof wamShowNotification === 'function') {
        const messages = {
            'created': 'Endpoint criado com sucesso!',
            'updated': 'Endpoint atualizado com sucesso!',
            'deleted': 'Endpoint excluído!',
            'limit_exceeded': `Limite de tokens excedido. Seu plano permite apenas ${urlParams.get('limit') || 1} tokens. Contate o administrador.`
        };
        if (messages[msg]) {
            const type = msg === 'limit_exceeded' ? 'error' : 'success';
            setTimeout(() => wamShowNotification(type, messages[msg]), 100);
            window.history.replaceState({}, document.title, window.location.pathname + (urlParams.get('tab') ? '?tab=' + urlParams.get('tab') : ''));
        }
    }
    // Table filtering logic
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
            const counter = document.getElementById('token-counter');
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
