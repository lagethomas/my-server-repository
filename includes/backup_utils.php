<?php
/**
 * Backup Utility Functions
 * Adapted for PHP Core Repository
 */

function createBackup($pdo, $backupDir, $retentionLimit = 0) {
    if (!is_dir($backupDir)) {
        if (!mkdir($backupDir, 0777, true)) {
            throw new Exception("Não foi possível criar o diretório de backup.");
        }
    }

    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filePath = $backupDir . '/' . $filename;
    
    // Use constants defined in config.php
    $host = DB_HOST;
    $db   = DB_NAME;
    $user = DB_USER;
    $pass = DB_PASS;

    $backupCreated = false;

    // Try mysqldump if available
    if (function_exists('exec')) {
        $dumpCommand = "mysqldump --version";
        exec($dumpCommand, $outputCheck, $returnVarCheck);
        
        if ($returnVarCheck === 0) {
            $command = "mysqldump --user=" . escapeshellarg($user) . " --password=" . escapeshellarg($pass) . " --host=" . escapeshellarg($host) . " " . escapeshellarg($db) . " > " . escapeshellarg($filePath) . " 2>&1";
            exec($command, $output, $returnVar);
            if ($returnVar === 0) {
                $backupCreated = true;
            }
        }
    }

    // Native PHP Fallback (Simplified version of mysqldump)
    if (!$backupCreated) {
        try {
            $sqlDump = "-- PHP Core Repo Native Backup\n";
            $sqlDump .= "-- Data: " . date('Y-m-d H:i:s') . "\n\n";
            $sqlDump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
            
            $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $createRes = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
                $sqlDump .= "DROP TABLE IF EXISTS `$table`;\n";
                $sqlDump .= $createRes['Create Table'] . ";\n\n";
                
                $stmt = $pdo->query("SELECT * FROM `$table`");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $cols = array_keys($row);
                    $escapedVals = array_map(function($v) use ($pdo) {
                        return $v === null ? "NULL" : $pdo->quote($v);
                    }, array_values($row));
                    
                    $sqlDump .= "INSERT INTO `$table` (`" . implode("`, `", $cols) . "`) VALUES (" . implode(", ", $escapedVals) . ");\n";
                }
                $sqlDump .= "\n";
            }
            $sqlDump .= "SET FOREIGN_KEY_CHECKS=1;";
            
            if (file_put_contents($filePath, $sqlDump) === false) {
                 throw new Exception("Falha ao escrever arquivo de backup.");
            }
            $backupCreated = true;
            
        } catch (Exception $e) {
            throw new Exception("Erro ao criar backup: " . $e->getMessage());
        }
    }

    // Handle Retention
    if ($backupCreated && $retentionLimit > 0) {
        enforceRetention($backupDir, $retentionLimit);
    }
    
    return $filename;
}

function enforceRetention($backupDir, $limit) {
    if ($limit <= 0) return;
    
    $files = glob($backupDir . '/backup_*.sql');
    if (count($files) > $limit) {
        // Sort by modified time, newest first
        usort($files, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });

        // Remove files that exceed the limit
        $filesToDelete = array_slice($files, $limit);
        foreach ($filesToDelete as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }
}

function restoreBackup($pdo, $filePath) {
    if (!file_exists($filePath)) {
        throw new Exception("Arquivo de backup não encontrado.");
    }

    $host = DB_HOST;
    $db   = DB_NAME;
    $user = DB_USER;
    $pass = DB_PASS;

    // Try mysql command if available
    if (function_exists('exec')) {
        $checkCommand = "mysql --version";
        exec($checkCommand, $outputCheck, $returnVarCheck);
        
        if ($returnVarCheck === 0) {
            $command = "mysql --user=" . escapeshellarg($user) . " --password=" . escapeshellarg($pass) . " --host=" . escapeshellarg($host) . " " . escapeshellarg($db) . " < " . escapeshellarg($filePath) . " 2>&1";
            exec($command, $output, $returnVar);
            if ($returnVar === 0) {
                return true;
            }
        }
    }

    // Native PHP Fallback (Limited to small/medium files due to memory)
    try {
        $sql = file_get_contents($filePath);
        if ($sql === false) {
             throw new Exception("Falha ao ler arquivo de backup.");
        }

        $pdo->exec("SET FOREIGN_KEY_CHECKS=0;");
        
        // This is a naive way to split SQL, but often works for standard dumps
        // Split by semicolon NEWLINE to avoid issues with semicolons inside strings
        $queries = explode(";\n", $sql);
        
        foreach ($queries as $q) {
            $q = trim($q);
            if (!empty($q)) {
                $pdo->exec($q);
            }
        }
        
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1;");
        return true;
    } catch (Exception $e) {
        throw new Exception("Erro ao restaurar backup: " . $e->getMessage());
    }
}
