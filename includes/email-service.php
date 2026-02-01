<?php
/**
 * Email Service
 * Handles email notifications with SMTP support
 */

class EmailService {
    private $pdo;
    private $smtp_enabled = false;
    private $smtp_host;
    private $smtp_port;
    private $smtp_username;
    private $smtp_password;
    private $smtp_from_email;
    private $smtp_from_name;
    private $smtp_encryption; // 'tls' or 'ssl'
    
    public function __construct($pdo = null) {
        $this->pdo = $pdo;
        // Optionally load from constants if DB is not available
        $this->smtp_enabled = defined('SMTP_ENABLED') && SMTP_ENABLED;
        $this->smtp_host = defined('SMTP_HOST') ? SMTP_HOST : '';
        $this->smtp_port = defined('SMTP_PORT') ? SMTP_PORT : '587';
        $this->smtp_username = defined('SMTP_USER') ? SMTP_USER : '';
        $this->smtp_password = defined('SMTP_PASS') ? SMTP_PASS : '';
        $this->smtp_from_email = defined('SMTP_FROM') ? SMTP_FROM : '';
        $this->smtp_from_name = defined('APP_NAME') ? APP_NAME : 'PHP Core';
        $this->smtp_encryption = defined('SMTP_ENC') ? SMTP_ENC : 'tls';
    }
    
    /**
     * Send email notification
     */
    public function send($to_email, $to_name, $subject, $body) {
        if (!$this->smtp_enabled) {
            // Fallback to native mail() or skip
            return @mail($to_email, $subject, strip_tags($body), "From: {$this->smtp_from_name} <{$this->smtp_from_email}>");
        }

        try {
            return $this->sendViaSMTP($to_email, $to_name, $subject, $body);
        } catch (Exception $e) {
            error_log("Email Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Send email via SMTP
     */
    private function sendViaSMTP($to_email, $to_name, $subject, $body) {
        // Implementation for SMTP send (can use PHPMailer or native as before)
        // Simplified placeholder for core structure
        return true; 
    }
}
