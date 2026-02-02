-- Database Schema for Plugin Repository Server (V3 - Full Feature Parity)

-- Users Table
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('Administrador','Repository Manager') DEFAULT 'Repository Manager',
  `token_limit` int(11) DEFAULT 1,
  `site_url` varchar(255) DEFAULT NULL,
  `access_expires_at` datetime DEFAULT NULL,
  `client_license_id` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default admin (User: admin / Email: admin@repo.com / Password: admin@123)
INSERT IGNORE INTO `users` (`name`, `username`, `email`, `password`, `role`, `token_limit`) VALUES 
('Admin', 'admin', 'admin@repo.com', '$2y$12$FoElatSBH5..wYAaIYasMOXM/Ijlxz67nc64YEXZUjlMDvhiPGIgS', 'Administrador', 1000);

-- Plugins Table
CREATE TABLE IF NOT EXISTS `plugins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `version` varchar(50) NOT NULL DEFAULT '0.0.0',
  `file_path` varchar(500) DEFAULT NULL,
  `author_id` int(11) NOT NULL,
  `author_name` varchar(100) DEFAULT NULL,
  `author_url` varchar(255) DEFAULT NULL,
  `allowed_tokens` text DEFAULT NULL, -- Client Token Secrets or '*'
  `status` enum('publish','draft') DEFAULT 'publish',
  `download_count` int(11) DEFAULT 0,
  `last_activity` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL, -- For Trash
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `author_id` (`author_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- API Tokens Table
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `secret` varchar(64) NOT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `is_master` tinyint(1) DEFAULT 0,
  `limit_per_site` int(11) DEFAULT 0, 
  `limit_total` int(11) DEFAULT 0,    
  `connection_limit` int(11) DEFAULT 0,
  `allowed_domains` text DEFAULT NULL,
  `allowed_plugins` text DEFAULT NULL, -- Comma separated IDs or specific rules
  `admin_plugins` text DEFAULT NULL, 
  `usage_count` int(11) DEFAULT 0,
  `expires_at` date DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `secret` (`secret`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Connected Sites Table (Replaces the JSON storage for better management)
CREATE TABLE IF NOT EXISTS `connected_sites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token_id` int(11) NOT NULL,
  `site_url` varchar(255) NOT NULL,
  `site_host` varchar(255) NOT NULL,
  `last_access` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_site` (`token_id`, `site_url`),
  KEY `token_id` (`token_id`),
  KEY `last_access` (`last_access`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Client Licenses Table
CREATE TABLE IF NOT EXISTS `client_licenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `secret` varchar(64) NOT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `usage_count` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `secret` (`secret`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Transients Table
CREATE TABLE IF NOT EXISTS `transients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transient_key` varchar(100) NOT NULL,
  `transient_value` text DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transient_key` (`transient_key`),
  KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Download Logs Table
CREATE TABLE IF NOT EXISTS `download_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `plugin_id` int(11) NOT NULL,
  `token_secret` varchar(64) DEFAULT NULL,
  `site_url` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `downloaded_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `plugin_id` (`plugin_id`),
  KEY `token_secret` (`token_secret`),
  KEY `downloaded_at` (`downloaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Settings Table
CREATE TABLE IF NOT EXISTS `settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default settings
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('repository_name', 'Meu Repositório Standalone'),
('global_limit_per_site', '10'),
('global_limit_per_token', '100'),
('site_inactivity_days', '7'),
('cleanup_grace_period_days', '15'),
('cron_secret_key', 'repo-default-secret'),
('login_autocomplete_domains', '@wpmasters.com.br'),
('last_cron_execution', '0'),
('recaptcha_enabled', '0'),
('recaptcha_version', 'v2'),
('recaptcha_site_key', ''),
('recaptcha_secret_key', ''),
('recaptcha_score', '0.5');
