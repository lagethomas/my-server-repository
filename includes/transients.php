<?php
/**
 * Simple Transient system for PHP Standalone
 * Mimics WordPress transients using the database.
 */

class Transient {
    /**
     * Set a transient value
     */
    public static function set($key, $value, $expiration_seconds = 86400) {
        global $pdo;
        $expires = date('Y-m-d H:i:s', time() + $expiration_seconds);
        $val = is_array($value) ? json_encode($value) : $value;
        
        $stmt = $pdo->prepare("INSERT INTO transients (transient_key, transient_value, expires_at) 
                               VALUES (?, ?, ?) 
                               ON DUPLICATE KEY UPDATE transient_value = ?, expires_at = ?");
        return $stmt->execute([$key, $val, $expires, $val, $expires]);
    }

    /**
     * Get a transient value
     */
    public static function get($key) {
        global $pdo;
        $stmt = $pdo->prepare("SELECT transient_value, expires_at FROM transients WHERE transient_key = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch();

        if (!$row) return false;

        if (strtotime($row['expires_at']) < time()) {
            self::delete($key);
            return false;
        }

        $val = $row['transient_value'];
        $decoded = json_decode($val, true);
        return (json_last_error() === JSON_ERROR_NONE) ? $decoded : $val;
    }

    /**
     * Delete a transient
     */
    public static function delete($key) {
        global $pdo;
        $stmt = $pdo->prepare("DELETE FROM transients WHERE transient_key = ?");
        return $stmt->execute([$key]);
    }

    /**
     * Cleanup expired transients
     */
    public static function cleanup() {
        global $pdo;
        $stmt = $pdo->prepare("DELETE FROM transients WHERE expires_at < NOW()");
        return $stmt->execute();
    }
}
