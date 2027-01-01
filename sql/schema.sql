-- Database Schema: GROWBLOX World Farming Tracker (Growtopia / Growblox)
-- Engine: MySQL 8.x (utf8mb4)

CREATE DATABASE IF NOT EXISTS `db_growblox`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_growblox`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(40) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `farm_worlds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `world_name` VARCHAR(48) NOT NULL,
  `farmable` VARCHAR(80) NOT NULL,
  `preset_key` VARCHAR(40) NOT NULL DEFAULT 'custom',
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 1440,
  `tree_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('growing', 'empty') NOT NULL DEFAULT 'empty',
  `planted_at` DATETIME NULL DEFAULT NULL,
  `harvest_at` DATETIME NULL DEFAULT NULL,
  `total_harvests` INT UNSIGNED NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_farm_worlds_user` (`user_id`),
  KEY `idx_farm_worlds_harvest` (`user_id`, `status`, `harvest_at`),
  CONSTRAINT `fk_farm_worlds_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
