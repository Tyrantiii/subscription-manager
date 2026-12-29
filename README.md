# Subscription Management System

A web application that records recurring subscriptions, their renewals and their
payments, and reports what they cost. It does not move money.

Built with plain PHP 8, MySQL, HTML, CSS and a small amount of JavaScript.
No framework.

---

## 1. What it does

- Register, sign in, sign out. Each account sees only its own records.
- Add, edit, pause, cancel and delete subscriptions. Search and filter them.
- Record payments by hand. A repeated submit cannot create two payments.
- See reminders when a renewal is inside your reminder window.
- Read reports: monthly cost, yearly cost, spend per category, paid per month.
- Open the **Settings** centre with three sections: Account, System and Security.
- Change your name, username, email (with a 6-digit code to the new address) and
  password. A password change signs out every other device.
- Use light mode, dark mode, the system setting or an automatic day/night
  schedule. Choose from 49 themes in 12 groups, mark favourites, and pick a
  wallpaper with its own opacity, blur, brightness and saturation. Compact or
  comfortable density and reduced motion are saved with the account.
- Set time zone, date format and default billing period. Dates on every page
  follow the chosen format.
- Add a backup email and verify it. Turn on two-factor verification with an
  authenticator app (TOTP) or an email code. Ten recovery codes are shown once
  and stored only as hashes. See active sessions, end one or all others, and read
  recent security activity.
- The dashboard has two bar charts: monthly cost by category, and money paid in
  the last 6 months. Reports add a 3, 6, 12 or 24 month view for payments.
- Pick from 60 common services (Netflix, Spotify, YouTube, WhatsApp, Instagram,
  X (Twitter), Hulu, Showmax, Disney+, Roblox, Discord Nitro, Xbox Game Pass,
  EA Play, Ubisoft+, Nintendo Switch, ChatGPT Plus, Claude, Google Gemini, Canva,
  Freepik, Shutterstock, GitHub Copilot, Autodesk, Webflow, LinkedIn, Mega,
  Google Workspace, iCloud+, NordVPN, ExpressVPN, Proton VPN, Turbo VPN and more).
  The tile fills the name and the category, and the logo then shows in the lists,
  the payments and the details page. Thirteen categories cover the list,
  including Social, Gaming, AI & Innovation, Design & Creation and VPN & Security.
- Search the subscriptions page with a Search button, or use **Other only** to
  show just the subscriptions in the Other category.
- Show or hide each password field with the eye button on the sign-in, sign-up
  and password reset pages.
- Forgot your password? The link on the sign-in page sends a 6-digit code to the
  account email. After the code is accepted you choose a new password. Every old
  session ends, and the same message is shown for any email, so the page does not
  reveal which emails are registered.
- See subscriptions as cards with their logo, cost, cycle, status and next
  renewal. Three buttons switch between grid, compact grid and list, and the
  browser remembers the one you picked. Search filters the cards as you type.
- Each sidebar item has an icon that shows the current page.

---

## 2. Install on XAMPP

1. Copy this folder into the XAMPP web folder so the path is:

   ```
   C:\xampp\htdocs\subscription-manager
   ```

2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.

3. Open <http://localhost/phpmyadmin>.

4. Click **Import** on the server (not inside a database), choose `sql/schema.sql`, and run it.
   This creates the database `subscription_manager` and all its tables, including the
   settings and security tables.

   If the database already exists from an earlier version, import
   `sql/migrations/2026-12-settings-center.sql` instead. It adds the new columns and tables
   without touching your subscriptions or payments.

5. Import `sql/seed.sql` the same way. It adds the thirteen categories and the demo account.

6. Optional: add sample subscriptions and payments for the demo account. Open a command prompt:

   ```
   C:\xampp\php\php.exe C:\xampp\htdocs\subscription-manager\tools\seed_demo.php
   ```

7. Open <http://localhost/subscription-manager/>.

### Demo account

| Email | Password |
|---|---|
| `demo@example.com` | `Demo1234` |

Register your own account too. The demo data is only there for a quick demonstration.

### Database settings

If your MySQL does not use the default settings, edit `config/config.php`:

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'subscription_manager');
define('DB_USER', 'root');
define('DB_PASS', '');
```

`config/config.php` is the only file that holds credentials.

---

## 3. Publish on Vercel

Vercel cannot run a `.php` file by itself. Without extra setup it sends the
file to the browser as a download. This project includes the setup:

- `api/index.php` — one function that receives every page request and runs the
  real page. All pages, links and forms stay the same.
- `api/php.ini` — settings for that function.
- `vercel.json` — says which PHP version to use and sends page requests to the
  function. Files in `assets/` are still served directly, and the folders that
  hold code (`config/`, `includes/`, `sql/` and the others) cannot be read.

### 3.1 Database

The public site needs a MySQL database that it can reach over the internet.
Your local `localhost` database cannot be used, because Vercel is not on your
computer.

1. Create a free MySQL database at a host of your choice, for example
   TiDB Cloud Serverless, Aiven or db4free.net.
2. Open its SQL console and run `sql/schema.sql`, then `sql/seed.sql`.
3. Write down the host, port, database name, user and password it gives you.

### 3.2 Settings

In the Vercel project open **Settings → Environment Variables** and add:

| Name | Value |
|---|---|
| `DB_HOST` | the host from your database host |
| `DB_PORT` | the port, usually `3306` or `4000` |
| `DB_NAME` | the database name |
| `DB_USER` | the database user |
| `DB_PASS` | the database password |
| `DB_SSL_CA` | optional: path to the host's certificate, if it asks for one |

Then redeploy. `config/config.php` reads these values. It keeps the XAMPP
defaults as a fallback, so your local copy still works with no edit.

### 3.3 What changes on Vercel

- Error display is off (`APP_DEBUG` defaults to off there).
- Session data is stored in the `sessions` table, because the function disk is
  not shared. Local XAMPP still uses session files.

---

## 4. Folder structure

```
subscription-manager/
├── api/index.php                entry point for Vercel (runs the real page)
├── api/php.ini                  settings for the Vercel function
├── vercel.json                  Vercel build and routing rules
├── config/config.php            database settings, app constants
├── includes/                    shared code, one file per job
│   ├── bootstrap.php            first file every page loads
│   ├── db.php                   the single PDO connection
│   ├── auth.php                 accounts and sessions
│   ├── csrf.php                 form tokens
│   ├── validation.php           server-side input checks
│   ├── helpers.php              escaping, money, renewal dates
│   ├── subscriptions.php        subscription queries
│   ├── payments.php             payment queries and duplicate guard
│   ├── notifications.php        reminder queries
│   └── reports.php              report figures
├── templates/                   page frame, form, messages
├── assets/                      css, js, local Bootstrap
├── sql/                         schema.sql, seed.sql
├── tools/seed_demo.php          sample data (command line only)
├── docs/                        plan, design, testing record
├── subscriptions/  payments/  notifications/  reports/
└── index.php login.php register.php logout.php dashboard.php settings.php
```

How a page works, in order:

1. `require includes/bootstrap.php` sets the time zone, opens the database
   connection and starts the session.
2. `require_login()` stops anyone who is not signed in.
3. The page validates input, checks that the row belongs to this user, and runs
   one of the functions in `includes/`.
4. After a form is saved, the page redirects. A refresh cannot submit it twice.

---

## 5. Security in this project

| Protection | Where |
|---|---|
| Prepared statements | every query, `includes/*.php` |
| Password hashing | `password_hash()` in `includes/auth.php` |
| CSRF tokens on every form | `includes/csrf.php` |
| Output escaping | `e()` in `includes/helpers.php` |
| Owner check on every record | `WHERE user_id = ?` in every user query |
| Session hardening | httponly, samesite, new id after sign in, idle timeout |
| Duplicate payment guard | unique `dedupe_key` in the payments table |
| Delete protection | `ON DELETE RESTRICT` from payments to subscriptions |

---

## 6. Known limitations

These are deliberate. Each one is small enough to explain and to defend.

1. **Reminders appear while you use the application.** They are created by a
   query when a page loads. There is no scheduled task and no reminder email.
2. **No mail service is configured in this project.** Email codes for an email
   change, a backup email or email two-factor are written to
   `storage/mail.log` while `APP_DEBUG` is on. Set `MAIL_ENABLED=1` and
   configure PHP `mail()` (or replace `send_system_email()`) to deliver them.
3. **One currency is reported at a time.** Each subscription stores its own
   currency, and reports never add different currencies together.
4. **Categories are fixed.** Thirteen seeded categories, not editable. This keeps
   category reports comparable between users.
5. **A subscription with payments cannot be deleted.** Set it to cancelled
   instead, so the payment history stays true.
6. **Login throttling is per session, not per IP address.** A new browser gets a
   new counter.
7. **Password reset codes need a mail service to leave the server.** The reset
   flow is built, but with `MAIL_ENABLED` off the code goes to
   `storage/mail.log` (development mode), like the other codes. A reset also
   ends every signed-in session of that account.
8. **SMS is not offered.** No SMS provider is configured, so the app cannot send
   or verify SMS codes. A saved phone number stays marked "Not verified".
9. **No wallpaper upload.** The app ships 10 built-in wallpaper gradients. An
   uploaded image is not supported.
10. **The interface is English only.** There is no language selector, because no
    translation files exist yet.
11. **Payments are entered by hand.** Nothing is imported from a bank.
12. **Subscriptions are entered by hand.** There is no provider connection or email scan.

---

## 7. Development record

- `docs/PLAN.md` — requirements, decisions and phase status.
- `docs/DESIGN.md` — ER diagram, tables, architecture, calculation rules.
- `docs/TESTING.md` — what was tested and what the result was.
