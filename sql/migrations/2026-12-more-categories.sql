-- =====================================================================
-- More categories for the wider service list.
-- Run once on an existing database. A fresh import of sql/schema.sql and
-- sql/seed.sql already contains these rows.
-- =====================================================================

USE subscription_manager;

INSERT IGNORE INTO categories (name, slug) VALUES
    ('Social',            'social'),
    ('Gaming',            'gaming'),
    ('AI & Innovation',   'ai'),
    ('Design & Creation', 'design'),
    ('VPN & Security',    'vpn');
