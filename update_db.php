<?php
require_once 'includes/db.php';

echo "Updating database schema...\n";

try {
    // 1. Add token_limit to users
    // Check if exists first to avoid fatal errors if re-run, although catch handles it
    $pdo->exec("ALTER TABLE users ADD COLUMN token_limit INT DEFAULT 1");
    echo "Added token_limit to users.\n";
} catch (PDOException $e) {
    echo "Skipped token_limit (maybe exists): " . $e->getMessage() . "\n";
}

try {
    // 2. Add site_url to users
    $pdo->exec("ALTER TABLE users ADD COLUMN site_url VARCHAR(255)");
    echo "Added site_url to users.\n";
} catch (PDOException $e) {
    echo "Skipped site_url (maybe exists): " . $e->getMessage() . "\n";
}

try {
    // 3. Add access_expires_at to users
    $pdo->exec("ALTER TABLE users ADD COLUMN access_expires_at DATETIME NULL");
    echo "Added access_expires_at to users.\n";
} catch (PDOException $e) {
    echo "Skipped access_expires_at (maybe exists): " . $e->getMessage() . "\n";
}

echo "Database update process finished.\n";
