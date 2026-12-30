# School student attendance — Security hardening tracker

**System:** `student-attendance` · **Tier:** App · ASVS L1 · **Repo:** `daslsoc/student-attendance` · **URL:** https://student-attendance.slbvc.org
**Created:** 2026-12-30 from `estate/templates/laravel-hardening.md` (template v1)
**Last reviewed:** 2026-12-30 (fixes on branch security/ops-12-hardening)

This is the app's hardening tracker. It has three parts:

1. **Baseline controls.** These are the same for every app in the estate. Their status lives in
   `estate/security/SCORECARD.md` and is checked nightly or recorded in `estate/security/manual.toml`.
   Don't delete them. If one doesn't apply, record it as `na` with a reason in `manual.toml`.
2. **Common Laravel items.** These come from the template and are tracked here. Delete any that
   don't apply (and say why under *Decisions*). Add evidence and dates as you go.
3. **Project-specific items.** Add your own with IDs `P-01`, `P-02` and so on.

Severity: 🔴 critical · 🟠 high · 🟡 medium · 🔵 low. Status: ❓ not reviewed · ❌ open ·
🟡 partial · ✅ done (date + commit) · ➖ not applicable (say why).
`L2` items are required for apps holding sensitive personal data (tier `app-l2`) and recommended otherwise.

**Generic guidance:** `best-practice/software-development/web-development/php-laravel-mysql-security.md`
(the *Guide* refs below point at its sections).

---

## 1. Baseline controls (status → scorecard)

Snapshot taken 2026-12-30. The scorecard is authoritative; re-run `estate/bin/scorecard.py --only student-attendance`.

| Control | Status | Note |
|---|---|---|
| **GH-01** Dependabot alerts enabled | ✅ |  |
| **GH-02** Dependabot security updates enabled | ✅ |  |
| **GH-03** Secret scanning + push protection (public repos; private needs paid GHAS) | ✅ |  |
| **GH-04** Merged branches auto-deleted | ✅ |  |
| **GH-05** Owner account/org requires 2FA | ✅ | org-enforced |
| **GH-06** No secrets in git history (gitleaks) | ✅ | scanned 2026-12-27 |
| **GH-07** No .env or private key files tracked | ✅ |  |
| **SC-01** CI runs tests on every pull request | ✅ | tests.yml |
| **SC-02** Dependency audit in CI (composer/npm/pip audit) | ✅ |  |
| **SC-03** dependabot.yml covers every ecosystem + github-actions | ✅ |  |
| **SC-04** Dependabot PRs auto-merge only when CI passes | ✅ |  |
| **SC-05** Dependabot cooldown (don't auto-merge day-0 releases) | ✅ |  |
| **SC-06** Lockfiles committed | ✅ |  |
| **SC-07** CI green on the default branch | ✅ | Tests: success 2026-12-29 |
| **SC-08** Scanned by local SonarQube | ✅ |  |
| **SC-09** No front-end libraries from CDNs in views (Dependabot can't see them); floating versions fail | 🟡 | 3 views use pinned CDN libraries, e.g. resources/views/dashboard/edit.blade.php |
| **NET-01** HTTP redirects to HTTPS | ✅ | 301 → https |
| **NET-02** HSTS header | ✅ | max-age=31536000 |
| **NET-03** Security headers (nosniff, frame-ancestors/X-Frame-Options, Referrer-Policy) | ✅ |  |
| **NET-04** Content-Security-Policy enforced (report-only = partial) | ❌ | missing |
| **NET-05** No debug pages or version leaks (X-Powered-By, Whoops, stack traces) | ✅ |  |
| **NET-06** Uptime-probed by the monitoring platform | ✅ |  |
| **NET-07** Backed up nightly (local + NAS) and last run OK | ✅ |  |
| **APP-01** Supported framework + runtime (Laravel 13, PHP ≥ 8.3) | ✅ | Laravel 13.49, PHP ^8.4 |
| **APP-02** Session cookies Secure + HttpOnly + SameSite | ✅ |  |
| **APP-03** Login / auth endpoints rate-limited | ✅ | routes/web.php |
| **APP-04** Mass assignment guarded (no `$guarded = []`) | ✅ |  |
| **APP-05** Access control: every route behind auth + policy/gate or scoped query | ❓ |  |
| **APP-06** MFA for admin accounts (every Laravel app; all users at L2) | ❌ | no MFA (magic-link login: protects teachers' email instead) (2026-10-05) |
| **APP-07** Audit log: failed logins + admin/role changes, shipped to Loki | ❓ |  |
| **APP-09** Production .env verified (APP_ENV=production, APP_DEBUG=false, LOG_LEVEL ≥ warning) | 🟡 | external scan clean; APP_DEBUG=false not confirmed on server (2026-10-10) |
| **APP-10** Hardening tracker in the repo, reviewed in the last 6 months | ❌ | no docs/security-hardening.md |

Project notes on baseline controls (how this app meets them, or why it doesn't):

- **APP-05 (access control).** Route groups in routes/web.php:
  - Public: `GET /login`, `POST /login` (throttle 5/min per IP), `GET /login/{token}` (no throttle, random token), `GET /` (redirects).
  - Signed-in group, `EnsureTeacherAuthenticated` (session flag + expiry + account still active, checked in the database each request, `EnsureTeacherAuthenticated.php:26-32`): attendance, book distribution, summary, details, report, edit grid, registration sync, help.
  - Each of those names a permission atom with `can:...` (`config/permissions.php`; one Gate per atom in `AuthServiceProvider.php`). `/help` has no atom on purpose.
  - Admin: `/admin/users*` behind `can:manage_users`, `/admin/roles*` behind `can:manage_roles`, `/admin/audit` behind `can:view_audit_log`.
  - No API routes. There is no Laravel Auth user (`Auth::user()` is always null), so policies are not used; atoms are the control.
  - Teachers are not limited to their own classes. Anyone with `mark_attendance` can open any class roster (by design, see Decisions).
- **APP-07 (audit log).** `activity_log_entries` table (append-only, no edit or delete path, `ActivityLogController.php`) records admin actions only: user created / updated / deactivated / reactivated / role changed (UserAdminController.php), role created / updated / deleted (RoleController.php). The page shows admin actions only. NOT audited: successful sign-ins (only a `Log::info('Teacher logged in')` line in laravel.log, AuthController.php:93), failed or unknown-email sign-ins (nothing logged), throttle hits, sync runs (log file only), attendance edits (model hooks write `info` lines to laravel.log, Attendance.php:21-27). Nothing is shipped to Loki from the repo; laravel.log sits on the DreamHost server. Status: partial. See P-09.
- **APP-08 (personal data at rest, tier L1).** Held: student first and last name and student number (`students`), class and subject enrolments, attendance dates and book handout per student, teacher name, email, role and magic-link token (`users`), audit entries with teacher names and emails. No dates of birth, medical details, addresses or parents' details are synced: the registration API sends only `student_number`, names and two class names (RegistrationClient.php docblock; RegistrationSyncService.php upsert). Encryption: no `encrypted` casts and `SESSION_ENCRYPT=false`; the database is plain MySQL on the shared host. For L1 this is acceptable. Backups are covered by NET-07. The login token is stored in plain text (P-03).
- **APP-09 (production .env, read-only check 2026-12-30).** `APP_ENV=production` ✅, `APP_DEBUG=false` ✅, `SESSION_SECURE_COOKIE=true` ✅, `SESSION_LIFETIME=120`, `QUEUE_CONNECTION=sync`. Findings: `LOG_LEVEL=debug` (control wants warning or higher; also the audit lines are `info`, so move them first, see T-A09-1), `APP_URL=http://...` (needs https, T-A02-3), `SESSION_ENCRYPT=false` (T-A04-2). See P-10. Cookies live: secure, httponly, samesite=lax.
- **NET-04 (CSP).** None yet: `SecurityHeaders.php` deliberately sends no CSP (comment at :11-14) and the live response has none. Other headers there: nosniff, X-Frame-Options DENY, Referrer-Policy, X-Permitted-Cross-Domain-Policies, HSTS over https. No Permissions-Policy. Blockers for an enforced CSP: jQuery from `code.jquery.com` (layouts/app.blade.php:113), DataTables from `cdn.datatables.net`, and inline `<script>` blocks (dashboard/edit.blade.php:118, dashboard/report.blade.php:71). OPS-17 starts with report-only.
- **APP-06 (MFA).** In progress, not live: branch `feat/admin-two-factor` (commit `39b60e9`, "OPS-11: two-factor sign-in after the emailed link, for every teacher", PR #62, unmerged). Not reviewed here.

---

## 2. Common Laravel items

### A01 Broken access control

#### T-A01-1 🟠 Route-model binding is scoped to the owner or tenant (no IDOR)
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: no per-user records exist, so there is no owner to scope to. Only the admin routes bind models (`/admin/users/{user}`, `/admin/roles/{role}`, routes/web.php:56-76) and both sit behind `can:manage_users` / `can:manage_roles`. Every other route reads `subject_id`/`class_id` from the query and uses bound `where()`. Every signed-in route names a permission atom (routes/web.php:25-85). All teachers can see every class roster by design (see Decisions). `tests/Feature/UserAdminTest.php` and `RoleAdminTest.php` exist; I did not run them.
- **Why:** `/things/{thing}` resolves any ID. Without a policy or scoped binding, users can read or edit other users' records by changing the number.
- **Check:** every resource route has `->can()`, `$this->authorize()`, or `scopeBindings()`; feature test with a second user gets 403/404.
- **Fix:** policies + `Route::scopeBindings()`; one cross-user feature test per resource.
- **Refs:** A01:2025 · ASVS V8.2 · Guide 3.1–3.3

#### T-A01-2 🟠 Users can't escalate their own role, and role changes take effect immediately
- **Status:** 🟡 · **Evidence:** partial. Good: `role_id`, `deactivated_at`, `permission_list` are not in `$fillable` (User.php:31-37, Role.php:29). Role changes take effect on the next request because `CurrentTeacher::get()` reads the database each time (CurrentTeacher.php:22-31). Roles audited (UserAdminController.php:138-146). Gap: an admin can edit their own role (UserAdminController.php:93-110 only blocks the last admin, :104) and a `manage_roles` holder can tick extra atoms on their own role (RoleController.php:70-95). Grep for a self-edit check found none.
- **Why:** role editors often let an admin grant themselves more, and cached permissions survive in live sessions.
- **Check:** role/permission fields are absent from `$fillable` of `User`; role-change endpoint forbids editing self; sessions are invalidated on change.
- **Fix:** separate gated endpoint for role changes; `AuthenticateSession` + bump a session version on change.
- **Refs:** A01:2025 · ASVS V8.3

#### T-A01-3 🟡 Sensitive actions require password re-confirmation `L2`
- **Status:** ➖ · **Evidence:** no passwords, so `password.confirm` has no meaning. Sensitive actions (users, roles) need a live session and the right atom. Re-confirming through a fresh magic link is not built. Revisit with PR #62 (two-factor).
- **Why:** a hijacked or unattended session shouldn't be able to change email, password, MFA, or delete data.
- **Fix:** `password.confirm` middleware on those routes.
- **Refs:** A01:2025 · ASVS V6.2

#### T-A01-4 🟡 Downloads, exports and magic links use signed, expiring URLs
- **Status:** 🟡 · **Evidence:** partial. The login link is a random 32-character token, not a Laravel signed URL (AuthController.php:47, 54). It expires after 4 hours (`config/custom.php:8`, `.env.example:97`). It is NOT single-use: the token stays in `users.login_token` after sign-in and is re-sent while valid (AuthController.php:41-46, no clearing at :70-96). Documented as follow-up 1 in docs/security.md. Token is stored in plain text. No downloads or exports exist: `git grep -nE "fputcsv|download|streamDownload|Storage::" app routes` found only `DbConvertTimestamps` writing a marker file. See P-03.
- **Why:** guessable download URLs leak documents; non-expiring magic links are permanent passwords.
- **Fix:** `URL::temporarySignedRoute()` + `signed` middleware; single-use tokens for login links.
- **Refs:** A01:2025 · ASVS V8

### A02 Security misconfiguration

#### T-A02-1 🟠 TrustProxies lists only the real proxy/CDN
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: no `trustProxies` call anywhere: `git grep -n "trustProxies|TrustProxies" -- app bootstrap config` found nothing, and bootstrap/app.php:10-18 only appends `SecurityHeaders`. Laravel 13 trusts no proxy by default, so `X-Forwarded-*` is ignored. DreamHost serves TLS directly (HSTS is sent, so `isSecure()` is true). If a proxy or CDN is added later, set `trustProxies(at: [...])` then.
- **Why:** trusting every proxy (`*`/`null`) lets clients spoof `X-Forwarded-For` (rate-limit bypass, fake IPs in audit logs) and `X-Forwarded-Proto`.
- **Fix:** `trustProxies(at: [...])` in `bootstrap/app.php` with the actual Caddy/CDN ranges.
- **Refs:** A02:2025 · ASVS V13

#### T-A02-2 🟠 CORS limited to known origins
- **Status:** ➖ · **Evidence:** no API routes and no `config/cors.php` (`ls config`). routes/web.php is the only route file apart from console.php (bootstrap/app.php:10-14). Laravel's default CORS only covers `api/*`.
- **Why:** `allowed_origins: ['*']` on authenticated APIs lets any site script them.
- **Fix:** explicit origins in `config/cors.php`; no `supports_credentials` with wildcards.
- **Refs:** A02:2025 · ASVS V3.4

#### T-A02-3 🟡 HTTPS forced in the app, not just at the edge
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: `URL::forceScheme('https')` in production (AppServiceProvider). · **Evidence (before the fix):** partial. `git grep -n "forceScheme|forceHttps" -- app bootstrap` found nothing, and live `APP_URL=http://student-attendance.slbvc.org`. Today the login link comes from `route('login.token')` (AuthController.php:54), which uses the scheme of the request, so it is https when the teacher uses https and NET-01 redirects http. It would come out as http in any console or queued context. The 301 to https hides this. Fix: set `APP_URL` to https on the server and add `URL::forceScheme('https')` when production in AppServiceProvider.php:21.
- **Why:** generated URLs (emails, redirects, signed links) come out as `http://` behind a TLS-terminating proxy.
- **Fix:** `URL::forceScheme('https')` when `app()->isProduction()`.
- **Refs:** A04:2025 · ASVS V12 · Guide 7

#### T-A02-4 🟡 Dev tools absent or locked down in production
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: dev tools are `require-dev` only: `filp/whoops`, `laravel/dusk`, `laravel/pail`, `laravel/sail` (composer.lock `packages-dev`). No Telescope, Debugbar, Horizon. Deploy doc says `composer install --no-dev` (docs/deployment.md:48). Live `APP_DEBUG=false`. I could not see the server's `vendor/`, so confirm no dev packages were uploaded (Dusk registers `/_dusk` routes only when installed).
- **Why:** Telescope, Debugbar, Ignition, Horizon or `/phpinfo` expose requests, queries and secrets.
- **Check:** `composer show --no-dev` doesn't list them, or their gates deny non-admins.
- **Refs:** A02:2025 · Guide 6.4

#### T-A02-5 🔵 Boot fails loudly if `APP_KEY` is missing or default
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: boot throws a clear `RuntimeException` when `APP_KEY` is empty. · **Evidence (before the fix):** `AppServiceProvider::boot()` only sets the paginator (AppServiceProvider.php:21-26). No check on `APP_KEY`. `.env.dusk` is tracked and holds a Dusk-only `APP_KEY` (see P-12). Low risk because the live site is working with a real key. Fix: throw in `boot()` if production and key is empty.
- **Why:** a blank/example key makes encrypted cookies and `encrypted` casts forgeable.
- **Fix:** guard in `AppServiceProvider::boot()` for production.
- **Refs:** A04:2025 · Guide 6.3

### A03 Software supply chain

#### T-A03-1 🟠 No CDN scripts without Subresource Integrity, or bundle them
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: jQuery 3.7.1 and DataTables 2.1.8 are npm packages built by Vite (resources/js/admin-tables.js); no CDN tags remain (SC-09). · **Evidence (before the fix):** partial. Bootstrap is bundled by Vite (layouts/app.blade.php:14). DataTables 2.1.8 loads from `cdn.datatables.net` with `integrity=` and `crossorigin` (dashboard/edit.blade.php:112-117, dashboard/report.blade.php:65-70). jQuery 3.7.1 loads from `code.jquery.com` with NO integrity (layouts/app.blade.php:113), and is loaded on every page. This is also scorecard SC-09 and CLAUDE.md's rule. Fix: `npm i jquery datatables.net-bs5`, import in resources/js, drop all CDN tags. This also makes a tight CSP easy.
- **Why:** a compromised or floating CDN tag (`@3.x.x`) runs arbitrary JS on every page.
- **Fix:** bundle through Vite, or pin exact versions with `integrity=` + `crossorigin`.
- **Refs:** A03:2025 · A08:2025 · ASVS V3.6

#### T-A03-2 🟡 No abandoned or end-of-life packages
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: `composer.lock` lists no `abandoned` packages (checked with a script over `packages` and `packages-dev`). Only three runtime requirements (composer.json: php, laravel/framework ^13, tinker). Dependabot and `composer audit` / `npm audit` run in CI (tests.yml:61-63). I did not run `composer outdated` (no network).
- **Why:** abandoned packages never get security fixes (Dependabot can't bump what upstream stopped releasing).
- **Check:** `composer outdated --direct --strict`, `composer show --abandoned`, `npm outdated`; review anything unmaintained > 2 years.
- **Refs:** A03:2025 · E8 Patch applications

### A04 Cryptographic failures

#### T-A04-1 🟡 Passwords hashed with bcrypt/argon only; no legacy hashes accepted
- **Status:** ➖ · **Evidence:** no passwords in use. `users.password` is nullable (migration `2026_07_25_000004`), cast `hashed` (User.php:62). No legacy hash code: `git grep -niE "md5|sha1|crypt\(" -- app` found nothing.
- **Why:** legacy MD5/SHA fallbacks make a database leak instantly crackable.
- **Fix:** rehash on login, then remove the fallback after a deadline.
- **Refs:** A04:2025 · ASVS V11 · Guide 2.2

#### T-A04-2 🟡 Session payload encrypted, no credentials in seeders or code `L2`
- **Status:** 🟡 · **Evidence:** partial. Live `SESSION_ENCRYPT=false`, driver `database` (`.env.example:53,55`). The session holds `teacher_id`, `teacher_name`, token expiry only, so low impact at L1. No credentials in code: DatabaseSeeder makes a factory user `test@example.com`; DemoDataSeeder sets `Hash::make('password')` for `demo.teacher@example.com` (DemoDataSeeder.php:35) and has no production guard, but passwords are never used to sign in (P-13). Fix: set `SESSION_ENCRYPT=true` on the server (cheap).
- **Fix:** `SESSION_ENCRYPT=true`; seeders read passwords from env or generate random ones.
- **Refs:** A04:2025 · ASVS V13

### A05 Injection and XSS

#### T-A05-1 🔴 No raw SQL built from input
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: `git grep -nE "DB::(raw|select|statement)|whereRaw|orderByRaw|selectRaw"`: DashboardController.php:32-45 uses a constant `DISTINCT_STUDENTS` string; ExportAllocations.php:32 uses constant `student_number + 0`; MergeStudents.php:225 backtick-quotes a table name that comes from an `information_schema` query limited by regex `^attendances\.[0-9]{4}$` (:240); DbConvertTimestamps quotes via `self::quote`. No request data reaches raw SQL. Also noted in docs/security.md.
- **Check:** `git grep -nE "DB::(raw|select|statement)|whereRaw|orderByRaw|selectRaw"`: each uses bindings, never interpolation.
- **Refs:** A05:2025 · ASVS V1.2 · Guide 4.1

#### T-A05-2 🟠 No unescaped output of user data
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: `git grep -nE "\{!!|x-html|v-html|innerHTML|\.html\(" -- resources app` found no matches. All output uses `{{ }}`. The mail template uses `{{ config(...) }}` and the markdown button (emails/loginlink.blade.php:3-12). The audit log prints `properties` through Blade escaping (not unescaped).
- **Check:** `git grep -nE "\{!!|x-html|v-html|innerHTML|\.html\("` in `resources/`: each one is a trusted constant or sanitised. Mail templates included.
- **Refs:** A05:2025 · ASVS V1.3 · Guide 5.1

#### T-A05-3 🟠 All input validated with Form Requests (types, lengths, enums)
- **Status:** 🟡 · **Evidence:** partial. All controllers validate inline with `$request->validate()`, no FormRequests (docs/security.md follow-up 3). No `$request->all()` into models. Gaps: `present_students` is only `required`, then `json_decode`d and passed to `array_diff` with no shape check (AttendanceController.php:56-79; BookDistributionController.php similar), so bad JSON gives a 500; `showForm` and `DashboardController::details` take `subject_id`/`class_id` without `exists` (AttendanceController.php:25-35, DashboardController.php:85-92); `login_token` route param is unchecked. updateGrid is well validated (DashboardController.php:240-252).
- **Fix:** no `$request->all()` into models; `validated()` only.
- **Refs:** A05:2025 · ASVS V2 · Guide 4.2

#### T-A05-4 🟠 File uploads validated and stored safely
- **Status:** ➖ · **Evidence:** no uploads: `git grep -nE "hasFile|->file\(|store\(|move\(" -- app` found nothing. `public/` has only static images (git ls-files).
- **Why:** an uploaded `.php` or SVG in `public/` is a web shell or stored XSS.
- **Fix:** `mimes`/`max` rules, random filenames, store on a non-public disk, serve via a controller.
- **Refs:** A05:2025 · ASVS V5 · T1505.003

#### T-A05-5 🟡 No free-form client-log or redirect endpoints
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: no log or beacon endpoint (routes/web.php lists every route). Redirects are to named routes only, or the fixed `redirect('login')` (AuthController.php:80). No `?redirect=` or `intended()`.
- **Why:** unauthenticated log endpoints allow log forging; `?redirect=` allows open redirects in phishing.
- **Fix:** auth + length limits + newline stripping; redirect only to named routes or same host.
- **Refs:** A09:2025 · A01:2025 · Guide 4.5

### A06 Insecure design

#### T-A06-1 🟠 Password reset is throttled, single-use and expires
- **Status:** ➖ · **Evidence:** no password reset. Magic-link request is the equivalent: throttled `5/min` per IP (routes/web.php:20), expires in 4 hours, but NOT single-use, and gives a different response for unknown emails (AuthController.php:31-33 returns `Teacher not found.`). See P-01 and P-03.
- **Fix:** Laravel's broker defaults (60 min, throttle) and the same response for known and unknown emails.
- **Refs:** A06:2025 · ASVS V6.4

#### T-A06-2 🟡 Password rules: length ≥ 12, breached-password check
- **Status:** ➖ · **Evidence:** no passwords.
- **Fix:** `Password::defaults(fn () => Password::min(12)->uncompromised())`.
- **Refs:** A07:2025 · ASVS V6.2 · Guide 2.2

### A07 Authentication failures

#### T-A07-1 🟠 Session regenerated on login, invalidated on logout and password change
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: sign-out exists (see P-02). · **Evidence (before the fix):** partial. Session ID is regenerated at sign-in (AuthController.php:85) and the session is invalidated when the account is deactivated or removed (EnsureTeacherAuthenticated.php:26-32). BUT there is no sign-out: `git grep -niE "logout|signout|sign out" -- app routes resources` found nothing. A teacher on a shared school computer cannot end the session; it lasts until the 2-hour idle limit or the 4-hour link limit. Also a changed email or role does not end live sessions of that person (role is re-read, so role is fine). See P-02.
- **Fix:** `$request->session()->regenerate()` on login; `Auth::logoutOtherDevices()` on password change; `AuthenticateSession` middleware.
- **Refs:** A07:2025 · ASVS V7 · Guide 2.4

#### T-A07-2 🟡 Lockout after repeated failures; login errors don't reveal whether the user exists
- **Status:** 🟡 · **Evidence:** partial. `POST /login` throttled 5 per minute per IP (routes/web.php:20). There is no per-email limit and no log of throttled or unknown-email attempts. Unknown emails get `Teacher not found.`, known emails get the success message, so the page reveals who has an account (AuthController.php:28-33). Deactivated and unknown look the same. `GET /login/{token}` is not throttled (routes/web.php:21); the token has 190 bits, so guessing is not practical. See P-01.
- **Refs:** A07:2025 · ASVS V6.3 · T1110 · Guide 2.5

#### T-A07-3 🟡 API tokens expire and are revoked on logout
- **Status:** ➖ · **Evidence:** no API tokens: no Sanctum or Passport in composer.json.
- **Fix:** `sanctum.expiration`; delete tokens on logout/password change. ➖ if the app has no API tokens.
- **Refs:** A07:2025 · ASVS V9 · Guide 2.6

### A08 Software and data integrity

#### T-A08-1 🟡 Outbound HTTP has timeouts; webhooks verify signatures
- **Status:** 🟡 partly fixed on branch security/ops-12-hardening: `connectTimeout(5)` added (see P-06). Left: retry/backoff; no inbound webhooks here. · **Evidence (before the fix):** partial. The only outbound call is RegistrationClient.php:38-42: `->timeout(10)`, bearer token from env, and 401/other errors handled (:47-55). Missing: `connectTimeout`, no retry or backoff, no check that `REGISTRATION_API_URL` is https (config comment only, config/integration.php:6-7). No inbound webhooks (nothing to sign). See P-06.
- **Why:** no timeout = one slow partner exhausts PHP workers; unsigned webhooks (Stripe etc.) can be forged.
- **Fix:** `Http::timeout(10)->connectTimeout(5)`; verify `Stripe-Signature` / HMAC.
- **Refs:** A08:2025 · ASVS V10

### A09 Logging and alerting

#### T-A09-1 🟡 No secrets or sensitive personal data in logs
- **Status:** 🟡 partly fixed on branch security/ops-12-hardening: attendance and book-distribution info lines log `teacher_id` and counts, not names or student-number lists (`attendance:recover-from-log` reads only the model's `Attendance deleted` lines, so it is unaffected). Left: sign-in audit lines (P-09). · **Evidence (before the fix):** partial. Good: login logs `teacher_id` only (AuthController.php:64, 93); model hooks log ids and `student_number`, never names (Student.php:29-35). Bad: teacher NAMES are logged at AttendanceController.php:83, 103 and BookDistributionController.php:81, 100 (`session('teacher_name')`); lists of student numbers are logged at :83 and :81; Attendance hooks log per-row date + student number (Attendance.php:21-27) at `info`, and live `LOG_LEVEL=debug` keeps all of it. No tokens or emails in logs (grep of `Log::`). Registration sync errors log `$e->getMessage()`, which can include the API host. Fix: log `teacher_id`; set `LOG_LEVEL=warning` only after moving the audit lines to a dedicated channel.
- **Check:** grep `Log::` calls for passwords, tokens, passport/medical fields; mask them.
- **Refs:** A09:2025 · ASVS V16

#### T-A09-2 🟡 Failed queue jobs and errors surface somewhere you'll see
- **Status:** 🟡 · **Evidence:** partial. Live `QUEUE_CONNECTION=sync`, so no failed-jobs table is used. The login email is sent in `dispatch(...)->afterResponse()` (AuthController.php:62-65); if SMTP fails, the teacher saw success and the error only lands in laravel.log. Sync failures go to `Log::error` (RegistrationSync.php:28, RegistrationSyncController.php:29) and the cron appends to `storage/logs/sync.log` (docs/integration.md:90). No alert path from DreamHost to Loki is shown in the repo. Fix: a daily-check line on `last_checked_at` age (IntegrationSyncState) and mail failure.
- **Fix:** errors land in Loki (Alloy pull) and an alert/daily-check line; `queue:failed` monitored.
- **Refs:** A09:2025 · A10:2025

### A10 Exceptional conditions and SSRF

#### T-A10-1 🟡 Outbound URLs never built from user input without an allowlist
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: the only outbound URL is `REGISTRATION_API_URL` from env (config/integration.php:19). `since` is the only query value and comes from the database (RegistrationSyncService.php:35). No user input reaches `Http::`; no PDF renderers (`git grep -n "Http::" -- app` = one hit).
- **Why:** user-controlled hosts/paths in `Http::get()` or PDF renderers reach internal services (SSRF).
- **Refs:** A01:2025 (SSRF) · ASVS V1.3

#### T-A10-2 🟡 Errors fail closed and show generic pages
- **Status:** 🟡 · **Evidence:** partial. Auth code fails closed: `CurrentTeacher::can()` returns false for no user or unknown atom (CurrentTeacher.php:38-41); `EnsureTeacherAuthenticated` redirects when the account is missing (:26). The only catch in auth is `ModelNotFoundException` giving a generic message (AuthController.php:79-81); no `catch { return true; }`. There are NO custom 403/404/419/500 views (`ls resources/views/errors` fails), so the Laravel defaults show. Bad sync data is not caught as a clean error (P-05).
- **Why:** catch-all `try { … } catch { return true; }` in auth/permission code grants access on error.
- **Check:** grep auth/policy code for swallowed exceptions; custom 403/404/500 views.
- **Refs:** A10:2025 · ASVS V16

---

## 3. Project-specific items

#### P-01 🟠 Sign-in page tells you whether an email has an account
- **Status:** ❌ · **Evidence:** `AuthController.php:28-33` returns `Teacher not found.` for an unknown or deactivated address, and the "link sent" message (:67) for a known one. The comment at :24-27 and docs/security.md say the page cannot be used to probe emails; that is only true for deactivated vs unknown. Throttle is 5/min per IP (routes/web.php:20), so a patient prober can still list teacher emails.
- **Why:** it confirms who works at the school and which addresses to phish.
- **Fix:** always return the "If that address has an account, a link is on its way" message; add a per-email throttle (`RateLimiter::for` keyed on lowercased email) and log unknown attempts at `warning`. Size S.
- **Refs:** A07:2025 · ASVS V6.3 · Guide 2.5

#### P-02 🟠 No way to sign out
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: `POST /logout` (LogoutController) forgets the teacher, clears the stored link token, invalidates the session and CSRF token; Sign out button in the nav. · **Evidence (before the fix):** `git grep -niE "logout|signout|sign out" -- app routes resources` found nothing. Sessions end only on idle timeout (120 min), token expiry (4 h) or deactivation (EnsureTeacherAuthenticated.php:26-32).
- **Why:** teachers use shared school computers and phones. The next person can open the attendance pages, which show children's names.
- **Fix:** `POST /logout` (CSRF) that calls `session()->invalidate()` and clears `login_token`; a Logout item in the nav (layouts/app.blade.php:~60-90); a feature test. Size S.
- **Refs:** A07:2025 · ASVS V7.4 · Guide 2.4

#### P-03 🟡 Magic link is reusable, stored in plain text, GET not throttled
- **Status:** 🟡 · **Evidence:** token is `Str::random(32)` (AuthController.php:47), kept in `users.login_token` after sign-in and re-sent for 4 hours (:41-46, config/custom.php:8). Looked up by plain equality (:73). `GET /login/{token}` has no throttle (routes/web.php:22). The token is in the URL, so it can reach browser history and mail-scanner logs; `Referrer-Policy: strict-origin-when-cross-origin` limits referrer leaks. Good: unknown, expired and deactivated tokens fail the same way (:79-81), a deactivation clears the token (UserAdminController.php:171-176), and the session ID is regenerated (:85).
- **Why:** anyone with the email, or a leaked database, can sign in until expiry. The reuse was a deliberate choice (Gmail threads, comment at :35-40).
- **Fix:** store `hash('sha256', $token)`; add `throttle:20,1` on the GET; clear the token on use once the link opens a "Continue" page (a POST button) so mail scanners that pre-open links do not burn it; consider 60 minutes instead of 4 hours. Size M. Do not change reuse without the owner's say (docs/security.md follow-up 1).
- **Refs:** A01:2025 · ASVS V6.4 · Guide 2.7

#### P-04 🟠 Registration sync has no guard on how many students it removes
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: a sync that would unenrol more than 25% (and more than 5) of enrolled students is blocked, nothing saved, error logged, command exits 1, the button shows the message; `--force` overrides (yearly roll-over, see docs/integration.md). · **Evidence (before the fix):** `RegistrationSyncService.php:78-86` deletes the enrolments of every number in `$payload['removed']` with no cap; the response is trusted as is. A buggy or compromised registration API (or an empty roster) can unenrol every child in one run, and the cron runs every 5 minutes (docs/integration.md:90). Student rows and attendance history are kept (:73-77 comment), so it is recoverable, but class lists would be empty on a school day. Dry run exists (`--dry-run`, RegistrationSync.php:23).
- **Why:** one bad response wipes every roster.
- **Fix:** refuse a run if `removed` is more than, say, 20 children or 25% of enrolled students, log `error` and show it on the sync page; allow an explicit override flag for the yearly roll-over (`school:start-year` makes every student come back in `removed`, docs/integration.md:4-5) and for the first run. Add a feature test. Size M.
- **Refs:** A08:2025 · A10:2025 · ASVS V16

#### P-05 🟡 Bad data from the registration API is not handled cleanly
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: every record is validated; bad records are skipped with a warning, a wrong top-level shape is a `RegistrationApiException`, bad `last_changed_at` is ignored. · **Evidence (before the fix):** the client reads JSON with defaults (RegistrationClient.php:57-62) but nothing checks the shape. In the service, `$child['student_number']` (RegistrationSyncService.php:54), `foreach ($payload['students'])` (:52) and `foreach ($payload['removed'])` (:78) fail with a TypeError or "undefined array key" if a field is missing or not an array. Those are not `RegistrationApiException`, so the command crashes with a trace (RegistrationSync.php:25-33 only catches the API exception) and the button returns a 500 (RegistrationSyncController.php:24-31). The whole run is in a transaction, so data is rolled back (:50-100): safe, but noisy. `last_changed_at` is stored unvalidated (:88). Good: missing class or subject only skips with a warning (:143-150), blank class is left alone.
- **Why:** one malformed record stops all syncing until someone reads the log.
- **Fix:** validate the payload (student_number numeric string, names strings max 255, arrays of the right type, `last_changed_at` a date) and throw `RegistrationApiException`; skip and warn on a single bad child instead of aborting. Size M.
- **Refs:** A10:2025 · ASVS V16, V2

#### P-06 🟡 Sync connection hardening: https check, connect timeout, locking
- **Status:** 🟡 partly fixed on branch security/ops-12-hardening: connect timeout 5s, non-https URL refused in production, `Cache::lock` stops cron and the button overlapping. Left: `throttle` on `POST /registration-sync` (routes/web.php), retry/backoff. · **Evidence (before the fix):** `->timeout(10)` only (RegistrationClient.php:41); no `connectTimeout`, retry or https check on `REGISTRATION_API_URL` (config/integration.php:6-7 says https is required but nothing enforces it). The token is read from env and sent as a bearer token (:39), never logged; the error message shown to teachers can include the host (:44). `POST /registration-sync` has no throttle, and cron plus the button can run at the same time (no lock, RegistrationSyncController.php:24).
- **Why:** a plain-http URL would send the shared token in the clear; two runs at once can double up.
- **Fix:** refuse a non-https URL when `app()->isProduction()`; `->connectTimeout(5)`; `Cache::lock('registration-sync', 120)`; `throttle:3,1` on the POST; show a generic message to the teacher and keep detail in the log. Size S.
- **Refs:** A08:2025 · ASVS V12

#### P-07 🔵 Children's data: reports and exports
- **Status:** ✅ 2026-12-30 · **Evidence:** already in place: there are no CSV or PDF exports (`git grep -nE "fputcsv|streamDownload|response\(\)->download|Pdf" -- app routes` found nothing). Reports are HTML pages: today's summary and details (`view_summary`, `view_details`), full-year report (`view_reports`), edit grid (`edit_attendance`), all behind atoms (routes/web.php:41-52). Only names, student numbers and attendance dates are shown; no birth dates, medical or contact data are held (see APP-08). The one data-out command is `integration:export-allocations` (ExportAllocations.php), CLI only, escapes quotes (:77) and prints student numbers and class names.
- **Why:** listed so a future export gets an atom and an audit line.
- **Fix:** none now. If an export is added: its own atom, an audit entry, no names in the filename.
- **Refs:** A01:2025 · ASVS V8

#### P-08 🟡 Admin user management: self-edit and email change
- **Status:** 🟡 · **Evidence:** good: add, edit, deactivate, reactivate and role changes are all audited with before and after (UserAdminController.php:68-72, 130-146, 178, 197); cannot deactivate yourself (:158); cannot remove the last `manage_users` holder by deactivation, role move or role edit (`AdminSafety.php`); unknown atoms are rejected (RoleController.php:147, `Rule::in(Role::knownAtoms())`); roles with members cannot be deleted. Gaps: an admin may change their own role to one with more atoms, and a `manage_roles` holder may add any atom to their own role (no second person needed); editing a teacher's email does not clear a live `login_token` (UserAdminController.php:93-130), so a link already mailed to the old address still works; the audit log stores the email in `properties`.
- **Why:** privilege self-grant is invisible until someone reads the audit log.
- **Fix:** block editing your own role and your own role's atoms (or require a second `manage_roles` account); clear `login_token` when the email changes; an alert or daily line when `user.role_changed` or `role.updated` happens. Size S–M.
- **Refs:** A01:2025 · ASVS V8.3

#### P-09 🟡 Sign-ins and failed sign-ins are not in the audit log
- **Status:** ❌ · **Evidence:** `ActivityLogger::systemEvent()` exists (ActivityLogger.php:55) and its docblock names `login.link_sent` as an example, but `git grep -n "systemEvent" -- app` finds no caller. Sign-ins only write `Log::info` to laravel.log (AuthController.php:64, 93), and failed or unknown-email attempts write nothing (:31-33). The audit page only lists `TYPE_ADMIN_ACTION` (ActivityLogController.php:25-27). Control APP-07 wants failed logins audited and shipped.
- **Why:** you cannot tell who signed in, or whether someone is probing, after the fact.
- **Fix:** call `systemEvent('login.succeeded' / 'login.failed' / 'login.throttled')` (teacher id, IP, no token) and show them on the audit page under a filter; ship laravel.log lines `warning` and above to Loki if possible. Size M.
- **Refs:** A09:2025 · ASVS V16

#### P-10 🟡 Live .env settings that need changing by hand
- **Status:** ❌ · **Evidence:** read-only, 2026-12-30: `LOG_LEVEL=debug`, `APP_URL=http://student-attendance.slbvc.org`, `SESSION_ENCRYPT=false`, `QUEUE_CONNECTION=sync` (fine here: no queue). Good: `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true`.
- **Why:** debug logging keeps every attendance row and teacher name in the log; http APP_URL gives http links outside a web request.
- **Fix:** set `APP_URL=https://...`, `SESSION_ENCRYPT=true`; set `LOG_LEVEL=warning` after the audit lines are moved (P-09 and T-A09-1), otherwise the attendance recovery command (`attendance:recover-from-log`, which reads `info` lines) stops working. Server change, done by hand. Size S.
- **Refs:** APP-09 · A02:2025 · Guide 6.3

#### P-11 🟡 Two-factor sign-in is not live
- **Status:** 🟡 · **Evidence:** built on branch `feat/admin-two-factor` (commit `39b60e9`, PR #62), not merged, not deployed. The baseline row APP-06 stays ❌ until it is live. Not reviewed here. Admin accounts can create roles and see all children, so this matters most for `manage_users` / `manage_roles` holders.
- **Why:** a stolen mailbox is a full sign-in today.
- **Fix:** review and merge PR #62, then update the scorecard record. Size M (already built).
- **Refs:** APP-06 · ASVS V6.5 · T1078

#### P-12 🔵 `.env.dusk` is tracked and holds a key and a database password
- **Status:** 🟡 accepted (test only), see Decisions. Left: a comment at the top of `.env.dusk` saying the key is for tests only, and a by-hand check that the live `APP_KEY` differs. · **Evidence (before the fix):** `git ls-files .env.dusk` lists it; it contains `APP_KEY=base64:...`, `DB_PASSWORD=secret` and `APP_DEBUG=true` for the Dusk container only (`APP_ENV=dusk`). The scorecard (GH-07) does not catch this file name.
- **Why:** low risk if the key is never used on a real server; the repo is public (Dependabot and secret scanning are on).
- **Fix:** keep it, but say in the file that the key is for tests only, and make sure the live `APP_KEY` was never this one (compare by hand). Size S.
- **Refs:** GH-07 · A02:2025

#### P-13 🔵 Demo seeder has no production guard
- **Status:** ✅ 2026-12-30, fixed on branch security/ops-12-hardening: `DemoDataSeeder` throws in production. · **Evidence (before the fix):** `DemoDataSeeder.php:35` creates `demo.teacher@example.com` with `Hash::make('password')`; the class has no `isProduction()` check (docblock at :23 says it adds rows to real data). Password sign-in does not exist, so the password is unused; the account would still be a teacher record.
- **Why:** a demo teacher with a role on the live site is a stray account.
- **Fix:** `if (app()->isProduction()) return;` at the top of `run()`. Size S.
- **Refs:** A02:2025

---

## Decisions and accepted risks

| Date | Item | Decision | Why |
|---|---|---|---|
| 2026-06 (docs/security.md) | Magic link stays reusable until it expires | Owner chose to document, not change | Gmail threads: a second request would kill the first link, and people open the older email |
| 2026-07 (docs/security.md) | CSP not enforced yet | Deferred, start with report-only | CDN allow-list needed first; OPS-17 |
| 2026-07 (roles feature) | Every teacher with the atom sees every class | By design: roles, not per-class ownership | Small school; coordinators cover classes. Names and attendance only |
| 2026-07 (docs/security.md) | Audit trail lines for attendance go to the shared laravel.log | Deferred (follow-up 2) | Waiting for a dedicated channel |
| 2026-07 (docs/security.md) | Validation stays inline, not in FormRequests | Deferred (follow-up 3) | Behaviour risk; see T-A05-3 |
| 2026-12-30 | Passwords: not applicable | No passwords in this app | Magic-link sign-in; `users.password` is nullable and never read |
| 2026-12-30 | Two-factor branch (PR #62) files not touched | Deferred until PR #62 merges: P-01 same reply for unknown emails + per-email throttle; P-03 hashing / single-use of the link token; P-08 self role edit and token clearing on email change; P-09 sign-in audit lines | They change `AuthController.php`, `UserAdminController.php` and `User.php`, which the two-factor branch also changes |
| 2026-12-30 | `.env.dusk` holds a test-only `APP_KEY` and DB password | Accepted | Used only by the Dusk container (`APP_ENV=dusk`); never a live key |
| 2026-12-30 | Yearly roll-over removes every student at once | Expected, not a fault | `school:start-year` in registration; a max-delete guard (P-04) needs an override for it |

## Already good: don't regress

- Role and active-state re-checked in the database on every request, so deactivation and role edits apply at once (EnsureTeacherAuthenticated.php:26-32, CurrentTeacher.php:22-31).
- Every signed-in route has its own `can:` atom; the nav hiding is not the control (routes/web.php:25-85).
- `role_id`, `deactivated_at`, `permission_list` are not mass-assignable; unknown atoms are rejected (User.php:31-37, RoleController.php:147).
- Lockout guards: cannot deactivate yourself or the last `manage_users` holder (AdminSafety.php).
- Append-only audit trail for admin actions, with before and after values (ActivityLogger.php, ActivityLogController.php).
- Session ID regenerated at sign-in (AuthController.php:85); deactivation clears the live link (UserAdminController.php:171-176).
- Sign-in throttled (routes/web.php:20); expired, unknown and deactivated links fail the same way (AuthController.php:79-81).
- Same sign-in response for deactivated and unknown emails; login log lines use teacher id, not name or email (AuthController.php:64, 93).
- No raw SQL from input, no `{!! !!}`, no uploads, no `$request->all()` into models (greps under T-A05).
- Security headers on every response, HSTS only over https (SecurityHeaders.php:22-35); cookies secure, httponly, samesite=lax.
- Student names are kept out of the log; model hooks log ids only (Student.php:29-35).
- Bootstrap bundled by Vite; DataTables from the CDN carries `integrity=`.
- Registration sync runs in one transaction and a dry run rolls back (RegistrationSyncService.php:50-100); missing class or subject only warns; student rows and attendance are never deleted by the sync.
- Test guard against wiping a real database (docs/security.md "Fixes applied", tests/TestCase.php).
- `composer audit` and `npm audit` in CI; Dependabot auto-merge only when CI passes (tests.yml:61-63).

