-- =====================================================================
-- Subscription Management System - base data
--
-- Run this after schema.sql, once.
--
-- 1. The thirteen categories. They are fixed on purpose: every user
--    classifies subscriptions with the same names, so category reports
--    mean the same thing for everyone.
-- 2. One demo account, so a lecturer can see a working system at once.
--    Email:    demo@example.com
--    Password: Demo1234
--    The password is stored as a bcrypt hash, never as plain text.
--
-- The demo subscriptions and payments are added by tools/seed_demo.php,
-- because their dates must be worked out from today.
-- =====================================================================

USE subscription_manager;

INSERT INTO categories (name, slug) VALUES
    ('Streaming',  'streaming'),
    ('Music',      'music'),
    ('Software',   'software'),
    ('Internet',   'internet'),
    ('Fitness',    'fitness'),
    ('Education',  'education'),
    ('Storage',    'storage'),
    ('Other',      'other'),
    ('Social',            'social'),
    ('Gaming',            'gaming'),
    ('AI & Innovation',   'ai'),
    ('Design & Creation', 'design'),
    ('VPN & Security',    'vpn');

INSERT INTO users (full_name, username, email, password_hash, base_currency, reminder_lead_days)
VALUES (
    'Demo User',
    'demo',
    'demo@example.com',
    '$2y$10$JtntL7VSaIyy4VKIkyMsceN6BX2bibmFeLYicPTT17vDBomBjlfDm',
    'USD',
    7
);
