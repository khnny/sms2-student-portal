# Project status: SMS 2 / CRAD + Student Portal

Handoff for any coding agent (VS Code, Claude Code) working on these repos.
Last updated: 2026-11-29. The same file lives in both repos as `docs/STATUS.md`.

## Repos and live sites

| Repo | What it is | Live |
|---|---|---|
| `khnny/sms2-capstone-v4` | SMS 2 with the CRAD module. **API provider** (`api/v1`). | https://crad.bestlinksms2portal.com |
| `khnny/sms2-student-portal` | Standalone Student Portal. **API client** of SMS 2. | https://student.bestlinksms2portal.com |

- Both run on HostForge as separate apps, each with its own MySQL database, built from each repo's `Dockerfile`.
- Local dev: XAMPP at `A:\xampp_new\htdocs` (SMS 2 folder `sms2-capstone-v3`, portal folder `sms2-student-portal`, side by side).
- Scope: CRAD and the Student Portal. The Faculty portal itself is not our task.
- The landing site lives on the `landing-page` branch of the SMS 2 repo (own history, never merge it into `main`).

## Architecture

```
Student browser ──> Student Portal (PHP, own DB: tokens in session, webhook events, notifications, API cache)
                        │  server-to-server only
                        ▼
                    SMS 2 / CRAD  api/v1  (JWT, REST, webhooks)  ──> SMS 2 database (CRAD tables)
```

- **The portal never touches the SMS 2 database.** Everything goes through `<SMS2>/api/v1/index.php/...`.
- **Login:** the portal has its own login form and sends the password server-to-server (`POST auth/token`, `grant_type=password`). SMS 2 checks it with the same rules as its own login (lockout, per-IP throttle, Authenticator/email MFA). Older SSO redirect flow (`login/sso-authorize.php` → portal `callback.php`) still works. `POST auth/ticket` + `login/sso-launch.php` opens an SMS 2 page as the same user.
- **Tokens:** access JWT 15 min (HS256, `includes/jwt.php`), refresh token 8 h, rotated on every use; reuse of an old one revokes the session. Tokens stay in the portal's PHP session, never in the browser.
- **Student actions:** every CRAD student step (group, title, chapters 1-3, progress, defense application, final manuscript, payment, signed clearance) is done in the portal through `me/research/*`. Reviewers (CRAD officers, advisers, coordinators, panels, Admin) stay in SMS 2.
- **Webhooks:** `includes/webhooks.php` detects CRAD changes, queues them in an outbox and POSTs signed events (`X-SMS2-Signature: sha256=HMAC(timestamp.body)`) to each client's webhook URL. Retries after 1, 5, 15, 60 min. Triggered every minute by cron-job.org calling `POST /api/v1/index.php/internal/webhooks/run` with header `X-Cron-Token`. Portal receiver: `webhook.php`.
- **SMS 2 down:** the portal shows the last saved API data (`portal_api_cache`) with a banner. Uploads are not queued.
- **Error pages:** `errors/page.php` (Apache 403/404, set in `.htaccess`) and `src/core/error-page.php` (crashes, plain-text denials, expired forms) share one branded page. Crash details go only to the server log with a 6-character reference that the page also shows; search the log for it. `PORTAL_DEBUG=1` shows PHP errors on a developer machine; never set it on live.
- **New design:** the signed-in pages use `assets/css/daan.css` (loaded last, scoped to `<html data-ui="daan">`), the blue band and the 12-step track (`src/modules/crad/step-track.php`), the Dashboard and Announcement Bulletin in `src/core/views/`, the Quick actions cards in `src/modules/crad/quick-actions.php`, and My Research (`crad/index.php`): the cards in `src/modules/crad/research-cards.php`, on a grid with a place for each. A card opens its step in a window (`assets/js/crad/research-window.js`), which loads and sends `crad/step.php?do=<key>&view=window`: the same forms, checks and API calls as the full page, which still works by its link. The menu shows only `menu` of `module.php`; the page search finds the rest. `PORTAL_NEW_DESIGN=0` brings the earlier look back without a code change. The API calls, forms and links are the same in both. The SMS 2 repo has the matching `assets/css/daan.css`, but the blue differs since December 2026: the portal uses the BCP logo blue (`#0093dd`, with `#007cbd` and `#0077b6` where white text needs the contrast), SMS 2 still has the darker one.
- Full contract: `docs/INTEGRATION-API.md` in the SMS 2 repo.

### Per-module API keys and scopes

One API client (key) per integration, so a leaked key is rotated alone and each key sees only its own data. Presets are in `smsApiModulePresets()` (`includes/integration.php`). Scopes and presets arrive with SMS 2 PR #15 (open).

| Module | client_id | Roles | Scopes |
|---|---|---|---|
| Student Portal | `student-portal` | `student` | `*` |
| Registrar | `registrar` | `student`, `registrar` | `profile research.read defenses.read clearance.read notifications.read announcements.read sso` (no payments) |
| Payment | `payment` | `student`, `finance` | `profile payment.read payment.write notifications.read announcements.read sso` (no research, clearance or defenses) |
| Faculty | `faculty` | `adviser`, `panel`, `grammarian`, `research_coordinator`, `research_director`, `hr` | `profile defenses.read notifications.read announcements.read sso` |
| Accreditation | `accreditation` | `qa` | `profile research.read announcements.read sso` |

Every `api/v1` route checks a scope (`403 insufficient_scope`), and webhooks only go to clients whose scopes allow the event. Create keys with `php tools/register-api-client.php <client_id> --redirect=... --webhook=...` (`--presets`, `--list`, `--rotate-secret`, `--disable`), or with the `SMS2_<MODULE>_*` environment variables below.

In the portal, modules are folders: `src/modules/<key>/module.php` (contract) and `<key>/` (pages). CRAD is live; Registrar, Payments and Accreditation are stubs with `enabled => false`.

## Environment variables (names only)

Never commit values. Secrets go in HostForge Environment Variables or the gitignored `config/local.php`.

**SMS 2 (CRAD) app**
- Database: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_CHARSET`
- Core: `SMS2_APP_KEY` (must stay the same value forever, it decrypts stored secrets), `SMS2_BASE_URL`, `SMS2_PUBLIC_URL`, `SMS2_DEPLOY_TOKEN`, `SMS2_RUN_MIGRATIONS`
- API: `SMS2_JWT_SECRET`, `SMS2_JWT_ISSUER`, `SMS2_CRON_TOKEN`
- Student Portal client: `SMS2_PORTAL_CLIENT_SECRET`, `SMS2_PORTAL_REDIRECT_URI`, `SMS2_PORTAL_WEBHOOK_URL`, `SMS2_PORTAL_WEBHOOK_SECRET`
- Other module clients (PR #15): `SMS2_REGISTRAR_*`, `SMS2_PAYMENT_*`, `SMS2_FACULTY_*`, `SMS2_ACCREDITATION_*`, each with `CLIENT_SECRET`, `REDIRECT_URI`, `WEBHOOK_URL`, `WEBHOOK_SECRET`, optional `ROLES`, `SCOPES`, `EVENTS`
- Redirect students to the portal (PR #16): `STUDENT_PORTAL_URL`
- Mail and CAPTCHA: `SMS2_SMTP_USERNAME`, `SMS2_SMTP_PASSWORD`, `SMS2_TURNSTILE_SITE_KEY`, `SMS2_TURNSTILE_SECRET_KEY`
- Google Drive backup: `SMS2_GDRIVE_CLIENT_ID`, `SMS2_GDRIVE_CLIENT_SECRET`, `SMS2_GDRIVE_REDIRECT_URI`, `SMS2_GDRIVE_FOLDER_NAME`, `SMS2_BACKUP_CRON_TOKEN`, `SMS2_BACKUP_KEEP_DAILY`, `SMS2_BACKUP_KEEP_WEEKLY`, `SMS2_BACKUP_NOTIFY_EMAIL`
- Optional: `SMS2_OPENAI_API_KEY`, `SMS2_WEBAUTHN_RP_ID`

**Student Portal app**
- `PORTAL_SMS2_URL`, `PORTAL_API_URL` (optional), `PORTAL_PUBLIC_URL`, `PORTAL_CLIENT_ID` (default `student-portal`), `PORTAL_CLIENT_SECRET`, `PORTAL_WEBHOOK_SECRET`, `PORTAL_TIMEZONE` (default `Asia/Manila`), `PORTAL_SESSION_IDLE_MINUTES` (default `30`: sign out after this many minutes with no activity, 2 to 720)
- Added Dec 2026 (redesign), optional: `PORTAL_NEW_DESIGN` (default `1`; `0` brings the earlier look back).
- Added Dec 2026 (audit), all optional: `PORTAL_TRUSTED_PROXIES` (comma-separated IPs or CIDR ranges of the HostForge proxy allowed to set `X-Forwarded-For`; empty keeps the old behaviour), `PORTAL_PROXY_HOPS` (default `1`), `PORTAL_CACHE_DAYS` (default `14`: days a cached SMS 2 answer is kept in `portal_api_cache`, 1 to 90).
- Database: HostForge injects `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`; `PORTAL_DB_*` overrides them.
- `PORTAL_CLIENT_SECRET` must equal `SMS2_PORTAL_CLIENT_SECRET`, and `PORTAL_WEBHOOK_SECRET` must equal `SMS2_PORTAL_WEBHOOK_SECRET`.

## Deploy on HostForge

1. Merge to `main`. HostForge builds from `main` (Dockerfile). Never deploy from `develop`.
2. In the HostForge app, set or change Environment Variables if needed.
3. Redeploy the app from GitHub `main` and confirm the latest commit is live.
4. If the release has database patches, run migrations (`SMS2_RUN_MIGRATIONS=1` on start, or `setup/deploy-db.php` with `SMS2_DEPLOY_TOKEN`).
5. Smoke test: student login on the portal, open My Research and one card, check `GET /api/v1/index.php/health`.
6. Webhook timer: cron-job.org job every minute, `POST https://crad.bestlinksms2portal.com/api/v1/index.php/internal/webhooks/run` with `X-Cron-Token`.

Details: `database/HOSTFORGE_DEPLOY.txt` (SMS 2) and the portal `README.md`.

## Branch workflow

Full rules: `docs/BRANCHING.md` in the SMS 2 repo. The portal follows the same rules.

- `main` = live. **Never push or commit to `main` directly.**
- `develop` = integration and testing. All work merges here first.
- Work branches from `develop`, named by process: `crad/`, `portal/`, `integration/`, `backup/`, `tools/`, `docs/`.
- PR `<branch>` → `develop`, wait for CI (SMS 2 runs `.github/workflows/ci.yml`), test on XAMPP, then PR `develop` → `main`.
- Urgent live fix: `hotfix/<name>` from `main`, PR to `main`, then merge `main` back into `develop`.
- PC and laptop auto-update from `main` (`tools/update-local.ps1`).

## CI (portal)

`.github/workflows/ci.yml` runs on every PR and push to `develop` and `main`: PHP 8.2 lint, secret check (no `config/local.php`, no hard-coded secrets, gitleaks), and a Docker build + smoke test (login page renders, `config/`, `src/`, `database/`, `storage/` and `.md` blocked, `webhook.php` rejects unsigned calls) against a throwaway MySQL with dummy secrets.

## Remaining tasks

- [ ] Portal branch protection on GitHub (Settings → Branches) for `main` and `develop`: require a PR and the CI checks to pass.
- [ ] Portal CD: turn on HostForge auto-deploy from `main`, or add a deploy hook as a GitHub secret and a `deploy.yml` that runs after CI passes on `main`.

- [ ] Merge SMS 2 PR #15 (per-module API keys and scopes) into `develop`.
- [ ] Merge SMS 2 PR #16 (send students from SMS 2 research pages to the portal) into `develop`.
- [ ] Merge portal PR #7 (serve the clearance CSS locally) into `develop`.
- [ ] Release: PR `develop` → `main` on SMS 2 (and on the portal after #7).
- [ ] Add `STUDENT_PORTAL_URL=https://student.bestlinksms2portal.com` to the SMS 2 environment variables, then redeploy both apps.
- [ ] Create the per-module keys (Registrar, Payment, Faculty, Accreditation) with `tools/register-api-client.php` or the `SMS2_<MODULE>_*` variables, and give each team its own secrets privately.
- [ ] Rotate the FTP password (InfinityFree). The old one is hard-coded in `tools/ftp-upload.py`, so after rotating, move it out of the file (read it from an environment variable) and never commit the new one.
- [ ] Fix the 8-hour server time issue: some saved times are 8 hours off. PHP runs in `Asia/Manila` (`config/config.php`), but the HostForge database likely runs in UTC, so values from MySQL `NOW()` and PHP `date()` disagree. Likely fix: set the session time zone to `+08:00` on every DB connection, or use one clock consistently. Check stored rows before changing old data.
- [ ] Add a contact email to the privacy page (`privacy.html` on the landing site). **Waiting on the person for the email address.**
- [ ] Faculty accounts sync: **planned, not built.** Plan in `docs/INTEGRATION-API.md` (PR #15): `FACULTY_API_URL` / `FACULTY_API_KEY`, `tools/sync-faculty.php` upserting by `employee_id`, mock data in `tests/fixtures/faculty-api-sample.json`. Waiting on the real endpoint and a test key from the Faculty team.

## Rules for agents

- Never print, log or commit secrets. Use placeholders in docs and examples.
- Never push to `main`. Branch from `develop` and open a PR to `develop`.
- The portal must not read the SMS 2 database or load assets from SMS 2.
- Breaking API changes go to `api/v2`; `v1` keeps working.
- Run tests before a PR (SMS 2): `php tests/integration_api_test.php`, `php tests/module_clients_test.php` (after PR #15), `php tools/lint-php.php`.
