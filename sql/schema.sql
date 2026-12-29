-- =====================================================================
-- Subscription Management System - database schema
--
-- How to use it in phpMyAdmin:
--   1. Click the Import tab on the server (not inside a database).
--   2. Choose this file and run it.
-- It creates the database, then the application tables in dependency order,
-- plus the sessions table that the public site on Vercel uses.
--
-- Running it again rebuilds an empty database. That is the intent:
-- you can reset your test data at any time.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS subscription_manager
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE subscription_manager;

SET FOREIGN_KEY_CHECKS = 0;
-- Leftover tables from the removed integration work. They make a reset
-- from an older database clean; a new database never has them.
DROP TABLE IF EXISTS sessions;
DROP TABLE IF EXISTS email_detection_logs;
DROP TABLE IF EXISTS sync_logs;
DROP TABLE IF EXISTS subscription_field_sources;
DROP TABLE IF EXISTS subscription_sources;
DROP TABLE IF EXISTS integration_tokens;
DROP TABLE IF EXISTS connected_accounts;
DROP TABLE IF EXISTS providers;
DROP TABLE IF EXISTS recovery_codes;
DROP TABLE IF EXISTS verification_codes;
DROP TABLE IF EXISTS security_events;
DROP TABLE IF EXISTS user_sessions;
DROP TABLE IF EXISTS user_theme_favorites;
DROP TABLE IF EXISTS user_preferences;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 0. sessions
-- Instead of a file on disk, a session is one row here. A shared web
-- server does not need this table, but Vercel does: several copies of the
-- app answer requests and none of them share a disk.
-- ---------------------------------------------------------------------
CREATE TABLE sessions (
    id            VARCHAR(128) NOT NULL,
    data          MEDIUMTEXT   NOT NULL,
    last_activity INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_sessions_last_activity (last_activity)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 1. users
-- One row per person who can sign in. Settings live here because there
-- is exactly one settings row per user.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                 INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    full_name          VARCHAR(100)    NOT NULL,
    username           VARCHAR(30)     NULL,
    email              VARCHAR(190)    NOT NULL,
    backup_email       VARCHAR(190)    NULL,
    backup_email_verified_at DATETIME  NULL,
    phone              VARCHAR(32)     NULL,
    phone_verified_at  DATETIME        NULL,
    twofa_enabled      TINYINT(1)      NOT NULL DEFAULT 0,
    twofa_method       VARCHAR(16)     NULL,
    twofa_secret       VARCHAR(64)     NULL,
    last_password_changed_at DATETIME NULL,
    password_hash      VARCHAR(255)    NOT NULL,
    base_currency      CHAR(3)         NOT NULL DEFAULT 'USD',
    reminder_lead_days TINYINT UNSIGNED NOT NULL DEFAULT 7,
    last_login_at      DATETIME        NULL,
    created_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_username (username),
    CONSTRAINT chk_users_reminder_days CHECK (reminder_lead_days BETWEEN 1 AND 60)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. categories
-- A fixed list, seeded once. Reports stay comparable because every user
-- classifies a subscription with the same names.
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id   TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50)      NOT NULL,
    slug VARCHAR(50)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name),
    UNIQUE KEY uq_categories_slug (slug)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. subscriptions
-- user_id is stored on the row itself so one condition proves ownership.
-- Money is DECIMAL, never FLOAT: 0.1 cannot be stored exactly in binary.
-- ---------------------------------------------------------------------
CREATE TABLE subscriptions (
    id                   INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    user_id              INT UNSIGNED      NOT NULL,
    category_id          TINYINT UNSIGNED  NOT NULL,
    service_name         VARCHAR(100)      NOT NULL,
    description          VARCHAR(255)      NULL,
    cost                 DECIMAL(10, 2)    NOT NULL,
    currency             CHAR(3)           NOT NULL,
    billing_cycle        ENUM('weekly', 'monthly', 'quarterly', 'yearly', 'custom') NOT NULL DEFAULT 'monthly',
    custom_interval_days SMALLINT UNSIGNED NULL,
    start_date           DATE              NOT NULL,
    next_renewal_date    DATE              NOT NULL,
    status               ENUM('active', 'paused', 'cancelled') NOT NULL DEFAULT 'active',
    notes                TEXT              NULL,
    created_at           TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_subscriptions_user_status (user_id, status),
    KEY idx_subscriptions_user_renewal (user_id, next_renewal_date),
    KEY idx_subscriptions_category (category_id),
    CONSTRAINT fk_subscriptions_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_subscriptions_category
        FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
    CONSTRAINT chk_subscriptions_cost CHECK (cost >= 0),
    CONSTRAINT chk_subscriptions_currency CHECK (CHAR_LENGTH(currency) = 3),
    CONSTRAINT chk_subscriptions_custom_days CHECK (
        (billing_cycle = 'custom' AND custom_interval_days IS NOT NULL
            AND custom_interval_days BETWEEN 1 AND 366)
        OR (billing_cycle <> 'custom' AND custom_interval_days IS NULL)
    ),
    CONSTRAINT chk_subscriptions_dates CHECK (next_renewal_date >= start_date)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. payments
-- dedupe_key is unique. A repeated form submit fails here, in the
-- database, so no amount of double clicking can create two rows.
-- The RESTRICT key stops a subscription with history from being deleted.
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    id              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED   NOT NULL,
    subscription_id INT UNSIGNED   NOT NULL,
    amount          DECIMAL(10, 2) NOT NULL,
    payment_date    DATE           NOT NULL,
    payment_method  ENUM('card', 'mobile_money', 'bank_transfer', 'cash', 'other') NOT NULL,
    transaction_ref VARCHAR(100)   NULL,
    notes           VARCHAR(255)   NULL,
    dedupe_key      CHAR(64)       NOT NULL,
    created_at      TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_dedupe (dedupe_key),
    KEY idx_payments_subscription_date (subscription_id, payment_date),
    KEY idx_payments_user_date (user_id, payment_date),
    CONSTRAINT fk_payments_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_payments_subscription
        FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE RESTRICT,
    CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. notifications
-- One notice per subscription, type and due date. That unique key is why
-- reloading a page does not create the same reminder again.
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    subscription_id INT UNSIGNED NULL,
    type            ENUM('renewal', 'info') NOT NULL DEFAULT 'renewal',
    message         VARCHAR(255) NOT NULL,
    due_date        DATE         NULL,
    is_read         TINYINT(1)   NOT NULL DEFAULT 0,
    read_at         DATETIME     NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifications_renewal (subscription_id, type, due_date),
    KEY idx_notifications_user_read (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_subscription
        FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. user_preferences
-- Appearance, wallpaper and general options. One row per user.
-- ---------------------------------------------------------------------
CREATE TABLE user_preferences (
    user_id              INT UNSIGNED  NOT NULL,
    theme_mode           ENUM('light', 'dark', 'system', 'auto') NOT NULL DEFAULT 'system',
    auto_dark_from       TIME          NOT NULL DEFAULT '19:00:00',
    auto_light_from      TIME          NOT NULL DEFAULT '07:00:00',
    theme_name           VARCHAR(40)   NOT NULL DEFAULT 'default',
    wallpaper            VARCHAR(40)   NOT NULL DEFAULT 'none',
    wallpaper_opacity    TINYINT UNSIGNED NOT NULL DEFAULT 35,
    wallpaper_blur       TINYINT UNSIGNED NOT NULL DEFAULT 12,
    wallpaper_brightness TINYINT UNSIGNED NOT NULL DEFAULT 100,
    wallpaper_saturation TINYINT UNSIGNED NOT NULL DEFAULT 100,
    density              ENUM('comfortable', 'compact') NOT NULL DEFAULT 'comfortable',
    reduced_motion       TINYINT(1)    NOT NULL DEFAULT 0,
    date_format          VARCHAR(20)   NOT NULL DEFAULT 'j M Y',
    timezone             VARCHAR(64)   NOT NULL DEFAULT 'Africa/Dar_es_Salaam',
    default_cycle        ENUM('weekly', 'monthly', 'quarterly', 'yearly', 'custom') NOT NULL DEFAULT 'monthly',
    updated_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_prefs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE user_theme_favorites (
    user_id    INT UNSIGNED NOT NULL,
    theme_name VARCHAR(40)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, theme_name),
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. user_sessions
-- One row per signed-in browser. Revoking the row ends that session.
-- ---------------------------------------------------------------------
CREATE TABLE user_sessions (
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

CREATE TABLE security_events (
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

CREATE TABLE verification_codes (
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

CREATE TABLE recovery_codes (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    code_hash  VARCHAR(255) NOT NULL,
    used_at    DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_recovery_user (user_id, used_at),
    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
