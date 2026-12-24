-- SmartVolt+ Database Schema for XAMPP (MySQL / MariaDB)
-- Converted from Supabase PostgreSQL schema (profiles, user_appliances, budgets)
-- plus local authentication tables (users, password_resets).
--
-- Import steps in XAMPP:
-- 1. Start Apache and MySQL in XAMPP Control Panel.
-- 2. Open http://localhost/phpmyadmin
-- 3. Click "Import", choose this file (smartvolt_db.sql), and click "Go".

CREATE DATABASE IF NOT EXISTS `smartvolt_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `smartvolt_db`;

-- --------------------------------------------------------
-- Table: users (replaces Supabase auth.users for local XAMPP)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` CHAR(36) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: profiles (mirrors public.profiles in Supabase)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `profiles` (
  `id` CHAR(36) NOT NULL,
  `full_name` VARCHAR(255) NOT NULL DEFAULT '',
  `phone_number` VARCHAR(50) NOT NULL DEFAULT '',
  `home_type` VARCHAR(100) NOT NULL DEFAULT 'Apartment',
  `tariff` DECIMAL(10,2) NOT NULL DEFAULT 7.50,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_profiles_user`
    FOREIGN KEY (`id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: user_appliances (mirrors public.user_appliances in Supabase)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_appliances` (
  `id` CHAR(36) NOT NULL,
  `user_id` CHAR(36) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `category` VARCHAR(100) NOT NULL DEFAULT 'Other',
  `power_watts` INT NOT NULL DEFAULT 0,
  `usage_hours_day` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `days_per_month` INT NOT NULL DEFAULT 30,
  `is_on` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_appliances_user_id` (`user_id`),
  CONSTRAINT `fk_user_appliances_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: budgets (mirrors public.budgets in Supabase)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `budgets` (
  `id` CHAR(36) NOT NULL,
  `user_id` CHAR(36) NOT NULL,
  `month` VARCHAR(50) NOT NULL DEFAULT '',
  `year` INT NOT NULL DEFAULT 2026,
  `amount_limit` DECIMAL(10,2) NOT NULL DEFAULT 2500.00,
  `amount_used` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_budgets_user_id` (`user_id`),
  CONSTRAINT `fk_budgets_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: password_resets (local password recovery for XAMPP)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` CHAR(36) NOT NULL,
  `token` VARCHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token`),
  KEY `idx_password_resets_user_id` (`user_id`),
  CONSTRAINT `fk_password_resets_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
