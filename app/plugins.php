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

// Fetch plugins based on tab
if ($active_tab === 'meus') {
    // 1. Plugins owned by user
    $sql = "SELECT p.*, u.name as owner_name, 0 as is_inherited 
            FROM plugins p 
            JOIN users u ON p.author_id = u.id 
            WHERE p.author_id = ? AND p.deleted_at IS NULL";
    $params = [$user_id];
    
    // 2. Plugins inherited via client_license_id (if exists)
    if ($license_secret) {
        $sql .= " UNION 
                  SELECT p.*, u.name as owner_name, 1 as is_inherited 
                  FROM plugins p 
                  JOIN users u ON p.author_id = u.id 
                  WHERE p.author_id != ? AND p.deleted_at IS NULL 
                  AND (p.allowed_tokens LIKE ? OR p.allowed_tokens LIKE ? OR p.allowed_tokens LIKE ?)";
        $params = array_merge($params, [
            $user_id, 
            "%$license_secret%", 
            "%, $license_secret%",
            "$license_secret,%"
        ]);
    }
    
    $stmt = $pdo->prepare($sql . " ORDER BY created_at DESC");
    $stmt->execute($params);
} else {
    if (!$is_admin) {
        header("Location: plugins.php?tab=meus");
        exit;
    }
    $stmt = $pdo->prepare("SELECT p.*, u.name as owner_name, 0 as is_inherited FROM plugins p JOIN users u ON p.author_id = u.id WHERE p.author_id != ? AND p.deleted_at IS NULL ORDER BY p.created_at DESC");
    $stmt->execute([$user_id]);
}
$plugins = $stmt->fetchAll();

// Add 'Inherited' tag logic and sort
$plugins = array_map(function($p) {
    $p['is_inherited'] = (bool)($p['is_inherited'] ?? false);
    return $p;
}, $plugins);

// Fetch user's client tokens for selection helper
$stmt = $pdo->prepare("SELECT * FROM client_licenses WHERE user_id = ? ORDER BY name ASC");
$stmt->execute([$user_id]);
$client_tokens = $stmt->fetchAll();
$client_tokens_json = json_encode($client_tokens);

// Fetch current user details for defaults
$curr_user = $pdo->prepare("SELECT site_url, name FROM users WHERE id = ?");
$curr_user->execute([$user_id]);
$user_details = $curr_user->fetch();
$default_site_url = $user_details['site_url'] ?? '';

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
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="h4 font-weight-bold mb-0">Plugins do Repositório</h2>
        <p class="text-muted small mb-0">Visualize e gerencie as versões dos seus pacotes.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openPluginModal()">
        <i class="fas fa-plus"></i> Adicionar Plugin
    </button>
</div>

<!-- Tabs Navigation -->
<div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); background: #fff; margin-bottom: 30px; border-radius: 12px 12px 0 0; overflow: hidden; padding-right: 15px;">
    <div style="display: flex;">
        <a href="?tab=meus" class="tab-link <?php echo $active_tab === 'meus' ? 'active' : ''; ?>">
            <i class="fas fa-box"></i> Meus plugins
            <?php if ($active_tab === 'meus'): ?>
                <span class="count-badge" id="plugin-counter"><?php echo count($plugins); ?></span>
            <?php endif; ?>
        </a>
        <?php if ($is_admin): ?>
        <a href="?tab=clientes" class="tab-link <?php echo $active_tab === 'clientes' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Clientes
            <?php if ($active_tab === 'clientes'): ?>
                <span class="count-badge" id="plugin-counter"><?php echo count($plugins); ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
    </div>
    <div style="display: flex; align-items: center; gap: 10px;">
        <div class="btn-group btn-group-sm bg-light p-1" style="border-radius: 8px; border: 1px solid #e2e8f0; gap: 4px;">
            <button type="button" class="btn btn-sm active filter-btn" data-filter="all" style="font-size: 0.75rem; font-weight: 600; border-radius: 6px; transition: all 0.2s; border: none; padding: 4px 10px;">Todos</button>
            <button type="button" class="btn btn-sm filter-btn" data-filter="publico" data-color="#10b981" style="font-size: 0.75rem; font-weight: 600; border-radius: 6px; transition: all 0.2s; border: none; padding: 4px 10px;">Público</button>
            <button type="button" class="btn btn-sm filter-btn" data-filter="restrito" data-color="#f59e0b" style="font-size: 0.75rem; font-weight: 600; border-radius: 6px; transition: all 0.2s; border: none; padding: 4px 10px;">Restrito</button>
            <button type="button" class="btn btn-sm filter-btn" data-filter="privado" data-color="#ef4444" style="font-size: 0.75rem; font-weight: 600; border-radius: 6px; transition: all 0.2s; border: none; padding: 4px 10px;">Privado</button>
        </div>
        <div style="position: relative; width: 220px;">
            <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.9rem;"></i>
            <input type="text" id="tableSearch" placeholder="Buscar..." 
                   style="width: 100%; padding: 6px 10px 6px 35px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 0.85rem; outline: none; transition: all 0.2s;">
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Identificação</th>
                        <th>Versão</th>
                        <th>Acesso</th>
                        <th>Status / Uso</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($plugins)): ?>
                        <tr><td colspan="5" class="text-center py-5">Nenhum plugin cadastrado ainda.</td></tr>
                    <?php else: ?>
                        <?php foreach ($plugins as $plugin): 
                            $allowed = $plugin['allowed_tokens'] ?? '';
                            $acesso_type = 'privado';
                            if ($allowed === '*') $acesso_type = 'publico';
                            elseif (!empty($allowed)) $acesso_type = 'restrito';
                        ?>
                            <tr data-acesso="<?php echo $acesso_type; ?>">
                                <td>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <div class="font-weight-bold text-dark" style="font-size: 14px; letter-spacing: -0.2px;"><?php echo htmlspecialchars($plugin['name']); ?></div>
                                        <?php if ($plugin['is_inherited']): ?>
                                            <span class="badge badge-danger uppercase" style="font-size: 8px; letter-spacing: 0.5px; background-color: #ef4444; color: #ffffff; padding: 2px 5px;">Herdado</span>
                                        <?php endif; ?>
                                    </div>
                                    <code class="text-muted" style="font-size: 11px; opacity: 0.8;"><?php echo htmlspecialchars($plugin['slug']); ?></code>
                                </td>
                                <td><span class="badge badge-secondary"><?php echo htmlspecialchars($plugin['version']); ?></span></td>
                                <td>
                                    <?php
                                    $allowed = $plugin['allowed_tokens'] ?? '';
                                    if (empty($allowed)) echo '<span class="badge badge-danger">Privado</span>';
                                    elseif ($allowed === '*') echo '<span class="badge badge-success">Público</span>';
                                    else echo '<span class="badge badge-warning">Restrito</span>';
                                    ?>
                                </td>
                                <td>
                                    <div class="small">
                                        <span class="badge badge-<?php echo $plugin['status'] == 'publish' ? 'success' : 'secondary'; ?> mb-1">
                                            <?php echo $plugin['status'] == 'publish' ? 'Ativo' : 'Rascunho'; ?>
                                        </span>
                                    </div>
                                    <div class="small text-muted">
                                        <strong><?php echo $plugin['download_count']; ?></strong> downloads
                                    </div>
                                </td>
                                <td>
                                    <?php if (!$plugin['is_inherited']): ?>
                                        <button type="button" class="btn btn-sm btn-light border" title="Editar" 
                                                onclick='openPluginModal(<?php echo json_encode($plugin); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button onclick="deletePlugin(<?php echo $plugin['id']; ?>)" class="btn btn-sm btn-light text-danger border" title="Mover para Lixeira">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-light border" title="Plugins herdados não podem ser editados">
                                            <i class="fas fa-lock text-muted"></i>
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

<!-- Plugin Modal -->
<div id="pluginModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 800px;">
        <div class="modal-header">
            <h2 id="modalTitle">Adicionar Novo Plugin</h2>
            <button type="button" class="modal-close" onclick="closeModal('pluginModal')">&times;</button>
        </div>
        <form action="plugin_process.php" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
            <div class="modal-body">
                <input type="hidden" name="id" id="plugin_id" value="0">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Nome do Plugin</label>
                            <input type="text" name="name" id="plugin_name" required placeholder="Ex: Meu Plugin Pro">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Slug (Identificador Único)</label>
                            <input type="text" name="slug" id="plugin_slug" required placeholder="meu-plugin-pro">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Versão</label>
                            <input type="text" name="version" id="plugin_version" value="1.0.0" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Status</label>
                            <select name="status" id="plugin_status">
                                <option value="publish">Ativo (Público no Repositório)</option>
                                <option value="draft">Rascunho (Privado)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="wam-input-group">
                    <label>Arquivo Plugin (.zip)</label>
                    <div id="current_file_info" class="mb-2 small text-primary" style="display:none;">
                        <i class="fas fa-file-archive mr-1"></i> Arquivo atual: <span id="current_file_name"></span>
                    </div>
                    <div style="position: relative;">
                        <input type="file" name="plugin_file" id="pluginFile" accept=".zip" class="custom-file-input" style="opacity: 0; position: absolute; width: 100%; height: 100%; cursor: pointer;">
                        <div class="custom-file-label" style="padding: 12px 16px; border: 1px dashed var(--border); border-radius: 8px; background: #f8fafc; text-align: center; color: var(--text-light); font-weight: 600;">
                            Clique aqui para carregar o arquivo .zip
                        </div>
                    </div>
                    <small class="text-muted d-block mt-1">Selecione um arquivo .zip para criar uma nova versão ou atualizar a atual.</small>
                </div>

                <div class="wam-input-group">
                    <label>Licenças Autorizadas (Secrets)</label>
                    <div class="mrs-plugin-search-container d-flex mb-3">
                        <div class="plugin-results-list flex-1">
                            <input type="text" id="clientSearch" placeholder="Busque clientes por nome ou token..." autocomplete="off">
                            <div id="clientDropdown" class="plugin-autocomplete-dropdown"></div>
                        </div>
                        <button type="button" class="btn btn-light border px-4 ml-2" style="height: 52px;" onclick="addPublicAccess()"><i class="fas fa-globe mr-1"></i> Público (*)</button>
                    </div>

                    <textarea name="allowed_tokens" id="plugin_allowed_tokens" rows="3" placeholder="Cole os Secrets separados por vírgula... Use * para público." class="d-none"></textarea>
                    
                    <div id="authorizedClientChips" class="d-flex flex-wrap gap-2 p-3 bg-light rounded border min-height-80">
                        <div class="w-100 text-center text-muted small py-3">Nenhum acesso configurado. (Privado)</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Nome do Autor</label>
                            <input type="text" name="author_name" id="plugin_author_name" value="<?php echo htmlspecialchars($_SESSION['user_name']); ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>URL do Autor</label>
                            <input type="url" name="author_url" id="plugin_author_url" value="<?php echo htmlspecialchars($default_site_url); ?>" placeholder="https://seusite.com">
                        </div>
                    </div>
                </div>
            </div> <!-- End of modal-body -->
 
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('pluginModal')">Cancelar</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-2"></i> Salvar Plugin
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const allClients = <?php echo $client_tokens_json; ?>;
const textarea = document.getElementById('plugin_allowed_tokens');
const chipsContainer = document.getElementById('authorizedClientChips');

function openPluginModal(data = null) {
    const modal = document.getElementById('pluginModal');
    const form = modal.querySelector('form');
    const title = document.getElementById('modalTitle');
    
    // Reset form
    form.reset();
    document.getElementById('plugin_id').value = "0";
    document.getElementById('current_file_info').style.display = 'none';
    document.querySelector('.custom-file-label').textContent = 'Clique aqui para carregar o arquivo .zip';
    textarea.value = '';
    renderChips();
    
    if (data) {
        title.textContent = 'Editar Plugin: ' + data.name;
        document.getElementById('plugin_id').value = data.id;
        document.getElementById('plugin_name').value = data.name;
        document.getElementById('plugin_slug').value = data.slug;
        document.getElementById('plugin_version').value = data.version;
        document.getElementById('plugin_status').value = data.status;
        textarea.value = data.allowed_tokens || '';
        document.getElementById('plugin_author_name').value = data.author_name;
        document.getElementById('plugin_author_url').value = data.author_url;
        
        renderChips();

        if (data.file_path) {
            document.getElementById('current_file_info').style.display = 'block';
            document.getElementById('current_file_name').textContent = data.file_path.split('/').pop();
        }
    } else {
        title.textContent = 'Adicionar Novo Plugin';
    }
    
    openModal('pluginModal');
}

function renderChips() {
    const val = textarea.value.trim();
    chipsContainer.innerHTML = '';
    
    if (!val) {
        chipsContainer.innerHTML = '<div class="w-100 text-center text-muted small py-3">Nenhum acesso configurado. (Privado)</div>';
        return;
    }

    const tokens = val.split(',').map(t => t.trim()).filter(t => t.length > 0);
    
    tokens.forEach(token => {
        const chip = document.createElement('div');
        chip.className = 'mrs-plugin-badge cursor-pointer';
        
        if (token === '*') {
            chip.innerHTML = '<i class="fas fa-globe mr-1 text-info"></i> Público (*) <i class="fas fa-times ml-2 x-small opacity-50"></i>';
            chip.style.borderColor = '#3b82f6';
            chip.style.backgroundColor = '#eff6ff';
            chip.style.color = '#1d4ed8';
        } else {
            const client = allClients.find(c => c.secret === token);
            const clientName = client ? client.name : (token.substring(0, 8) + '...');
            chip.innerHTML = `<i class="fas fa-user mr-1 text-muted"></i> ${clientName} <i class="fas fa-times ml-2 x-small opacity-50"></i>`;
        }
        
        chip.onclick = () => removeToken(token);
        chipsContainer.appendChild(chip);
    });
}

function addToken(token) {
    let currentVal = textarea.value.trim();
    let tokens = currentVal ? currentVal.split(',').map(t => t.trim()).filter(t => t.length > 0) : [];
    
    if (tokens.indexOf(token) === -1) {
        // If adding public access, clear others for clarity (optional, but requested behavior usually implies this)
        if (token === '*') tokens = ['*'];
        else {
            // Remove public if adding specific token
            const publicIdx = tokens.indexOf('*');
            if (publicIdx !== -1) tokens.splice(publicIdx, 1);
            tokens.push(token);
        }
        
        textarea.value = tokens.join(', ');
        renderChips();
    }
}

function removeToken(token) {
    let currentVal = textarea.value.trim();
    let tokens = currentVal.split(',').map(t => t.trim()).filter(t => t.length > 0);
    
    const idx = tokens.indexOf(token);
    if (idx !== -1) {
        tokens.splice(idx, 1);
        textarea.value = tokens.join(', ');
        renderChips();
    }
}

function addPublicAccess() {
    addToken('*');
}

function deletePlugin(id) {
    if (confirm('Deseja mover este plugin para a lixeira?')) {
        window.location.href = 'plugin_process.php?action=delete&id=' + id + '&csrf_token=<?php echo $csrf_token; ?>';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('clientSearch');
    const dropdown = document.getElementById('clientDropdown');

    input.addEventListener('input', function() {
        const val = this.value.toLowerCase().trim();
        dropdown.innerHTML = '';
        
        if (!val) {
            dropdown.style.display = 'none';
            return;
        }

        const matches = allClients.filter(c => 
            c.name.toLowerCase().includes(val) || 
            c.secret.toLowerCase().includes(val)
        ).slice(0, 10);

        if (matches.length > 0) {
            matches.forEach(c => {
                const item = document.createElement('div');
                item.className = 'plugin-autocomplete-item';
                item.innerHTML = `<strong>${c.name}</strong> <span class="text-muted small">(${c.secret.substring(0, 10)}...)</span>`;
                item.onclick = function() {
                    addToken(c.secret);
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

    // Auto-fill version and slug from filename
    const pluginFileInput = document.getElementById('pluginFile');
    const versionInput = document.getElementById('plugin_version');
    const fileLabel = document.querySelector('.custom-file-label');

    pluginFileInput.addEventListener('change', function(e) {
        const fileName = e.target.files[0] ? e.target.files[0].name : '';
        if (fileName) {
            fileLabel.textContent = fileName;
            
            // Extract version and slug
            const versionMatch = fileName.match(/[v-]?(\d+(\.\d+)+)/i);
            
            let slug = "";
            if (versionMatch) {
                // Take everything before the version part
                slug = fileName.split(versionMatch[0])[0];
                versionInput.value = versionMatch[1];
            } else {
                // If no version found, take everything before .zip
                slug = fileName.replace(/\.[^/.]+$/, "");
            }

            // Clean up slug (remove trailing - or _)
            slug = slug.replace(/[-_]$/, "");
            
            // Auto-fill Slug if empty or new plugin
            const slugInput = document.getElementById('plugin_slug');
            if (document.getElementById('plugin_id').value === "0" || !slugInput.value) {
                slugInput.value = slug;
            }

            // Auto-fill Name if empty or new plugin
            const nameInput = document.getElementById('plugin_name');
            if (document.getElementById('plugin_id').value === "0" || !nameInput.value) {
                // Convert slug to a more readable name
                const prettyName = slug.split('-').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ');
                nameInput.value = prettyName;
            }
        } else {
            fileLabel.textContent = 'Clique aqui para carregar o arquivo .zip';
        }
    });

    // Notification system
    const urlParams = new URLSearchParams(window.location.search);
    const msg = urlParams.get('msg');
    
    if (msg && typeof wamShowNotification === 'function') {
        const messages = {
            'created': 'Plugin criado com sucesso!',
            'updated': 'Plugin atualizado com sucesso!',
            'deleted': 'Plugin movido para a lixeira!',
            'error_duplicate': 'Erro: Já existe um plugin com este slug. Escolha um slug único.'
        };
        const type = msg.startsWith('error') ? 'error' : 'success';
        if (messages[msg]) {
            setTimeout(() => wamShowNotification(type, messages[msg]), 100);
            window.history.replaceState({}, document.title, window.location.pathname + (urlParams.get('tab') ? '?tab=' + urlParams.get('tab') : ''));
        }
    }
    // Unified filtering logic
    const searchInput = document.getElementById('tableSearch');
    const filterButtons = document.querySelectorAll('.filter-btn');
    let currentFilter = 'all';

    function applyFilters() {
        const searchVal = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const rows = document.querySelectorAll('table tbody tr[data-acesso]');
        
        rows.forEach(row => {
            const rowText = row.textContent.toLowerCase();
            const rowAcesso = row.getAttribute('data-acesso');
            
            const matchesSearch = rowText.includes(searchVal);
            const matchesFilter = currentFilter === 'all' || rowAcesso === currentFilter;
            
            row.style.display = (matchesSearch && matchesFilter) ? '' : 'none';
        });

        // Update counter
        const visibleRows = Array.from(rows).filter(row => row.style.display !== 'none').length;
        const counter = document.getElementById('plugin-counter');
        if (counter) {
            counter.textContent = visibleRows;
            counter.style.transform = 'scale(1.1)';
            setTimeout(() => counter.style.transform = 'scale(1)', 200);
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    filterButtons.forEach(btn => {
        // Set initial state for 'all'
        if (btn.getAttribute('data-filter') === 'all') {
            btn.style.backgroundColor = '#fff';
            btn.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
            btn.style.color = 'var(--primary)';
        } else {
            btn.style.backgroundColor = 'transparent';
            btn.style.color = '#64748b';
        }

        btn.addEventListener('click', function() {
            filterButtons.forEach(b => {
                b.classList.remove('active');
                b.style.backgroundColor = 'transparent';
                b.style.color = '#64748b';
                b.style.boxShadow = 'none';
            });
            
            this.classList.add('active');
            const color = this.getAttribute('data-color');
            
            if (color) {
                this.style.backgroundColor = color;
                this.style.color = '#fff';
            } else {
                // All button
                this.style.backgroundColor = '#fff';
                this.style.boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
                this.style.color = 'var(--primary)';
            }
            
            currentFilter = this.getAttribute('data-filter');
            applyFilters();
        });
    });
});
</script>

<?php include '../includes/footer.php'; ?>
