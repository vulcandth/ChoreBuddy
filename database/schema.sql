-- ChoreBuddy schema
-- Run with: mysql -u <user> -p chorebuddy < database/schema.sql

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS chore_reports;
DROP TABLE IF EXISTS chore_completions;
DROP TABLE IF EXISTS family_chores;
DROP TABLE IF EXISTS global_chores;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS families;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE families (
    family_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_name VARCHAR(100) NOT NULL,
    join_code CHAR(8) NOT NULL UNIQUE,
    owner_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('member','family_manager','family_owner','admin') NOT NULL DEFAULT 'member',
    family_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    CONSTRAINT fk_users_family
        FOREIGN KEY (family_id)
        REFERENCES families(family_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE families
    ADD CONSTRAINT fk_families_owner
        FOREIGN KEY (owner_user_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE;

CREATE TABLE global_chores (
    global_chore_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    description TEXT NULL,
    default_points INT UNSIGNED NOT NULL DEFAULT 10,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    published_by_user_id INT UNSIGNED NOT NULL,
    approved_by_admin_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_global_chores_publisher
        FOREIGN KEY (published_by_user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_global_chores_approver
        FOREIGN KEY (approved_by_admin_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE family_chores (
    family_chore_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id INT UNSIGNED NOT NULL,
    global_chore_id INT UNSIGNED NULL,
    title VARCHAR(120) NOT NULL,
    description TEXT NULL,
    frequency ENUM('once','daily','weekly','monthly') NOT NULL DEFAULT 'once',
    points INT UNSIGNED NOT NULL DEFAULT 10,
    created_by_user_id INT UNSIGNED NOT NULL,
    assigned_to_user_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_family_chores_family
        FOREIGN KEY (family_id)
        REFERENCES families(family_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_family_chores_global
        FOREIGN KEY (global_chore_id)
        REFERENCES global_chores(global_chore_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_family_chores_creator
        FOREIGN KEY (created_by_user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_family_chores_assignee
        FOREIGN KEY (assigned_to_user_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chore_completions (
    completion_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_chore_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    completed_date DATE NOT NULL,
    completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    CONSTRAINT fk_chore_completions_chore
        FOREIGN KEY (family_chore_id)
        REFERENCES family_chores(family_chore_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_chore_completions_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_completion_once_per_day (family_chore_id, completed_date, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chore_reports (
    report_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    global_chore_id INT UNSIGNED NOT NULL,
    reporter_user_id INT UNSIGNED NOT NULL,
    reason TEXT NOT NULL,
    status ENUM('open','reviewed','dismissed','action_taken') NOT NULL DEFAULT 'open',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    CONSTRAINT fk_chore_reports_chore
        FOREIGN KEY (global_chore_id)
        REFERENCES global_chores(global_chore_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_chore_reports_reporter
        FOREIGN KEY (reporter_user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
