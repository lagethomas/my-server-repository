<?php
/**
 * Utility script to fix/reset the admin password
 * After running this once, please DELETE this file.
 */
require_once 'includes/db.php';

$email = 'admin@repo.com';
$password = 'admin123';
$hashed = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
    $stmt->execute([$hashed, $email]);
    
    if ($stmt->rowCount() > 0) {
        echo "Sucesso: A senha do usuário <strong>$email</strong> foi atualizada para <strong>$password</strong>.<br>";
    } else {
        // Try to insert if not exists
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES ('Admin', ?, ?, 'Administrador')");
        $stmt->execute([$email, $hashed]);
        echo "Sucesso: O usuário <strong>$email</strong> foi criado com a senha <strong>$password</strong>.<br>";
    }
    echo "<strong>IMPORTANTE:</strong> Exclua este arquivo (fix_admin.php) agora por segurança.";
} catch (Exception $e) {
    echo "Erro: " . $e->getMessage();
}
?>
