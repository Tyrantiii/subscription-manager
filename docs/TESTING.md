# Testing record

All results below were observed on this machine. Nothing here is estimated.

## 1. Environment

| Item | Value |
|---|---|
| Operating system | Windows, 64-bit |
| PHP | 8.2.37 (CLI and built-in web server) |
| Database | MariaDB 11.4.14, port 3306 |
| Browser | Chromium, for the visual checks below |
| Server | `php -S 127.0.0.1:8000` (XAMPP Apache not used for these runs) |

## 2. How the tests were run

Three kinds of check:

1. **HTTP checks** with `curl`. Each one sends a real request with a cookie jar
   and reads the status code or the page text. This covers sessions, CSRF,
   ownership and the save flow.
2. **Database checks** with the `mariadb` client before and after a request.
   A test only passes when the row count or the status changed as expected.
3. **Pure function checks** in PHP for renewal dates and money.

The HTTP and database checks used temporary shell scripts that were deleted
after the run. They are not part of the application. Each script called the
same pages a browser calls.

## 3. Results

### 3.1 Access control and sessions (26 checks, all pass)

| Check | Result |
|---|---|
| `/` redirects an anonymous visitor to sign in | pass |
| `dashboard.php` and `subscriptions/index.php` refuse an anonymous visitor | pass |
| Sign-in page loads | pass |
| Wrong password shows "Email or password is not correct." | pass |
| A POST without a CSRF token gets 419 and saves nothing | pass |
| A correct sign-in redirects to the dashboard | pass |
| All eight pages load for a signed-in user | pass |
| Signing out closes the dashboard again | pass |

### 3.2 Data isolation (4 checks, all pass)

A second account was registered during the test.

| Check | Result |
|---|---|
| The second user cannot open another user's subscription by id | pass |
| The second user cannot open its edit form | pass |
| The second user's list does not contain the other user's records | pass |
| Posting another user's subscription id to `action.php` changes nothing | pass |

### 3.3 Payments and duplicate protection (6 checks, all pass)

| Check | Result |
|---|---|
| A form carries a 64-character one-time key | pass |
| The first submit saves one payment | pass |
| The same form submitted a second time saves nothing | pass |
| A forged key saves nothing | pass |
| A fresh form with the same amount and reference is accepted | pass |
| "Move renewal forward" advanced the date exactly one cycle | pass |

### 3.4 Delete and status rules (4 checks, all pass)

| Check | Result |
|---|---|
| Deleting a subscription that has payments is refused | pass |
| Deleting a subscription without payments works | pass |
| Pause sets the status to paused | pass |
| Activate sets the status to active | pass |

### 3.5 Reminders (2 checks, all pass)

| Check | Result |
|---|---|
| Five page loads do not increase the notice count | pass |
| No duplicate notice exists for the same subscription and due date | pass |

A new notice did appear once during the run, for a test subscription whose
renewal date was in the past. That is the intended behaviour, not a duplicate.

### 3.6 Forms and validation (5 checks, all pass)

| Check | Result |
|---|---|
| Empty and invalid subscription fields are marked, nothing is saved | pass |
| Invalid settings (2-letter currency, 99 days) are refused | pass |
| Valid settings are saved | pass |
| A duplicate email is refused | pass |
| The duplicate attempt created no account | pass |

### 3.7 Renewal date and money functions (19 checks, all pass)

| Case | Expected | Result |
|---|---|---|
| 31 Jan + 1 month | 2026-02-28 | pass |
| 31 Jan + 2 months | 2026-03-31 | pass |
| 31 Jan + 13 months over a leap year | 2028-02-29 | pass |
| 29 Feb + 12 months | 2029-02-28 | pass |
| 31 Jan, 4 monthly cycles (drift check) | 2026-05-31 | pass |
| 31 Jan, next date after 28 Feb | 2026-03-31 | pass |
| Weekly, quarterly, yearly, custom intervals | as expected | pass |
| Money added as cents | 10048 cents = 100.48 | pass |
| Monthly equivalent: weekly, quarterly, yearly, custom | as expected | pass |

### 3.8 Report figures (checked against SQL by hand)

Demo account after seeding:

| Figure | Computed by hand | Shown by the app |
|---|---|---|
| Active subscriptions | 5 | 5 |
| Monthly cost (USD) | 15.49 + 9.99 + 45.00 + 30.00 + 69.99 ÷ 12 = 106.31 | USD 106.31 |
| Yearly cost (USD) | 106.31 × 12 = 1275.72 | USD 1,275.72 |
| Internet category | 45.00 | USD 45.00 |
| Software category | 5.83 | USD 5.83 |

### 3.9 Custom billing interval and database constraints (3 checks run, all pass)

| Check | Result |
|---|---|
| A custom cycle with 45 days saves as `custom / 45` | pass |
| A custom cycle with no days shows "Enter the number of days" and saves nothing | pass |
| A direct INSERT with `custom` and no days is refused by `chk_subscriptions_custom_days` | pass |
| A direct INSERT with a negative cost is refused by `chk_subscriptions_cost` | not run (same pattern, not repeated) |

## 4. Visual checks in Chromium

Opened at 1280px wide and at 430px wide. No console errors, and every
stylesheet, script and page returned 200.

| Check | Result |
|---|---|
| Sign-in form and dashboard layout | as designed |
| Report bar charts draw | failed at first, fixed, then pass |
| Subscription list, search field and filters | as designed |
| Payment form fields and the renewal checkbox | as designed |
| Sidebar collapses at 430px and the Menu button opens it | pass |
| No horizontal page scroll at 430px | failed at first, fixed, then pass |
| Settings page at 1280px | as designed |
| Settings page at 390px | as designed |

### 4.1 Light and dark mode

Checked in Chromium at 1440px and 390px. The theme button sits in the top bar of
every signed-in page, and at the top of the sign-in and register card.

| Check | Result |
|---|---|
| A first visit follows the operating system setting | pass |
| Button moves system, light, dark, then system again | pass |
| Button text shows the current choice | pass |
| The choice survives a page change and a reload | pass |
| A saved system choice follows the operating system again | pass |
| Dashboard, Settings, Reports, Add subscription and Sign in in dark | all readable, no console errors, all requests 200 |
| Disabled email field in dark | failed at first (white box), fixed, then pass |
| Text and background stay readable at 390px | pass, no sideways page scroll |

## 5. What was not tested

Say this plainly in the defence.

1. **Apache through XAMPP.** All runs used the PHP built-in server. The app
   reads its own folder name from the request, so it should work from
   `htdocs/subscription-manager`, but that exact setup was not run here.
2. **A physical phone or tablet.** The narrow layout was checked in the
   browser at 430px, not on a real device.
3. **Two requests at the same moment.** The duplicate guard is a unique index,
   which is safe under concurrency, but no parallel load test was run.
4. **Email and SMS.** Not implemented, not tested, and not claimed.
5. **Provider connections and email scan.** These parts are not in the first phase.
   There is no Stripe, Gmail or other provider code in the application.
6. **Old browsers.** Not tested and not supported.

## 6. Bugs found and fixed during testing

| Problem | Cause | Fix |
|---|---|---|
| A refused POST returned 302 instead of 419 | `header('Location')` replaces the status code | `verify_csrf()` now prints a short page with 419 and a way back |
| Report chart bars were invisible | the bars were inline spans, so width and height had no effect | `.chart-bar` and `.chart-track` are now block elements |
| At 430px the whole page scrolled sideways | a grid column could not shrink below the width of its table | grid columns now use `minmax(0, 1fr)`, so the table scrolls in its own box |
| A notice appeared on the second page load of a test | a test subscription had a renewal date in the past, so its reminder was correctly created | Not a bug. The test now counts notices from the second load onward |
| A test could not read the new subscription's id | the test reused a CSRF token from a different session | test fixed to fetch its own token |

## 7. Hosting on Vercel

Vercel does not run PHP. Before this change, the deployment returned
`index.php` as a download with the content type `application/x-httpd-php`,
which also showed the source code.

The fix has three parts: `api/index.php` receives every page request and runs
the real page, `vercel.json` sends the requests there, and `vercel-php`
runs PHP 8.5 inside a function. The pages, links and forms did not change.

Checked on this computer with `php -S 127.0.0.1:8081 -t . api/index.php`,
which uses the same entry file as Vercel.

| Check | Result |
|---|---|
| `/` sends a visitor to `login.php` | pass, 302 |
| `/login.php` shows the sign-in page | pass, 200 |
| Signed-out `/dashboard.php` and `/subscriptions/index.php` go to sign-in | pass, 302 |
| Sign-in with the demo account opens the dashboard | pass, 302 then 200 |
| CSS and JavaScript under `/assets/` are served | pass, `text/css` and `application/javascript` |
| `config/config.php`, `includes/auth.php`, `sql/schema.sql`, `tools/seed_demo.php` | pass, 404 each, no source shown |
| `/api/index.php` asked for directly | pass, 404 |
| A page that does not exist | pass, 404 with a short page |
| Session kept in the `sessions` table, read by a second server process | pass, dashboard 200 on both |
| Session kept in files, as on XAMPP | pass, sign-in and dashboard 200 |
| Theme button still present on the dashboard | pass, `System theme` |

Not tested: the real Vercel build. This computer has no access to the Vercel
account, so the live deployment was checked only after you redeploy.

## 8. Service logos and sidebar icons

Logos are 33 local SVG files in `assets/brands/` (Simple Icons, plus the
Microsoft, Adobe, Slack and Amazon marks from the gilbarbara/logos set and
Wikimedia). Nothing is loaded from another website at run time.

The logo is found from the saved service name, so no table changed. A name the
app does not know shows the first letter on a tinted tile.

Checked in Chromium at 1440px and 390px.

| Check | Result |
|---|---|
| Every sidebar item shows an icon, and the current page is marked | pass, 7 icons, `aria-current` on the active link |
| Logos show in the dashboard tables, the subscription list, payments and one subscription page | pass |
| The add form shows 33 service tiles with logos | pass, 3 columns at 390px, no sideways scroll |
| A tile fills the service name and the category | pass, Netflix set category "Streaming" |
| Typing "Spotify Family" shows the Spotify logo beside the field | pass |
| Typing anything else shows a letter tile | pass |
| The subscription search filters rows while typing | pass, "net" showed 2 of 5 rows |
| A new subscription saved through the form keeps its logo | pass, Netflix row created and then deleted |
| Light and dark mode with logos and icons | both checked, logos stay readable on the light tile |

Bug found during this work: a browser check that stopped a submit (an empty
required field) left the "form already sending" flag set, so the next click on
Save did nothing. `assets/js/app.js` now clears that flag on `input` and on
`invalid`.

Not tested: a real phone, and Safari or Firefox.

## 9. Subscriptions page: cards and three views

The table became a card for each subscription. The same markup draws all
three layouts, so a filter, a page link and a card link work in every view.

Checked at 1440px and 390px with the demo account.

| Check | Result |
|---|---|
| Five subscriptions show as five cards, each with logo, name, category, cost, cycle, next renewal, status, View and Edit | pass |
| Grid view at 1440px | pass, 4 columns, card 266x228 |
| Compact grid at 1440px | pass, 5 columns, card 215x176, padding 10px |
| List view at 1440px | pass, one row per subscription, 5 columns, the small field labels hidden |
| The button for the current view is marked | pass, `aria-pressed` on one button |
| The chosen view survives a reload | pass, compact stayed compact, and is saved as `sms-subs-view` |
| Status filter | pass, `status=active` returned 5, `status=cancelled` returned 0 |
| Category filter | pass, `category_id=1` returned 1 card |
| Server search | pass, `q=spot` returned 1 card |
| Paging | pass with 11 test rows, page 1 showed 10 and "Page 1 of 2", page 2 showed the last card |
| Live filter on cards | pass, "spot" hid 4 of 5, note said "1 of 5 shown" |
| Live filter with no match | pass, all five hidden and the "No match on this page" panel appeared |
| Card link opens the subscription | pass, View opened `view.php?id=4` |
| Mobile at 390px, list view | pass, cards 318px wide, labels shown, view buttons 32px icon-only, no sideways scroll |
| Dark mode | pass, card `#1B212A`, border `#272E38`, active view button readable |

The test rows added for paging were deleted after the check.

---

## 10. Settings centre (account, system, security)

Run on the same local PHP server and MariaDB. Test users were created with SQL,
driven through real HTTP requests with cookie jars, then deleted. No demo data
was changed (the date-format check restored its value afterwards).

### 10.1 Account, email, backup email, phone, sessions (20 checks, all pass)

| Check | Result |
|---|---|
| Sign in and open the dashboard | pass |
| Profile saves name, currency and reminder window | pass, row `Full Test Two / EUR / 10` |
| Invalid new email is refused | pass |
| Email change creates a code, email stays the same until the code is accepted | pass |
| Pending email panel and code form appear | pass |
| Correct code updates `users.email` and shows a success message | pass |
| Backup email is verified by its code | pass |
| Short phone number is refused; a valid one saves as `+255712345678` | pass, marked "Not verified" |
| Page states that no SMS provider is configured | pass |
| Top-bar theme button saves the next mode | pass, `system → auto` |
| Second browser session signs in | pass |
| "Log out other devices" ends the other session | pass, that session's next request went to `login.php?ended=1` |
| The current session stays signed in | pass |
| Reports 3-month option | pass, a GET link, so the period is shareable |

### 10.2 Appearance and favourites (12 checks, all pass)

| Check | Result |
|---|---|
| Appearance saves mode, theme, wallpaper, four sliders, density and reduced motion | pass, row `dark / amoled / midnight-blue / 48 / compact / 1` |
| Two favourite themes are saved | pass, two rows |
| Saved palette and wallpaper reach the next page | pass |
| Username saves and appears in the top bar | pass, `@focus_user` |
| Duplicate username is refused | pass, "That username is already taken." |
| TOTP setup shows a key and an `otpauth://` link | pass |
| Correct TOTP code turns 2FA on | pass, `twofa_enabled = 1`, method `totp` |
| Ten recovery codes are shown once and stored hashed | pass |
| Wrong second factor is refused | pass |
| Correct second factor reaches the dashboard | pass |
| The 2FA sign-in appears in security activity | pass |
| The current session is listed as "This device" | pass |

### 10.3 Two-factor methods (4 checks, all pass)

| Check | Result |
|---|---|
| Email 2FA creates a code and the page sends it | pass, code in `storage/mail.log` |
| Email 2FA code signs in | pass |
| A recovery code signs in when TOTP is on | pass |
| A used recovery code is consumed | pass, 9 of 10 left |

### 10.4 Visual and layout checks in Chromium (1360 × 950 and 390 × 900)

| Check | Result |
|---|---|
| Settings shell, sidebar and panels at 1360px | pass, content 1065px, nav 210px, no sideways scroll |
| Theme library and wallpapers | pass, 49 theme cards, 11 wallpaper cards |
| Dark tokens on the settings page | pass, body `#0E1116`, panel `#161B22` |
| Clicking a theme card changes the page at once | pass, `data-theme-name` became `ocean`, panel turned white |
| Clicking a wallpaper marks it selected and shows the layer | pass, `--wp-opacity: 0.35`, translucent panel |
| Password Show/Hide buttons | pass, `password → text → password`, label changed |
| Security tab panels and session table | pass, six panels, two sessions, SMS limit text present |
| Mobile at 390px | pass, one column, tabs in a row, two theme columns, no sideways scroll |
| Dashboard charts | pass, 11 chart rows, bar widths 323, 216, 110, 71, 42 px from real sums |
| Date format `d/m/Y` across pages | pass, 17 dates changed to `27/12/2026` style, then restored |

### 10.5 What was not tested

- **Real email delivery.** No mail service is configured. The code path writes to
  `storage/mail.log`; `mail()` with `MAIL_ENABLED=1` was not exercised.
- **A real authenticator app.** TOTP codes were checked against the same PHP
  implementation that generates them, not against Google Authenticator or Authy.
- **Wallpaper upload and language choice.** Neither is built.
- **Multiple devices with different browsers.** Sessions were tested with two
  cookie jars on the same machine, not with real separate devices.

---

## 11. Password reset, password eye buttons and the wider service list

### 11.1 Forgot password (10 checks, all pass)

| Check | Result |
|---|---|
| A signed-in session exists before the reset | pass, dashboard showed the test user |
| Reset request creates a code and shows step two | pass, code in `storage/mail.log` |
| Wrong code is refused | pass, "That code is not correct or has expired." |
| Correct code changes the password | pass, login page showed "Your password was changed." |
| New password hash is stored | pass, `password_verify()` returned true |
| All old sessions end | pass, zero active rows; the old cookie got `login.php` |
| Old password no longer works | pass |
| New password signs in | pass |
| Unknown email gets the same message | pass, "If that email is registered…" |
| No code is made for an unknown email | pass, `storage/mail.log` stayed empty |

### 11.2 Service list and categories (7 checks, all pass)

| Check | Result |
|---|---|
| All 60 catalogue logos exist in `assets/brands/` | pass, 0 missing |
| Categories in the database | pass, 13 rows (the original 8 plus Social, Gaming, AI & Innovation, Design & Creation, VPN & Security) |
| New apps appear in the picker | pass, WhatsApp, Disney+, Google Gemini, NordVPN, Turbo VPN and the rest are tiles |
| New categories appear in the form select | pass, all 13 plus "Choose a category" |
| Search button on the subscriptions page | pass, a Search button sits beside the field |
| "Other only" option | pass, link present and marked active with `?category_id=8` |
| Category filter still works | pass, the Other filter returned the empty state for this demo account |

### 11.3 Password eye buttons in Chromium

| Check | Result |
|---|---|
| Sign-in page | pass, `password → text`, eye-off mark shown, `aria-pressed="true"`, then back |
| Sign-up page | pass, both password fields toggle on their own |
| Forgot-password page | pass, eye button on the new password and confirm fields |
| Forgot password link | pass, visible under the sign-in password field |

### 11.4 What was not tested

- Real email delivery of the reset code. With `MAIL_ENABLED` off the code goes to
  `storage/mail.log`, and the test read it there.
- Reset for an account with two-factor on. The reset itself is independent of 2FA,
  but that combination was not run.
