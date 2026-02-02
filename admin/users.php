<?php
// Enable error logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error.log');

function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] USERS PAGE ERROR: $message\n";
    error_log($logMessage, 3, __DIR__ . '/../error.log');
}

try {
    require_once '../includes/db.php';
    require_once '../includes/auth.php';
    require_once '../includes/csrf.php';
    require_once '../includes/helpers.php';

    Auth::requireAdmin();

    // Function to ensure columns exist (JIT Migration for Read)
    function ensure_users_columns($pdo) {
            try {
                $pdo->exec("ALTER TABLE users ADD COLUMN username VARCHAR(50) AFTER name");
                // Fill existing users with prefix of their email or ID to avoid nulls
                $pdo->exec("UPDATE users SET username = SUBSTRING_INDEX(email, '@', 1) WHERE username IS NULL OR username = ''");
                $pdo->exec("ALTER TABLE users MODIFY COLUMN username VARCHAR(50) NOT NULL");
                $pdo->exec("ALTER TABLE users ADD UNIQUE INDEX (username)");
            } catch(Exception $ex){
                logError("Failed to add username: " . $ex->getMessage());
            }
            try {
                $pdo->query("SELECT token_limit FROM users LIMIT 1");
            } catch (Exception $e) {
            try {
                $pdo->exec("ALTER TABLE users ADD COLUMN token_limit INT DEFAULT 1");
            } catch(Exception $ex){
                logError("Failed to add token_limit: " . $ex->getMessage());
            }
            try {
                $pdo->exec("ALTER TABLE users ADD COLUMN site_url VARCHAR(255)");
            } catch(Exception $ex){
                logError("Failed to add site_url: " . $ex->getMessage());
            }
            try {
                $pdo->exec("ALTER TABLE users ADD COLUMN access_expires_at DATETIME NULL");
            } catch(Exception $ex){
                logError("Failed to add access_expires_at: " . $ex->getMessage());
            }
            try {
                $pdo->exec("ALTER TABLE users ADD COLUMN client_license_id INT DEFAULT NULL");
            } catch(Exception $ex){
                logError("Failed to add client_license_id: " . $ex->getMessage());
            }
        }
    }
    ensure_users_columns($pdo);

    $stmt = $pdo->query("SELECT u.*, l.name as license_name FROM users u LEFT JOIN client_licenses l ON u.client_license_id = l.id ORDER BY u.name ASC");
    $users = $stmt->fetchAll();

    // Fetch all client licenses for the dropdown
    $stmt = $pdo->query("SELECT * FROM client_licenses ORDER BY name ASC");
    $all_licenses = $stmt->fetchAll();

    $csrf_token = CSRF::generateToken();
} catch (Exception $e) {
    logError("FATAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
    logError("Stack trace: " . $e->getTraceAsString());
    die("An error occurred. Please check the error log.");
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="h4 font-weight-bold mb-0">Gestão de Usuários</h2>
        <p class="text-muted small mb-0">Gerencie quem pode acessar e gerenciar o repositório.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openUserModal()">
        <i class="fas fa-user-plus"></i> Novo Usuário
    </button>
</div>

<style>
.header-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
    background: #fff;
    padding: 15px;
    border-radius: 12px;
    border: 1px solid var(--border);
}
.count-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--primary);
    color: white;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 2px 10px;
    border-radius: 20px;
    transition: all 0.3s ease;
}
</style>

<div class="header-actions">
    <div style="margin-right: auto; display: flex; align-items: center; gap: 10px;">
        <span class="text-muted small font-weight-bold">Total de Usuários:</span>
        <span class="count-badge" id="user-counter"><?php echo count($users); ?></span>
    </div>
    <div style="position: relative; width: 300px;">
        <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.9rem;"></i>
        <input type="text" id="tableSearch" placeholder="Buscar usuários..." 
               style="width: 100%; padding: 8px 12px 8px 35px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 0.85rem; outline: none; transition: all 0.2s;">
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th class="px-5">Nome</th>
                        <th>Usuário</th>
                        <th>E-mail</th>
                        <th>Função</th>
                        <th>Site</th>
                        <th>Tokens</th>
                        <th>Expiração</th>
                        <th class="text-right">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="4" class="text-center py-5">Nenhum usuário cadastrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td class="px-5">
                                    <div class="font-weight-bold text-dark"><?php echo htmlspecialchars($user['name']); ?></div>
                                </td>
                                <td><code class="small font-weight-bold text-primary"><?php echo htmlspecialchars($user['username'] ?? '-'); ?></code></td>
                                <td><span class="text-muted small"><?php echo htmlspecialchars($user['email']); ?></span></td>
                                <td>
                                    <?php if($user['role'] == 'Administrador'): ?>
                                        <span class="badge badge-danger">Administrador</span>
                                    <?php else: ?>
                                        <span class="badge badge-primary">Manager</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?php echo htmlspecialchars($user['site_url'] ?? '-'); ?></td>
                                <td class="text-center font-weight-bold"><?php echo (int)($user['token_limit'] ?? 1); ?></td>
                                <td>
                                    <?php 
                                        if (empty($user['access_expires_at'])) {
                                            echo '<span class="badge badge-success">Vitalício</span>';
                                        } else {
                                            $exp = strtotime($user['access_expires_at']);
                                            $days = ceil(($exp - time()) / 86400);
                                            if ($days < 0) echo '<span class="badge badge-danger">Expirado</span>';
                                            else echo '<span class="badge badge-warning" title="'.date('d/m/Y', $exp).'">'.$days.' dias</span>';
                                        }
                                    ?>
                                </td>
                                <td class="text-right">
                                    <?php 
                                    $is_self = ($user['id'] == $_SESSION['user_id']);
                                    $is_admin = ($user['role'] === 'Administrador');
                                    ?>
                                    
                                    <!-- Edit Button -->
                                    <button 
                                        type="button" 
                                        class="btn btn-sm btn-light border" 
                                        onclick='openUserModal(<?php echo json_encode($user); ?>)' 
                                        title="Editar Usuário">
                                        <i class="fas fa-edit text-primary"></i>
                                    </button>
                                    
                                    <!-- Delete Button -->
                                    <?php if ($is_self): ?>
                                        <button 
                                            type="button" 
                                            class="btn btn-sm btn-light border" 
                                            disabled 
                                            title="Você não pode deletar sua própria conta">
                                            <i class="fas fa-trash-alt text-muted"></i>
                                        </button>
                                    <?php elseif ($is_admin): ?>
                                        <button 
                                            type="button" 
                                            class="btn btn-sm btn-light border" 
                                            disabled 
                                            title="Administradores não podem ser deletados">
                                            <i class="fas fa-trash-alt text-muted"></i>
                                        </button>
                                    <?php else: ?>
                                        <button 
                                            type="button" 
                                            onclick="deleteUser(<?php echo $user['id']; ?>)" 
                                            class="btn btn-sm btn-light border text-danger" 
                                            title="Deletar Usuário">
                                            <i class="fas fa-trash-alt"></i>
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

<!-- User Modal -->
<div id="userModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 800px;">
        <div class="modal-header">
            <h2 id="modalTitle">Adicionar Novo Usuário</h2>
            <button type="button" class="modal-close" onclick="closeModal('userModal')">&times;</button>
        </div>
        <form action="user_process.php" method="POST" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
            <div class="modal-body">
                <input type="hidden" name="id" id="user_id" value="0">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Nome Completo</label>
                            <input type="text" name="name" id="user_name" required placeholder="João Silva">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Usuário de Login (Único)</label>
                            <input type="text" name="username" id="user_username" required placeholder="joao_silva" style="font-family: monospace; font-weight: bold;">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>E-mail (Login alternativo)</label>
                            <input type="email" name="email" id="user_email" required placeholder="joao@repo.com">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Função no Sistema</label>
                            <select name="role" id="user_role" required>
                                <option value="Repository Manager">Repository Manager (Gestor)</option>
                                <option value="Administrador">Administrador (Total)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                         <div class="wam-input-group">
                            <label>Site Principal</label>
                            <input type="url" name="site_url" id="user_site_url" placeholder="https://seusite.com">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Limite de Tokens</label>
                            <input type="number" name="token_limit" id="user_token_limit" value="1" min="1" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Expiração de Acesso</label>
                            <div class="d-flex gap-2">
                                <input type="date" name="access_expires_at" id="user_access_expires_at" class="flex-grow-1">
                                <button type="button" class="btn btn-warning btn-sm" onclick="renewAccess()">
                                    <i class="fas fa-calendar-plus mr-1"></i> Renovar
                                </button>
                            </div>
                            <small class="text-muted">Deixe em branco para vitalício.</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="wam-input-group">
                            <label>Token de Cliente Associado (Herança)</label>
                            <select name="client_license_id" id="user_client_license_id">
                                <option value="">Nenhum token associado</option>
                                <?php foreach ($all_licenses as $license): ?>
                                    <option value="<?php echo $license['id']; ?>">
                                        <?php echo htmlspecialchars($license['name']); ?> (<?php echo substr($license['secret'], 0, 10); ?>...)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="wam-input-group">
                    <label id="pwdLabel">Senha de Acesso</label>
                    <div class="d-flex gap-2">
                        <input type="text" name="password" id="user_password" placeholder="Mínimo 6 caracteres" class="flex-grow-1">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="generatePassword()" title="Gerar Senha Aleatória">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                    </div>
                    <small class="text-muted" id="pwdHint" style="display:none;">Deixe em branco para manter a senha atual.</small>
                </div>
            </div> <!-- End of modal-body -->

            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('userModal')">Cancelar</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-2"></i> Salvar Usuário
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openUserModal(data = null) {
    const modal = document.getElementById('userModal');
    const form = modal.querySelector('form');
    const title = document.getElementById('modalTitle');
    const pwdLabel = document.getElementById('pwdLabel');
    const pwdHint = document.getElementById('pwdHint');
    const pwdInput = document.getElementById('user_password');
    
    const userUsername = document.getElementById('user_username');
    
    form.reset();
    document.getElementById('user_id').value = "0";
    userUsername.readOnly = false;
    userUsername.style.backgroundColor = 'transparent';
    pwdLabel.textContent = "Senha de Acesso";
    pwdHint.style.display = 'none';
    pwdInput.required = true;
    
    if (data) {
        title.textContent = 'Editar Usuário: ' + data.name;
        document.getElementById('user_id').value = data.id;
        document.getElementById('user_name').value = data.name;
        document.getElementById('user_username').value = data.username || '';
        userUsername.readOnly = true;
        userUsername.style.backgroundColor = '#f8fafc';
        document.getElementById('user_email').value = data.email;
        document.getElementById('user_role').value = data.role;
        document.getElementById('user_token_limit').value = data.token_limit || 1;
        document.getElementById('user_site_url').value = data.site_url || '';
        
        if (data.access_expires_at) {
            document.getElementById('user_access_expires_at').value = data.access_expires_at.split(' ')[0];
        } else {
             document.getElementById('user_access_expires_at').value = '';
        }

        document.getElementById('user_client_license_id').value = data.client_license_id || '';

        pwdLabel.textContent = "Nova Senha";
        pwdHint.style.display = 'block';
        pwdInput.required = false;
    } else {
        title.textContent = 'Adicionar Novo Usuário';
    }
    
    openModal('userModal');
}

function deleteUser(id) {
    if (confirm('Tem certeza que deseja excluir este usuário?')) {
        window.location.href = 'user_process.php?action=delete&id=' + id + '&csrf_token=<?php echo $csrf_token; ?>';
    }
}


function generatePassword() {
    const chars = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%";
    let password = "";
    for (let i = 0; i < 12; i++) {
        password += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    const pwdInput = document.getElementById('user_password');
    pwdInput.type = 'text'; // Show it
    pwdInput.value = password;
}

function renewAccess() {
    const input = document.getElementById('user_access_expires_at');
    let current = new Date();
    
    // If has value, use it as base
    if (input.value) {
        current = new Date(input.value);
    }
    
    // Add 30 days
    current.setDate(current.getDate() + 30);
    
    // Format YYYY-MM-DD
    const yyyy = current.getFullYear();
    const mm = String(current.getMonth() + 1).padStart(2, '0');
    const dd = String(current.getDate()).padStart(2, '0');
    
    input.value = `${yyyy}-${mm}-${dd}`;
}

// Notification system
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const msg = urlParams.get('msg');
    
    if (msg && typeof wamShowNotification === 'function') {
        const messages = {
            'created': 'Usuário criado com sucesso!',
            'updated': 'Usuário atualizado com sucesso!',
            'deleted': 'Usuário excluído!'
        };
        if (messages[msg]) {
            setTimeout(() => wamShowNotification('success', messages[msg]), 100);
            window.history.replaceState({}, document.title, window.location.pathname);
        }
    }

    // Table filtering logic
    const searchInput = document.getElementById('tableSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const val = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('table tbody tr');
            
            rows.forEach(row => {
                if (row.cells.length <= 1 && row.textContent.includes('cadastrado')) return;
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(val) ? '' : 'none';
            });

            // Update counter
            const visibleRows = Array.from(rows).filter(row => row.style.display !== 'none').length;
            const counter = document.getElementById('user-counter');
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
