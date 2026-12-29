# Subscription Management System — System Design (Phase 2)

Status: drafted, waiting for approval before Phase 3 (SQL schema).
Stack: PHP 8 (native), MySQL/MariaDB in XAMPP, HTML5, CSS3, JavaScript, local Bootstrap.

---

## 1. Decision log

| # | Decision | Choice | Reason |
|---|---|---|---|
| D1 | Currency | `users.base_currency` for reports. Each subscription stores its own `currency`. | Reports never add different currencies. The figure stays true. |
| D2 | Categories | Fixed seeded list, read-only in v1. | Reports stay comparable. Removes a CRUD screen nobody needs. |
| D3 | Delete policy | Block delete when payments exist (`ON DELETE RESTRICT`). Suggest cancel instead. | Payments are financial history. History must not change. |
| D4 | Bootstrap | Local files in `assets/vendor/bootstrap/`. | Works offline on the lecturer's machine. |
| D5 | Renewal dates | Add months from the start date, then clamp to the last day of the target month. | 31 Jan monthly renews on 28/29 Feb, then 31 Mar. |
| D6 | Sample data | One demo account with 5 subscriptions and payments. | Enough to show reports. Clearly labelled as demo data. |
| D7 | Renewal advance | The system never moves `next_renewal_date` on its own. Recording a payment can move it forward one cycle (checkbox, ticked by default). | No silent data change. A date that passed shows "overdue", which is true. |

D7 is new since the plan approval. It replaces the idea of auto-advancing dates. Tell me if you
want the other behaviour.

---

## 2. ER diagram

Plain text:

```
                  +----------------+
                  |   categories   |
                  +----------------+
                  | PK id          |
                  |    name        |
                  |    slug        |
                  +--------+-------+
                           | 1
                           |
                           | N
+--------------+    +------+-----------------------------------+
|    users     |    |              subscriptions               |
+--------------+    +------------------------------------------+
| PK id        | 1  | PK id                                    |
|    full_name |----| FK user_id      -> users.id              |
|    email     |  N | FK category_id  -> categories.id         |
|    password_ |    |    service_name, description             |
|      hash    |    |    cost, currency, billing_cycle         |
|    base_curr |    |    custom_interval_days                  |
|    reminder_ |    |    start_date, next_renewal_date         |
|      lead_d  |    |    status, notes                         |
|    last_login|    +------+------------------+----------------+
+------+-------+           | 1                | 1
       | 1                 |                  |
       |                   | N                | N
       |            +------+-------+   +------+-------------+
       |            |   payments   |   |  notifications   |
       |            +--------------+   +------------------+
       |        N   | PK id        |   | PK id            |
       +------------| FK user_id   |   | FK user_id       |
                    | FK subs_id   |   | FK subscription_id (NULL allowed) |
                    |    amount    |   |    type, message |
                    |    pay_date  |   |    due_date      |
                    |    method    |   |    is_read, read_at |
                    |    txn_ref   |   +------------------+
                    |    dedupe_key|
                    +--------------+
```

Mermaid version, if you open this file in a viewer that draws it:

```mermaid
erDiagram
    users ||--o{ subscriptions : owns
    users ||--o{ payments : records
    users ||--o{ notifications : receives
    categories ||--o{ subscriptions : classifies
    subscriptions ||--o{ payments : has
    subscriptions ||--o{ notifications : triggers
```

Read `||--o{` as "one to zero-or-many".

---

## 3. Entities

Notation: PK = primary key, FK = foreign key, UQ = unique, CHK = check constraint.
All tables: InnoDB, `utf8mb4_unicode_ci`, `id INT UNSIGNED AUTO_INCREMENT` unless stated.

### 3.1 users

| Column | Type | Rules |
|---|---|---|
| id | INT UNSIGNED | PK |
| full_name | VARCHAR(100) | NOT NULL |
| email | VARCHAR(190) | NOT NULL, UQ, stored lowercase |
| password_hash | VARCHAR(255) | NOT NULL |
| base_currency | CHAR(3) | NOT NULL, default 'USD' |
| reminder_lead_days | TINYINT UNSIGNED | NOT NULL, default 7, CHK 1..60 |
| last_login_at | DATETIME | NULL |
| created_at | TIMESTAMP | default current time |
| updated_at | TIMESTAMP | auto-update |

`VARCHAR(190)` for email because a unique index on `utf8mb4` allows 767 bytes in older index
formats. 190 × 4 = 760 bytes. Safe on any MySQL version.

Settings live here, not in a separate table. Reason: one row per user, no repeating data.
A `settings` table would be an empty join for no gain.

### 3.2 categories

| Column | Type | Rules |
|---|---|---|
| id | TINYINT UNSIGNED | PK |
| name | VARCHAR(50) | NOT NULL, UQ |
| slug | VARCHAR(50) | NOT NULL, UQ, lowercase, used in CSS and filter links |

Seed rows: Streaming, Music, Software, Internet, Fitness, Education, Storage, Other.

### 3.3 subscriptions

| Column | Type | Rules |
|---|---|---|
| id | INT UNSIGNED | PK |
| user_id | INT UNSIGNED | NOT NULL, FK users(id) ON DELETE CASCADE |
| category_id | TINYINT UNSIGNED | NOT NULL, FK categories(id) ON DELETE RESTRICT |
| service_name | VARCHAR(100) | NOT NULL |
| description | VARCHAR(255) | NULL |
| cost | DECIMAL(10,2) | NOT NULL, CHK cost >= 0 |
| currency | CHAR(3) | NOT NULL |
| billing_cycle | ENUM weekly, monthly, quarterly, yearly, custom | NOT NULL, default monthly |
| custom_interval_days | SMALLINT UNSIGNED | NULL, CHK 1..366 |
| start_date | DATE | NOT NULL |
| next_renewal_date | DATE | NOT NULL |
| status | ENUM active, paused, cancelled | NOT NULL, default active |
| notes | TEXT | NULL |
| created_at, updated_at | TIMESTAMP | as users |

Checks:
- `custom_interval_days` must be set when `billing_cycle = 'custom'`, and must be NULL otherwise.
- `next_renewal_date >= start_date`.

Indexes: `(user_id, status)`, `(user_id, next_renewal_date)`, `(category_id)`.

No unique key on `(user_id, service_name)`. One person can hold two Netflix plans.
Duplicate service names are a real case, not an error.

`user_id` is on this table even though `category_id` is shared. Ownership is checked on the row
itself, in one condition, on every query. Nothing is inferred by joining up to `users`.

### 3.4 payments

| Column | Type | Rules |
|---|---|---|
| id | INT UNSIGNED | PK |
| user_id | INT UNSIGNED | NOT NULL, FK users(id) ON DELETE CASCADE |
| subscription_id | INT UNSIGNED | NOT NULL, FK subscriptions(id) ON DELETE RESTRICT |
| amount | DECIMAL(10,2) | NOT NULL, CHK amount > 0 |
| payment_date | DATE | NOT NULL |
| payment_method | ENUM card, mobile_money, bank_transfer, cash, other | NOT NULL |
| transaction_ref | VARCHAR(100) | NULL |
| notes | VARCHAR(255) | NULL |
| dedupe_key | CHAR(64) | NOT NULL, UQ |
| created_at | TIMESTAMP | default current time |

Indexes: `(subscription_id, payment_date)`, `(user_id, payment_date)`.

`user_id` repeats on this table on purpose. It lets the reports and permission checks filter
without a join. The cost is one extra column. The database keeps it correct because the insert
always takes the owner from the subscription row, never from the form.

`dedupe_key` is a random 32-byte hex string made when the form is shown. It is stored in the
session and in a hidden field. A second submit hits the unique key and is rejected.

### 3.5 notifications

| Column | Type | Rules |
|---|---|---|
| id | INT UNSIGNED | PK |
| user_id | INT UNSIGNED | NOT NULL, FK users(id) ON DELETE CASCADE |
| subscription_id | INT UNSIGNED | NULL, FK subscriptions(id) ON DELETE CASCADE |
| type | ENUM renewal, info | NOT NULL, default renewal |
| message | VARCHAR(255) | NOT NULL |
| due_date | DATE | NULL |
| is_read | TINYINT(1) | NOT NULL, default 0 |
| read_at | DATETIME | NULL |
| created_at | TIMESTAMP | default current time |

UQ `(subscription_id, type, due_date)` — one notice per renewal date. This is what stops the
reminder list from filling with the same message every time a page loads.
Index `(user_id, is_read, created_at)` for the badge count and the list.

`subscription_id` allows NULL because a future notice may not belong to a subscription. MySQL
treats NULLs as distinct in a unique key, so `info` rows can repeat. That is intended.

---

## 4. Relationships and integrity rules

| Parent | Child | Type | On delete |
|---|---|---|---|
| users | subscriptions | 1 : N | CASCADE |
| users | payments | 1 : N | CASCADE |
| users | notifications | 1 : N | CASCADE |
| categories | subscriptions | 1 : N | RESTRICT |
| subscriptions | payments | 1 : N | RESTRICT |
| subscriptions | notifications | 1 : N | CASCADE |

Rules the design enforces:

1. A payment cannot exist without a subscription. `RESTRICT` makes the database refuse.
2. A subscription cannot be deleted while it has payments. The app catches the error and shows
   "This subscription has 4 payments. Set it to cancelled to keep the history."
3. Deleting a user removes that user's subscriptions, payments and notifications together.
   The user never appears in another user's report, because no row points across owners.
4. A cancelled subscription keeps its payments and keeps counting in past reports. It stops
   counting in the "monthly cost" figure, which only reads `status = 'active'`.
5. `notifications` follows the subscription, so no notice survives a deleted record.

---

## 5. Application architecture

### 5.1 Layers

```
Browser
  |
  | HTTP GET/POST
  v
Page controller        (root, subscriptions/, payments/, notifications/, reports/)
  |  - require_login()
  |  - verify_csrf() on POST
  |  - validate input
  |  - check ownership
  v
Data functions         (includes/subscriptions.php, payments.php, ...)
  |  - prepared PDO statements only
  v
MySQL
```

The controller never writes SQL. The data file never writes HTML. The template never queries.
That separation is what you can explain on one slide.

### 5.2 Request lifecycle

Every page runs this order:

1. `require '../includes/bootstrap.php'`
2. bootstrap sets the timezone and error reporting from `config/config.php`, opens one PDO
   connection, starts the session with secure cookie flags, loads the helper files.
3. Controller calls `require_login()`. No session user means redirect to `login.php` and stop.
4. Controller handles the request: read input, validate, act, set a flash message, redirect.
   A GET renders; a POST redirects (Post/Redirect/Get).
5. Controller includes `templates/header.php`, prints the page, includes `templates/footer.php`.
6. `templates/flash.php` shows one message from the session, then clears it.

### 5.3 File responsibilities

| File | Responsibility |
|---|---|
| `config/config.php` | DB host, name, user, password; app constants. Not in git. |
| `includes/bootstrap.php` | One entry point. Sets up PDO, session, helpers. Every page starts here. |
| `includes/db.php` | `db()` returns the single PDO instance. |
| `includes/auth.php` | `current_user()`, `require_login()`, `login()`, `logout()`, `register_user()`. |
| `includes/csrf.php` | `csrf_token()`, `csrf_field()`, `verify_csrf()`. |
| `includes/helpers.php` | `e()`, `redirect()`, `flash()`, `old()`, `money_*()`, `renewal_*()`. |
| `includes/subscriptions.php` | list, filter, find, create, update, set_status, delete. |
| `includes/payments.php` | list, find, create, duplicate check, totals. |
| `includes/notifications.php` | sync, list, unread count, mark read. |
| `includes/reports.php` | monthly total, yearly total, spend per category, status counts. |
| `includes/validation.php` | small pure functions: `required()`, `max_len()`, `valid_date()`, `valid_currency()`. |

### 5.4 Screen map

| URL | Method | Access | Purpose |
|---|---|---|---|
| `/index.php` | GET | public | Send to dashboard or login |
| `/register.php` | GET, POST | public | Create account |
| `/login.php` | GET, POST | public | Sign in |
| `/logout.php` | POST | user | End session (POST so a link cannot end it) |
| `/dashboard.php` | GET | user | Figures, upcoming renewals, recent rows |
| `/subscriptions/index.php` | GET | user | Table, search, filters, pagination |
| `/subscriptions/view.php?id=` | GET | owner | Details, payments, notices |
| `/subscriptions/create.php` | GET, POST | user | Add |
| `/subscriptions/edit.php?id=` | GET, POST | owner | Change |
| `/subscriptions/action.php` | POST | owner | Delete, pause, activate, cancel |
| `/payments/index.php` | GET | user | All payments, filter by subscription |
| `/payments/create.php` | GET, POST | owner | Record a payment |
| `/notifications/index.php` | GET | user | Notices and history |
| `/notifications/mark_read.php` | POST | owner | Mark one, or all, as read |
| `/reports/index.php` | GET | user | Spend and history figures |
| `/settings.php` | GET, POST | user | Name, currency, reminder days |

### 5.5 Navigation

Sidebar, in this order: Dashboard, Subscriptions, Payments, Reminders (with unread badge),
Reports, then Settings at the bottom, then Sign out. One active item, marked by a 2px left
border in the accent colour and a light background. The top bar also holds the
theme button: light mode or dark mode.

---

## 6. Calculation rules

These are the rules a lecturer is most likely to question. Write them in your report.

### 6.1 Money

- Storage: `DECIMAL(10,2)`. Exact. Never `FLOAT`.
- Reading: PDO returns a string. We never add strings.
- Adding: convert to whole cents with `money_to_cents()`, sum as integers, then format.
  Reason: even with an exact database, PHP `float` addition drifts (`0.1 + 0.2`).
- Format: `number_format($value, 2)`, with the currency code in front.
- Reports never add two different currency codes. Each currency gets its own figure.
  The headline uses `users.base_currency`; other currencies appear in a small note below.

### 6.2 Monthly and yearly cost

Only `status = 'active'` rows count. Each cost is normalised to one month first:

| Cycle | Monthly equivalent |
|---|---|
| weekly | cost × 52 / 12 |
| monthly | cost |
| quarterly | cost / 3 |
| yearly | cost / 12 |
| custom N days | cost × (365 / 12) / N |

Yearly equivalent = monthly equivalent × 12. The dashboard prints one line under the figure:
"Monthly cost is each cycle converted to one month." No hidden logic.

### 6.3 Renewal dates

Anchor day = day of month of `start_date`.

- monthly: start + n months
- quarterly: start + 3n months
- yearly: start + 12n years (29 Feb becomes 28 Feb)
- weekly: start + 7n days
- custom: start + Nn days

Always count from `start_date`, never from `next_renewal_date`.
Reason: 31 Jan → 28 Feb → 31 Mar with the anchor. Counting from the previous date gives
31 Jan → 28 Feb → 28 Mar and the subscription slowly drifts earlier. That bug is common and
easy to show in a test.

Clamp rule: if the target month is shorter, use its last day.

State labels on the list and dashboard: "in 12 days", "today", "overdue by 3 days".
The system does not move the date. Recording a payment can advance it one cycle (D7).

### 6.4 Reminders

`sync_renewal_notifications($userId)` runs on dashboard, list and reminder pages:

```
SELECT id, service_name, cost, currency, next_renewal_date
FROM subscriptions
WHERE user_id = ?
  AND status = 'active'
  AND next_renewal_date <= CURDATE() + INTERVAL ? DAY
```

For each row, insert one notice with `due_date = next_renewal_date`. The unique key ignores
repeats. Result: one notice per renewal, no duplicates, no cron job, no fake email.
The limitation goes in the report: notices appear when the user opens the application, so a
user who never logs in is never reminded. Email needs an SMTP service and is out of scope.

Read state: `is_read`, `read_at`. The sidebar badge counts `is_read = 0`.

---

## 7. Security model

| Risk | Control |
|---|---|
| SQL injection | PDO prepared statements, `ATTR_EMULATE_PREPARES = false`. No string-concatenated SQL. |
| Stored XSS | `e()` = `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` on every output. |
| CSRF | Random token in session, hidden field, `hash_equals()` check on every POST. |
| Password theft | `password_hash()` with `PASSWORD_DEFAULT`. Verify with `password_verify()`. |
| Session theft | `httponly`, `samesite=Lax`, `session_regenerate_id(true)` at login, idle timeout. |
| Cross-user access | `WHERE user_id = :uid` in every query. `find_subscription($id, $uid)` returns null when not owned, and the page shows 404. |
| Mass assignment | Controllers read only the named fields they need. No `$_POST` mass insert. |
| Credential exposure | `config/config.php` holds no real password. The public site reads its database settings from Vercel environment variables. |
| Brute force | 5 failed logins per session per 15 minutes, then a wait message. Limitation: a per-session counter, not per IP. Say so in the report. |
| Form tampering | Server-side validation of every field. Frontend checks are a convenience only. |

---

## 8. Screen-level design notes

- **Dashboard:** 3 figures in one row (active, monthly cost, yearly cost), then two chart panels
  (monthly cost by category and paid per month for 6 months), both drawn in CSS from real sums.
  Under them, two columns: upcoming renewals and recent payments, then recently added subscriptions.
- **Subscriptions list:** search box, category and status selects, then one card per subscription:
  logo, name, category, cost, cycle, next renewal, status, View and Edit. The grid, compact grid
  and list buttons only change a `data-view` attribute on the list, so every layout shares the same
  markup, links and filters. The choice is kept in `localStorage` under `sms-subs-view`.
- **Subscription view:** two columns. Left: details and notes. Right: payment history table plus
  a "Record payment" button.
- **Reports:** 3 figures, a cost-per-currency table when needed, a category bar chart and a paid
  per month bar chart. The payment chart has 3, 6, 12 and 24 month buttons (a GET option, so the
  choice is a shareable link).
- **Forms:** two-column grid on desktop, one column on mobile. Inline error text under the field.
  Destructive actions use a `confirm()` dialog that names the record. Every password field has
  an eye button that shows or hides the text.
- **Sign-in and sign-up:** a password eye button, and a "Forgot password?" link. The reset page
  sends a 6-digit code to the account email, then accepts the code and a new password. It shows
  the same message for every email, ends all sessions of the account, and logs the event.

---

## 9. Next phase checklist (Phase 3)

1. `sql/schema.sql` — the application tables, in dependency order, with keys, checks and indexes.
2. `sql/seed.sql` — 13 categories and the demo account.
3. `config/config.php` and `includes/bootstrap.php`, `includes/db.php`.
4. `db-test.php` — a throwaway page that prints the MySQL version, the table list and row counts,
   so you can prove the connection before any real page exists.
5. You run `schema.sql` in phpMyAdmin and tell me the result. Then we start Phase 4.

Questions this design still leaves open, which I will settle in Phase 3 unless you object:

- Timezone constant: `Africa/Dar_es_Salaam`. "Today" depends on it. Change it in config if wrong.
- Demo account email: `demo@example.com`, password `Demo1234`. You can rename it.

---

## 10. Hosting on Vercel

Vercel serves static files and JavaScript functions. It has no PHP runtime, so
a plain `.php` file is sent to the browser as a download. `vercel.json` adds the
community runtime `vercel-php@0.9.0` (PHP 8.5, with `pdo_mysql`) and gives it one
entry file.

```
browser ──▶ Vercel route ──▶ api/index.php ──▶ real page (dashboard.php, …)
                │
                └─ assets/* ──▶ CDN, no function
```

- `api/index.php` reads the request path and runs that page from the project
  folder. It refuses `..`, any path that does not end in `.php`, and the folders
  that hold code: `api`, `assets`, `config`, `docs`, `includes`, `sql`,
  `templates`, `tools`.
- Static assets keep their own URLs, so `url()` and `BASE_URL` behave as before.
- The function disk is not shared between requests, so `SESSION_STORE` changes
  from `files` to `database` when `VERCEL` is set. `DbSessionHandler` in
  `includes/db_sessions.php` writes the same `$_SESSION` data to the `sessions`
  table. The rest of the code is unchanged.
- Database settings come from environment variables, with the XAMPP values as
  the fallback: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` and the
  optional `DB_SSL_CA`.

---

## 11. Settings centre

### 11.1 Layout

`settings.php` is one route with three tabs (`?tab=account`, `system`, `security`).
Every form posts back to the same page with a hidden `action`. A successful action
redirects (POST/redirect/GET); a failed one re-renders the same tab with inline
errors. The sidebar uses the same icon family as the main navigation.

### 11.2 New tables (see `sql/migrations/2026-12-settings-center.sql`)

| Table | Purpose |
|---|---|
| `user_preferences` | One row per user: theme mode, auto-theme times, theme name, wallpaper and its four sliders, density, reduced motion, date format, time zone, default billing cycle. |
| `user_theme_favorites` | Theme slugs a user marked with the star. |
| `user_sessions` | One row per browser session; `revoked = 1` ends it on the next request. |
| `security_events` | Sign-in, password, email, 2FA and session events, with IP and user agent. |
| `verification_codes` | 6-digit codes for email change, backup email and email 2FA. Only `password_hash()` values are stored, 15-minute expiry, 5 attempts. |
| `recovery_codes` | Ten one-time codes per user, stored as hashes; `used_at` marks a used code. |

New `users` columns: `username` (unique, nullable), `backup_email` and its verified
date, `phone` and its verified date, `twofa_enabled`, `twofa_method`, `twofa_secret`,
`last_password_changed_at`.

### 11.3 Theme model

- The base `data-theme` is still light or dark, and `data-theme-name` carries the
  palette slug. PHP prints every palette as `:root[data-theme-name="…"]`.
- The Default palette has no rule, so Light/Dark/System/Auto keep full effect on it.
  Each named palette ships its own status colours, so a light palette never borrows
  dark pills.
- Preferences come from the database, not `localStorage`. The top-bar button is a
  small form that cycles Light → Dark → System → Auto and saves the result, so the
  choice follows the account to another browser.
- Wallpapers are gradients behind a fixed `body::before` layer. Panels turn
  semi-transparent while a wallpaper is on. Opacity, blur, brightness and saturation
  are CSS variables.

### 11.4 Security decisions

| Rule | Implementation |
|---|---|
| Password change needs the current password | `password_verify()` before the update; new hash with `PASSWORD_DEFAULT`; other sessions revoked. |
| Email change cannot skip verification | Code sent to the new address; `users.email` changes only after the code is accepted. Current password also required. |
| Usernames stay unique | `uq_users_username` plus a server check that excludes the current user. |
| Two-factor is real | `attempt_login()` stops before setting `user_id`. `twofactor.php` accepts a TOTP code, an email code or a recovery code before `complete_login()` runs. |
| Recovery codes are one-time | Hashes in `recovery_codes`; `used_at` is set on the row that matches. |
| Ending a session works for both stores | The `user_sessions` row is marked revoked and `require_login()` refuses it; database sessions are deleted as well. |
| SMS is not claimed | No provider is configured. The phone form saves an unverified number and the page says so. |
| Mail is honest in development | `send_system_email()` writes to `storage/mail.log` when `MAIL_ENABLED` is off and `APP_DEBUG` is on. The UI says the code went to the log. |
