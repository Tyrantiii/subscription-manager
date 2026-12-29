-- =====================================================================
-- Settings centre: account, appearance and security.
-- Run once on an existing database (phpMyAdmin: Import, or the mariadb
-- client). A fresh import of sql/schema.sql already contains all of it.
-- =====================================================================

USE subscription_manager;

-- Extra account and security columns on the existing users table.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS username VARCHAR(30) NULL AFTER full_name,
    ADD COLUMN IF NOT EXISTS backup_email VARCHAR(190) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS backup_email_verified_at DATETIME NULL AFTER backup_email,
    ADD COLUMN IF NOT EXISTS phone VARCHAR(32) NULL AFTER backup_email_verified_at,
    ADD COLUMN IF NOT EXISTS phone_verified_at DATETIME NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS twofa_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER phone_verified_at,
    ADD COLUMN IF NOT EXISTS twofa_method VARCHAR(16) NULL AFTER twofa_enabled,
    ADD COLUMN IF NOT EXISTS twofa_secret VARCHAR(64) NULL AFTER twofa_method,
    ADD COLUMN IF NOT EXISTS last_password_changed_at DATETIME NULL AFTER twofa_secret;

-- One preference row per user: appearance, wallpaper and general options.
CREATE TABLE IF NOT EXISTS user_preferences (
    user_id             INT UNSIGNED  NOT NULL,
    theme_mode          ENUM('light', 'dark', 'system', 'auto') NOT NULL DEFAULT 'system',
    auto_dark_from      TIME          NOT NULL DEFAULT '19:00:00',
    auto_light_from     TIME          NOT NULL DEFAULT '07:00:00',
    theme_name          VARCHAR(40)   NOT NULL DEFAULT 'default',
    wallpaper           VARCHAR(40)   NOT NULL DEFAULT 'none',
    wallpaper_opacity   TINYINT UNSIGNED NOT NULL DEFAULT 35,
    wallpaper_blur      TINYINT UNSIGNED NOT NULL DEFAULT 12,
    wallpaper_brightness TINYINT UNSIGNED NOT NULL DEFAULT 100,
    wallpaper_saturation TINYINT UNSIGNED NOT NULL DEFAULT 100,
    density             ENUM('comfortable', 'compact') NOT NULL DEFAULT 'comfortable',
    reduced_motion      TINYINT(1)    NOT NULL DEFAULT 0,
    date_format         VARCHAR(20)   NOT NULL DEFAULT 'j M Y',
    timezone            VARCHAR(64)   NOT NULL DEFAULT 'Africa/Dar_es_Salaam',
    default_cycle       ENUM('weekly', 'monthly', 'quarterly', 'yearly', 'custom') NOT NULL DEFAULT 'monthly',
    updated_at          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_prefs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Themes a user marked as favourite.
CREATE TABLE IF NOT EXISTS user_theme_favorites (
    user_id    INT UNSIGNED NOT NULL,
    theme_name VARCHAR(40)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, theme_name),
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- One row per signed-in browser session. A revoked row ends that session.
CREATE TABLE IF NOT EXISTS user_sessions (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    session_id VARCHAR(128) NOT NULL,
    ip         VARCHAR(45)  NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked    TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_sessions_sid (session_id),
    KEY idx_user_sessions_user (user_id, revoked),
    CONSTRAINT fk_usessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Security activity shown on the Security tab.
CREATE TABLE IF NOT EXISTS security_events (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    event      VARCHAR(40)  NOT NULL,
    detail     VARCHAR(255) NULL,
    ip         VARCHAR(45)  NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_security_events_user (user_id, created_at),
    CONSTRAINT fk_sevents_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Short-lived codes: email change, backup email, two-factor by email.
CREATE TABLE IF NOT EXISTS verification_codes (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    purpose    VARCHAR(30)  NOT NULL,
    target     VARCHAR(190) NOT NULL,
    code_hash  VARCHAR(255) NOT NULL,
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     NULL,
    attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_verification_user (user_id, purpose, used_at),
    CONSTRAINT fk_vcodes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Two-factor recovery codes. Only a hash is stored; a code works once.
CREATE TABLE IF NOT EXISTS recovery_codes (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    code_hash  VARCHAR(255) NOT NULL,
    used_at    DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_recovery_user (user_id, used_at),
    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
