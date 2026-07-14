-- Horyzon Security - Schema MySQL
-- Crie o banco no painel Hostinger (phpMyAdmin) e importe este arquivo.

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(255) NOT NULL DEFAULT '',
    phone_ip VARCHAR(45) NOT NULL DEFAULT '',
    phone_port INT UNSIGNED NOT NULL DEFAULT 8080,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    is_approved TINYINT(1) NOT NULL DEFAULT 0,
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cameras (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    camera_id VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    location VARCHAR(255) NOT NULL DEFAULT '',
    stream_url VARCHAR(500) NOT NULL DEFAULT '',
    stream_type ENUM('snapshot', 'mjpeg') NOT NULL DEFAULT 'snapshot',
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    is_online TINYINT(1) NOT NULL DEFAULT 0,
    last_online_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camera_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    camera_id VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL DEFAULT '',
    description TEXT NOT NULL,
    status ENUM('pendente', 'furto', 'falso_alarme', 'info') NOT NULL DEFAULT 'pendente',
    score DECIMAL(6,2) NOT NULL DEFAULT 0,
    snapshot_path VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_camera_events_status (status),
    INDEX idx_camera_events_camera (camera_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
