# Subscription Management System — Plan Record

Status: Phase 1 and 2 (planning and design) drafted. Waiting for student approval.
Stack: PHP 8 (native), MySQL/MariaDB, HTML5, CSS3, JavaScript, Bootstrap (limited), XAMPP.

---

## 1. What the system is

A web application that lets one person keep all recurring subscriptions in one place.
It records subscriptions and payments. It does not move money.

Core idea: the database is the only source of truth. Every number on screen comes from a query.

---

## 2. Purpose and users

Purpose: replace scattered notes and memory with one record of what renews, when, and at what cost.

Intended user: a single individual (student, professional, household) who pays for several
recurring services and wants to see total cost and upcoming renewals.

Not in scope for v1: families, teams, admins, payment processing, bank sync, email/SMS sending.

---

## 3. Functional modules

| # | Module | Main actions |
|---|--------|--------------|
| M1 | Authentication | register, login, logout, session, protected pages |
| M2 | Dashboard | active count, monthly and yearly cost, upcoming renewals, recent subscriptions, recent payments |
| M3 | Subscriptions | list, search, filter, create, view, edit, delete (guarded), activate/pause/cancel |
| M4 | Payments | record payment, list history per subscription, block accidental duplicates |
| M5 | Reminders | generate notifications for renewals inside the reminder window, unread/read, history, set reminder days |
| M6 | Reports | monthly and yearly spend, spend per category, active vs cancelled, payment history |
| M7 | Settings | display name, reminder lead days, base currency |

Not building: user roles, exports to PDF/Excel, multi-currency conversion, charts library
dependency, email sending. Each one adds risk without adding marks.

---

## 4. Database design

### users
| column | type | note |
|---|---|---|
| id | INT UNSIGNED PK AI | |
| full_name | VARCHAR(100) | |
| email | VARCHAR(190) UNIQUE | lowercased before insert |
| password_hash | VARCHAR(255) | password_hash(), PASSWORD_DEFAULT |
| base_currency | CHAR(3) default 'USD' | used by reports |
| reminder_lead_days | TINYINT UNSIGNED default 7 | 1..60 |
| created_at, updated_at | TIMESTAMP | |

### categories
| column | type | note |
|---|---|---|
| id | TINYINT UNSIGNED PK AI | |
| name | VARCHAR(50) UNIQUE | |
| slug | VARCHAR(50) UNIQUE | for CSS hooks / filters |

Seeded once: Streaming, Music, Software, Internet, Fitness, Education, Storage, Other.
Read-only in v1. Reason: fixed list keeps reports consistent and removes a CRUD screen.

### subscriptions
| column | type | note |
|---|---|---|
| id | INT UNSIGNED PK AI | |
| user_id | INT UNSIGNED FK -> users.id ON DELETE CASCADE | owner |
| category_id | TINYINT UNSIGNED FK -> categories.id ON DELETE RESTRICT | |
| service_name | VARCHAR(100) | |
| description | VARCHAR(255) NULL | |
| cost | DECIMAL(10,2) | never FLOAT |
| currency | CHAR(3) | |
| billing_cycle | ENUM('weekly','monthly','quarterly','yearly','custom') | |
| custom_interval_days | SMALLINT UNSIGNED NULL | required only when custom |
| start_date | DATE | |
| next_renewal_date | DATE | indexed |
| status | ENUM('active','paused','cancelled') default 'active' | |
| notes | TEXT NULL | |
| created_at, updated_at | TIMESTAMP | |

Indexes: (user_id, status), (user_id, next_renewal_date), (user_id, category_id).

### payments
| column | type | note |
|---|---|---|
| id | INT UNSIGNED PK AI | |
| user_id | INT UNSIGNED FK -> users.id ON DELETE CASCADE | owner, denormalised for fast checks |
| subscription_id | INT UNSIGNED FK -> subscriptions.id ON DELETE RESTRICT | keeps history honest |
| amount | DECIMAL(10,2) | |
| payment_date | DATE | |
| payment_method | ENUM('cash','card','mobile_money','bank_transfer','other') | |
| transaction_ref | VARCHAR(100) NULL | |
| notes | VARCHAR(255) NULL | |
| dedupe_key | CHAR(64) UNIQUE | stops double form submit |
| created_at | TIMESTAMP | |

Index: (subscription_id, payment_date), (user_id, payment_date).

### notifications
| column | type | note |
|---|---|---|
| id | INT UNSIGNED PK AI | |
| user_id | INT UNSIGNED FK -> users.id ON DELETE CASCADE | |
| subscription_id | INT UNSIGNED NULL FK -> subscriptions.id ON DELETE CASCADE | |
| type | ENUM('renewal','info') | |
| message | VARCHAR(255) | |
| due_date | DATE NULL | renewal date the notice is about |
| is_read | TINYINT(1) default 0 | |
| read_at | DATETIME NULL | |
| created_at | TIMESTAMP | |
| | UNIQUE (subscription_id, type, due_date) | one notice per renewal |

### Relationships
- users 1 : N subscriptions
- users 1 : N payments
- users 1 : N notifications
- categories 1 : N subscriptions
- subscriptions 1 : N payments
- subscriptions 1 : N notifications

### Deletion policy
- A subscription with payments cannot be hard deleted. The app says: set it to cancelled to keep history.
- A subscription with no payments can be deleted (payments RESTRICT, notifications CASCADE).
- Cancelling keeps the row, so reports stay correct.

### Duplicate prevention
- Payment form carries a random `dedupe_key` in a hidden field and in the session.
- `payments.dedupe_key` is UNIQUE, so a second submit fails at the database, not in JavaScript.
- The insert runs inside a transaction.

---

## 5. Application architecture

Classic server-rendered PHP, three layers, no framework:

1. Presentation: PHP templates + one CSS file per page group.
2. Application: page controllers (one file per page) that validate, authorise, call data functions, then render.
3. Data: functions in `includes/` that run prepared PDO statements.

Boot flow for every page:
`config/config.php` -> `includes/bootstrap.php` (constants, PDO, session, helpers) -> page controller -> template.

Rules:
- One PDO connection, created once, `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`.
- All output through `e()` (htmlspecialchars).
- All POST forms carry `csrf_token`, checked by `verify_csrf()`.
- Every query that returns user data includes `WHERE user_id = :uid`. Ownership is checked a second time in the controller for single-record actions.
- Redirect after POST (PRG) so refresh does not resubmit.

---

## 6. Folder structure

```
subscription-manager/            (C:\xampp\htdocs\subscription-manager)
├── config/
│   └── config.php               DB credentials, app constants
├── includes/
│   ├── bootstrap.php            session, autoload of helpers, guard
│   ├── db.php                   PDO connection
│   ├── auth.php                 current_user(), require_login()
│   ├── csrf.php                 csrf_token(), verify_csrf()
│   ├── helpers.php              e(), redirect(), flash(), money(), dates
│   ├── subscriptions.php        data functions
│   ├── payments.php
│   ├── notifications.php
│   └── reports.php
├── templates/
│   ├── header.php               <head>, sidebar, topbar
│   ├── footer.php
│   └── flash.php
├── assets/
│   ├── css/app.css              the design system
│   ├── js/app.js                confirms, sidebar toggle, small filters
│   └── vendor/bootstrap/        local Bootstrap files (no CDN)
├── index.php                    entry: dashboard or redirect to login
├── register.php  login.php  logout.php
├── dashboard.php
├── subscriptions/  index.php create.php edit.php view.php action.php
├── payments/       index.php create.php
├── notifications/  index.php mark_read.php
├── reports/        index.php
├── settings.php
├── sql/
│   ├── schema.sql
│   └── seed.sql
├── docs/
│   ├── PLAN.md  (this file)
│   └── TESTING.md
└── README.md                    install steps for XAMPP
```

`config/` and `includes/` start with `defined('APP_BOOTSTRAP') or exit;` so a direct browser hit
returns nothing.

---

## 7. UI direction

- Sidebar 232px, white, 1px border, no shadow. Main area on #F6F7F9.
- One accent colour: deep teal #0F766E. Danger red only for destructive actions.
- Type scale: 13/14/16/20/24. One family stack, no web font download.
- Cards: 8px radius, 1px #E4E7EC border, shadow only on hover for rows.
- Tables for records. No card grid for subscriptions.
- Numbers right-aligned, tabular figures.
- Charts: horizontal CSS bars for category spend. No chart library.
- Messages: inline banner at the top of the form, one line.
- Empty states: one sentence plus the action button.
- Responsive: sidebar collapses to a top bar under 900px; tables scroll.

---

## 8. Roadmap

| Phase | Deliverable | Stop point |
|---|---|---|
| 1 | This plan | approval |
| 2 | ER diagram (text) + architecture confirmed | approval |
| 3 | schema.sql, seed.sql, db.php, connection test page | you run it in phpMyAdmin |
| 4 | register, login, logout, auth guards, CSRF | you test two accounts |
| 5a | layout, CSS, dashboard | you review the look |
| 5b | subscription CRUD + search/filter | you test CRUD |
| 5c | payments + duplicate guard | you test double submit |
| 5d | notifications + reminder window | you test dates |
| 5e | reports | you check figures against SQL |
| 6 | responsive pass, form polish, empty states | you check phone width |
| 7 | TESTING.md filled with real results | your test run |
| 8 | README, sample accounts, limitations, demo script | done |

---

## 9. Decisions (answered and approved)

1. Currency: one base currency for reports, each subscription stores its own currency code.
   Reports group by currency and never add different currencies together. APPROVED.
2. Categories: fixed seeded list, read-only in v1. APPROVED.
3. Delete: blocked when payments exist; the user is told to cancel instead. APPROVED.
4. Bootstrap: local files in `assets/vendor/bootstrap/`. APPROVED.
5. Renewal dates: add months from the start date, clamp to the last day of shorter months.
   APPROVED.
6. Sample data: one demo account with sample subscriptions and payments. APPROVED.

Added in Phase 2 (D7): the system does not move `next_renewal_date` on its own. Recording a
payment may advance it one cycle. See `docs/DESIGN.md`.

## 10. Phase status

| Phase | Status |
|---|---|
| 1 Requirements and planning | done |
| 2 System design | done, see `docs/DESIGN.md` |
| 3 Database implementation | done: `sql/schema.sql`, `sql/seed.sql` loaded and checked |
| 4 Authentication | done: register, sign in, sign out, guards, CSRF |
| 5a Dashboard | done |
| 5b Subscriptions | done: list, search, filter, create, view, edit, delete, status |
| 5c Payments | done: record, history, duplicate guard |
| 5d Reminders | done: sync, list, read state, configurable days |
| 5e Reports | done: monthly, yearly, per category, paid per month |
| 6 UI/UX | done: one stylesheet, responsive rules, empty states |
| 7 Testing | done: 62 automated checks, see `docs/TESTING.md` |
| 8 Finalisation | done: README, demo account, limitations, testing record |

Outstanding, for the student to do:

1. Run the app once from XAMPP Apache, not only from the PHP built-in server.
2. Open it on a phone or narrow window and confirm the sidebar collapses.
3. Write the academic report chapters from `docs/DESIGN.md` and `docs/TESTING.md`.
