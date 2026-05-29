<?php
/**
 * Standalone Expiration Alerts Service
 * Ported from MRS_Expiration_Alerts (WordPress Version)
 */
require_once 'email-service.php';

class MRS_Alerts {
    private $pdo;
    private $email_service;
    private $alert_days = [30, 15, 7, 3, 1];

    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->email_service = new EmailService($pdo);
    }

    public function check_and_send_alerts() {
        // 1. Fetch all active tokens with expiration
        $stmt = $this->pdo->query("SELECT t.*, u.email as user_email, u.name as user_name 
                                   FROM api_tokens t 
                                   JOIN users u ON t.user_id = u.id 
                                   WHERE t.status = 'active' AND t.expires_at IS NOT NULL");
        $tokens = $stmt->fetchAll();

        // 2. Fetch sent alerts history from settings
        $stmt = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'sent_expiration_alerts'");
        $stmt->execute();
        $sent_alerts_json = $stmt->fetchColumn();
        $sent_alerts = $sent_alerts_json ? json_decode($sent_alerts_json, true) : [];

        $now = new DateTime();
        $results = [];

        foreach ($tokens as $token) {
            $expires_at = new DateTime($token['expires_at']);
            $interval = $now->diff($expires_at);
            
            if ($expires_at < $now) {
                // Token already expired, update status
                $update = $this->pdo->prepare("UPDATE api_tokens SET status = 'inactive' WHERE id = ?");
                $update->execute([$token['id']]);
                continue;
            }

            $days_remaining = (int)$interval->format('%a');
            if ($interval->invert) $days_remaining = 0;

            foreach ($this->alert_days as $alert_day) {
                if ($days_remaining <= $alert_day && $days_remaining >= 0) {
                    $alert_key = $token['secret'] . '_' . $alert_day;

                    if (!isset($sent_alerts[$alert_key])) {
                        if ($this->send_alert($token, $days_remaining)) {
                            $sent_alerts[$alert_key] = time();
                            $results[] = "Alert sent for {$token['name']} ({$days_remaining} days left)";
                        }
                        break; // Only one alert per token per run
                    }
                }
            }
        }

        // 3. Save sent alerts history
        $this->cleanup_old_alerts($sent_alerts);
        $stmt = $this->pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('sent_expiration_alerts', ?) 
                                   ON DUPLICATE KEY UPDATE setting_value = ?");
        $json = json_encode($sent_alerts);
        $stmt->execute([$json, $json]);

        return $results;
    }

    private function send_alert($token, $days_remaining) {
        $subject = "[Alert] Token Expiring in $days_remaining days: " . $token['name'];
        
        $body = "Hello " . $token['user_name'] . ",\n\n" .
                "This is an automated alert about your API token expiration.\n\n" .
                "Token Details:\n" .
                "- Name: " . $token['name'] . "\n" .
                "- Expires at: " . $token['expires_at'] . " ($days_remaining days remaining)\n" .
                "- Secret: " . substr($token['secret'], 0, 10) . "...\n\n" .
                "Please log in to your dashboard to renew or update this token.\n\n" .
                "Regards,\nPlugin Repository System";

        return $this->email_service->send($token['user_email'], $token['user_name'], $subject, $body);
    }

    private function cleanup_old_alerts(&$sent_alerts) {
        $sixty_days_ago = time() - (60 * 86400);
        foreach ($sent_alerts as $key => $timestamp) {
            if ($timestamp < $sixty_days_ago) {
                unset($sent_alerts[$key]);
            }
        }
    }
}
