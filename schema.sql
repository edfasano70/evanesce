CREATE DATABASE IF NOT EXISTS evanesce_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE evanesce_db;

CREATE TABLE IF NOT EXISTS ephemeral_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_hash VARCHAR(64) NOT NULL,
    sender_id VARCHAR(36) NOT NULL,
    ciphertext MEDIUMTEXT NOT NULL,
    iv VARCHAR(64) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    INDEX idx_room_expires (room_hash, expires_at),
    INDEX idx_room_sender (room_hash, sender_id, id)
);

CREATE TABLE IF NOT EXISTS push_subscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_hash VARCHAR(64) NOT NULL,
    client_id VARCHAR(64) NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    endpoint TEXT NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth VARCHAR(64) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_endpoint_hash (endpoint_hash),
    INDEX idx_push_room (room_hash),
    INDEX idx_push_client (client_id)
);
