# Upgraded scope: integration, email detection and sync engine

Status: not started. The application was restored to its first phase: the five core tables
and the manual subscription manager. No provider, token, sync or email code is in the app.
This file is the plan for a later phase. Every step below (A-E) still has to be built;
the code of steps A-C was removed on request, so the rows marked "done" below describe
that earlier work only, not files that exist now.
See `docs/TESTING.md` for the tests of the first phase.

---

## 1. Where the project stands

Built and tested (5 tables: users, categories, subscriptions, payments, notifications):

- Authentication, sessions, CSRF, account isolation.
- Subscription management: add, edit, view, delete (guarded), cancel, pause, search, filter.
- Payments with one-time duplicate key, expenses, reports, dashboard.
- In-app renewal reminders.

Not built (this plan): provider registry, OAuth connections, encrypted tokens, email
detection, scheduled sync, field-level conflict rules, sync audit trail.

---

## 2. MAIN FINDING: what provider APIs really expose

Checked against official documentation in December 2026. No public API of the consumer
services you listed returns a person's price, currency and renewal date.

| Provider | What the official API really gives | Category |
|---|---|---|
| Stripe (test mode) | `GET /v1/subscriptions?customer=` returns plan, amount, currency, interval, current period end, status; invoices list payments. OAuth via Stripe Connect or a read-only restricted key. | Realistic now |
| Spotify | OAuth 2.0 works. `GET /v1/me` with `user-read-private` returns `product` = "premium" or "free". No price, no date, no payment. Development-mode apps are limited to the owner plus a few named users. | Limited |
| Google (YouTube Premium, Google One, Drive) | No consumer billing or subscription API. Cloud Billing covers Google Cloud, not personal plans. | Unsupported |
| Microsoft 365 (personal) | Graph `subscribedSkus` is tenant-level and admin-only. No personal-plan billing data. | Unsupported |
| Netflix, Amazon Prime, Adobe Creative Cloud (consumer), Apple iCloud/App Store | No public API for personal subscription billing. | Unsupported |
| ISPs, gyms, local services | No API. | Manual only |

Consequences written into the design:

1. The "official API" path is real for billing platforms (Stripe, and the same shape for
   Paddle) but not for streaming services. Services without an API are reached through
   email receipts or manual entry. This is not a shortcut; it is the actual state of the
   industry.
2. Recommended first integration: **Stripe in test mode**. It needs no commercial approval,
   gives real, verifiable subscription data, and works end to end from this machine.
   Spotify can follow as a limited integration that reads the plan tier only.
3. Email detection is the main automatic path for the services named in the brief.

---

## 3. New tables (proposed)

All InnoDB, utf8mb4, same naming style as `sql/schema.sql`.

### 3.1 providers (registry, seeded)

| Column | Type | Note |
|---|---|---|
| id | TINYINT UNSIGNED PK | |
| slug | VARCHAR(40) UQ | e.g. `stripe`, `spotify`, `gmail` |
| name | VARCHAR(80) | |
| kind | ENUM('billing','service','email') | |
| auth_type | ENUM('oauth2','api_key','none') | |
| authorization_endpoint | VARCHAR(255) NULL | |
| token_endpoint | VARCHAR(255) NULL | |
| api_base_url | VARCHAR(255) NULL | |
| scopes | VARCHAR(255) NULL | requested scopes, shown to the user before consent |
| docs_url | VARCHAR(255) | |
| exposes_price | TINYINT(1) | honest capability flag |
| exposes_renewal_date | TINYINT(1) | |
| availability | ENUM('available','limited','unsupported') | |
| notes | VARCHAR(255) | limitation text shown on the Connect page |

### 3.2 connected_accounts

| Column | Type | Note |
|---|---|---|
| id | INT UNSIGNED PK | |
| user_id | INT UNSIGNED FK users CASCADE | |
| provider_id | TINYINT UNSIGNED FK providers RESTRICT | |
| external_account_id | VARCHAR(190) | provider user id or email |
| account_label | VARCHAR(190) | shown to the user |
| granted_scopes | VARCHAR(255) | |
| status | ENUM('connected','needs_reauth','disconnected') | |
| last_sync_at | DATETIME NULL | |
| last_sync_status | ENUM('success','partial','failed') NULL | |
| last_error | VARCHAR(255) NULL | short message, no tokens |
| connected_at, updated_at | TIMESTAMP | |
| | UQ (user_id, provider_id, external_account_id) | reconnect updates the same row |

### 3.3 integration_tokens

| Column | Type | Note |
|---|---|---|
| id | INT UNSIGNED PK | |
| connected_account_id | INT UNSIGNED UQ FK CASCADE | exactly one token set per connection |
| access_token_enc | VARBINARY(2048) | ciphertext (see the note below) |
| refresh_token_enc | VARBINARY(2048) NULL | |
| nonce | BINARY(24) | per-token random nonce |
| expires_at | DATETIME NULL | |
| updated_at | TIMESTAMP | |

Key: 32 random bytes in `config/config.php`, never in the database, never in JavaScript,
never logged. If the key is missing, connections are refused.

Note on the cipher: the plan named sodium `secretbox`, but the PHP build used here has no
sodium extension. `includes/crypto.php` uses AES-256-GCM through OpenSSL, which is also an
authenticated cipher: a changed byte fails instead of returning damaged text. If sodium is
present, it is used. XAMPP normally ships sodium, so the code works on both.

### 3.4 subscriptions additions

- `acquisition_method` ENUM('manual','api','email') NOT NULL DEFAULT 'manual'.
- `source_confirmed` TINYINT(1) DEFAULT 0 — an email detection is confirmed by the user
  before the row exists; an API row is confirmed by definition.

### 3.5 subscription_sources

| Column | Type | Note |
|---|---|---|
| id | INT UNSIGNED PK | |
| subscription_id | INT UNSIGNED FK CASCADE | |
| connected_account_id | INT UNSIGNED NULL FK CASCADE | NULL for manual |
| source | ENUM('manual','api','email') | |
| external_id | VARCHAR(190) NULL | provider subscription id |
| last_payload_hash | CHAR(64) NULL | skips unchanged rows |
| first_seen_at, last_seen_at, last_synced_at | DATETIME | |
| | UQ (subscription_id, source, external_id) | |
| | UQ (connected_account_id, source, external_id) | stops duplicate imports |

### 3.6 subscription_field_sources (conflict tracking)

| Column | Type | Note |
|---|---|---|
| subscription_id | INT UNSIGNED FK CASCADE | |
| field_name | VARCHAR(40) | cost, currency, next_renewal_date, status, ... |
| source | ENUM('manual','api','email') | who set the current value |
| updated_at | TIMESTAMP | |
| | PK (subscription_id, field_name) | |

Conflict rule: a manual edit sets that field to `manual`. Sync updates only fields whose
source is `api` or that are still empty. If the provider value differs from a `manual`
field, the sync keeps the user value and raises a notice ("Stripe reports 12.99; your value
is 9.99. Apply provider value?"). No silent overwrite.

### 3.7 sync_logs

| Column | Type | Note |
|---|---|---|
| id | INT UNSIGNED PK | |
| user_id | INT UNSIGNED FK CASCADE | |
| connected_account_id | INT UNSIGNED FK CASCADE | |
| trigger | ENUM('manual','scheduled') | |
| started_at, finished_at | DATETIME | |
| status | ENUM('running','success','partial','failed') | |
| found, created, updated, skipped, failed | SMALLINT UNSIGNED | counts |
| error_code | VARCHAR(40) NULL | e.g. `token_expired`, `rate_limited`, `http_500` |
| error_message | VARCHAR(255) NULL | never contains tokens or email bodies |

### 3.8 email_detection_logs

| Column | Type | Note |
|---|---|---|
| id | INT UNSIGNED PK | |
| user_id | INT UNSIGNED FK CASCADE | |
| connected_account_id | INT UNSIGNED FK CASCADE | |
| provider_message_id | VARCHAR(190) | Gmail/Graph message id |
| message_date | DATETIME | |
| sender_domain | VARCHAR(190) | e.g. `spotify.com`; sender address not stored |
| category | ENUM('receipt','renewal','cancellation','uncertain','ignored') | |
| extracted_service | VARCHAR(100) NULL | |
| extracted_amount | DECIMAL(10,2) NULL | |
| extracted_currency | CHAR(3) NULL | |
| extracted_date | DATE NULL | |
| extracted_renewal | DATE NULL | |
| confidence | ENUM('high','medium','low') | |
| review_state | ENUM('pending','confirmed','dismissed','ignored') | |
| subscription_id | INT UNSIGNED NULL FK SET NULL | |
| created_at | TIMESTAMP | |
| | UQ (connected_account_id, provider_message_id) | no reprocessing, no duplicate row |

No email body, subject or full address is stored. Only the fields above.

---

## 4. ER diagram additions

```
users 1---N connected_accounts N---1 providers
connected_accounts 1---1 integration_tokens
connected_accounts 1---N sync_logs
connected_accounts 1---N email_detection_logs
connected_accounts 1---N subscription_sources
subscriptions 1---N subscription_sources
subscriptions 1---N subscription_field_sources
subscriptions 1---N email_detection_logs   (only after confirmation)
```

---

## 5. Module design

### 5.1 Integrations (`integrations/`, `includes/integrations.php`) — built in step B

- `integrations/index.php`: registry with honest capability labels; Connect / Disconnect
  buttons for `available` providers; "Not supported: no public API" for the rest.
- `integrations/connect.php`: builds the authorization URL, stores a random `state`
  (32 bytes) in the session with user id and 10-minute expiry, redirects.
- `integrations/callback.php`: checks `state` with `hash_equals`, exchanges the code with
  the provider's token endpoint, encrypts the tokens with sodium before any INSERT,
  upserts `connected_accounts`, logs the result, redirects to the list.
- `integrations/disconnect.php` (POST + CSRF): calls the provider revoke endpoint when it
  exists, deletes the token row, sets status `disconnected`.
- `integrations/sync.php` (POST + CSRF): runs a manual sync for one connection.

### 5.2 Email detection (`email/`, `includes/email_detect.php`)

Built in step C for Gmail. Outlook (`Mail.Read`) uses the same rules and is left for a
later step, so its registry row is marked `limited`.

- Connect Gmail (scope `gmail.readonly`). The access token is refreshed with the stored
  refresh token when it has under five minutes left, so a scan keeps working.
- `email/index.php`: connection list, "Scan for subscription emails", scan log table,
  review queue of uncertain detections.
- Scan: `users.messages.list` with a narrow query (receipt, invoice, subscription, renewal,
  cancelled, last 60 days, max 100). For each candidate, fetch headers and plain text
  only, run rules, classify, then discard the body.
- Rules: sender domain, keywords, amount regex, currency, date; cancellation keywords;
  a receipt for a one-off purchase is classed `uncertain`, never auto-created.
- Confidence: `high` only when sender domain, amount and a recurring hint all match.
  Anything else waits in the review queue. A user confirms, edits or dismisses.
- Duplicate prevention: `email_detection_logs` unique key, plus `subscription_sources`
  lookup by (connected account, service name, amount).

### 5.3 Sync engine (`tools/sync.php`)

- CLI script; run by Windows Task Scheduler (every 15 minutes) or `php tools/sync.php`.
- Selects connections with `status = 'connected'`, skips one whose `sync_logs` row is
  `running`.
- Per connection: refresh the token if it expires in under 5 minutes; fetch; compare
  payload hash; upsert into `subscriptions` through `subscription_sources`; write counts.
- 401 after one refresh, or a revoked scope -> `needs_reauth`, notice to the user.
- 429 -> honour `Retry-After`, retry up to 3 times; 5xx -> retry twice with 2s/5s backoff;
  final failure writes a `failed` log row. No token in any log.
- Manual sync uses the same function, synchronously, for that user only.

---

## 6. Security architecture additions

| Risk | Control |
|---|---|
| Forged callback | single-use random `state` bound to the session user and expiry; `hash_equals` |
| Open redirect | callback URL is built by the app, not taken from input |
| Token theft from DB dump | sodium `secretbox` with a key kept in `config/config.php` only |
| Token leak in logs | only error codes and short messages are logged |
| Excess permission | narrow scopes (`gmail.readonly`, `Mail.Read`); read-only Stripe key |
| Password collection | never asked; OAuth pages only |
| Silent data overwrite | field-level source tracking; manual value wins; conflict notice |
| Email privacy | bodies not stored; unrelated messages filtered out by query and rules |
| Unauthorised sync trigger | sync page checks ownership and CSRF; CLI requires no web access |

---

## 7. New folder structure

```
integrations/   index.php  connect.php  callback.php  disconnect.php  sync.php
email/          index.php  connect.php  callback.php  disconnect.php  scan.php  review.php
includes/       integrations.php  oauth.php  crypto.php  email_detect.php  sync.php
sql/            schema.sql (updated), seed.sql (providers)
tools/          sync.php
```

---

## 8. Roadmap for the new scope (each step stops for your review)

| Step | Deliverable | Check |
|---|---|---|
| A | New schema, seeded provider registry, settings page shows connections — **not started** | 12 tables, 10 providers, Settings page 200, no errors |
| B | OAuth connect/callback/disconnect with encrypted tokens, Stripe test mode — **not started** | a test key connects, `Sync now` imports 2 rows, `Disconnect` deletes the token and keeps the rows |
| C | Email connect and scan (Gmail first, Outlook second), rules, review queue — **not started** | scan finds real receipts, confirm one, no duplicates |
| D | Sync engine CLI + Task Scheduler instructions + manual sync + logs + conflicts | run `tools/sync.php`, check log rows and no overwrite of manual edits |
| E | Tests for each failure case, update TESTING.md, docs and README | all checks pass or are listed as not run |

## 9. What you must provide for step B and C

- A free Stripe account in test mode (no real card, no approval).
  For step B as built: open Developers &rarr; API keys &rarr; Create restricted key, give
  **read** access to Subscriptions, Customers and Prices, and paste the `rk_test_...` key on
  the Connections page. The key is checked with `GET /v1/account` before it is stored, and a
  live key is refused. OAuth also works: set `STRIPE_CLIENT_ID` and `STRIPE_PLATFORM_SECRET`
  and the "Connect with Stripe" button appears. Stripe only allows `read_only` scopes for
  apps registered as extensions, so the OAuth path requests `read_write`; the key path gives
  a narrower permission and is the recommended one here.
  The redirect URI to register is `http://127.0.0.1:8000/integrations/callback.php?provider=stripe`.
- A Google Cloud project with the Gmail API enabled and OAuth consent in Testing mode,
  with your own Gmail address added as a test user. The app then works only for test
  users until Google verifies it. For Outlook: an app registration in Microsoft Entra.
