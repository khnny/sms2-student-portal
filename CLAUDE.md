# CLAUDE.md (Student Portal)

Read `docs/STATUS.md` first: architecture, environment variable names, deploy steps, branch workflow and the open task list for this repo and SMS 2 / CRAD (`khnny/sms2-capstone-v4`).

## Rules

- This repo is an **API client** of SMS 2. It never connects to the SMS 2 database and never loads assets from SMS 2 (banner images go through `announcement-image.php`, which caches them in `storage/cache/`). Contract: `docs/INTEGRATION-API.md` in the SMS 2 repo. Module layout: `README.md`.
- Never push to `main`. Branch from `develop` (`portal/`, `integration/`, `docs/`, `tools/`) and open a PR to `develop`. Release = PR `develop` → `main`, then redeploy on HostForge.
- Never commit secrets, passwords (real or demo) or `config/local.php`. Use placeholders in docs.
- Report outcomes faithfully: say what was tested and what was not.

## The system in one minute

| | SMS 2 / CRAD (`khnny/sms2-capstone-v4`) | Student Portal (this repo) |
|---|---|---|
| Role | API provider (`api/v1`), staff and reviewers work here | API client, **students only** |
| Live | https://crad.bestlinksms2portal.com | https://student.bestlinksms2portal.com |
| Local folder | `A:\xampp_new\htdocs\sms2-capstone-v3` | `A:\xampp_new\htdocs\sms2-student-portal-v2` |
| Database | SMS 2 MySQL (`sms2_*` and `crad_*` tables, one schema) | own small DB `sms2_portal` (webhook notifications, API cache, users) |

- A **student account is not allowed in SMS 2**: when `STUDENT_PORTAL_URL` is set there, a student who signs in is signed out and told to use the portal. Staff accounts never sign in to the portal.
- The portal signs a student in with `POST auth/token` (`grant_type=password`). SMS 2 applies its normal rules: lockout, per-IP throttle and the **email code on every sign-in** (setting `login_email_otp`, default on; "Remember this device" for `trusted_device_days`, default 30; the Authenticator app is off by default). Tokens stay in the PHP session (`PORTALSESSID`), never in the browser.
- SMS 2 tells the portal about changes by signed webhooks to `webhook.php`; each becomes a notification. If SMS 2 is down the portal shows the last saved data (`portal_api_cache`) with a banner and does not queue uploads.

## The research (CRAD) process the student follows

Every step is done in the portal (`crad/step.php?do=<key>`, form in `src/modules/crad/steps/<key>.php`, API under `me/research/*`). CRAD officers, advisers, coordinators, panels and Admin review in SMS 2. Later steps stay locked until earlier ones are done.

| # | Step (statement key) | Portal action | Who reviews in SMS 2 |
|--:|---|---|---|
| 1 | Research group (`group`) | `group` | Department Head approves the group |
| 2 | Coordinator and adviser (`assignment`) | (shown in `group`) | Department Head assigns; they confirm |
| 3 | Title approval, CRAD Form S2 (`title`) | `proposal` | Adviser, then Research Coordinator, then CRAD Officer |
| 4 | Official group number and registry (`registry`) | (status only) | CRAD Officer registers the proposal |
| 5 | Chapters 1 to 3 (`chapters`) | `chapters` | Adviser, Grammarian (5 criteria at 20%) |
| 6 | Progress and milestones (`progress`) | `progress` | Adviser |
| 7 | Defense application and schedule (`defense`) | `panel` | CRAD Officer reviews; Research Director schedules; panel scores |
| 8 | Final manuscript, Chapters 1 to 5 (`manuscript`) | `manuscript` | Adviser / CRAD |
| 9 | College payment and research clearance (`clearance`) | `payment`, `clearance` | Finance confirms payment; CRAD Officer approves clearance |

After clearance the work is archived in the repository / publications. A separate grant funding track exists in SMS 2 (not a student step). Upload limits: chapters, progress, payment, clearance and defense documents 10 MB; the final manuscript is allowed 20 MB by the app, but both servers cap one file at 16 MB (`upload_max_filesize=16M`, `post_max_size=20M` in each `Dockerfile`; the portal's is checked in CI), so 16 MB is the real limit. The chapters page has a "File too big?" guide for students.

## Roles in SMS 2 (for context; none of these use the portal)

`superadmin`, `sms_admin`, `admission`, `registrar`, `finance`, `hr` (Dean), `it_office`, `osa`, `qa`, `crad_officer`, `research_coordinator`, `research_director`, `department_head`, `department_chair`, `research_office`, `vpaa`, `review_committee`, `adviser`, `grammarian`, `panel`, `student`. Each role has its own home page after sign-in, and the home summary (profile card, role card, announcements) sits on top of it. Full list and labels: `includes/roles.php` in the SMS 2 repo.

## Accounts for testing

**No passwords go in this file.**

- **Demo data (fictional):** `database/crad_demo/` in the SMS 2 repo seeds 117 logins and 80 students in 16 research groups, at every stage of the process, for an **isolated test clone only** (never the live database; turn off outbound email and SMS first). Usernames follow `crad_demo_<role>_<nn>`: `crad_demo_coordinator_01..05`, `crad_demo_adviser_01..`, `crad_demo_officer_01..05`, `crad_demo_department_head_01..05`, `crad_demo_panel_01..05`, `crad_demo_grammarian_01..03`, `crad_demo_student_001..080` (student IDs `S269990001..080`, five students per group). The shared demo password and the group-by-group process map are in `database/crad_demo/README.md`, section "Demo account mapping". Import order and reset (`99_demo_reset.sql`) are in the same README.
- **Test accounts:** the SMS 2 PHP tests create and delete their own `zz_test_*` accounts. They never touch real accounts.
- **Real accounts:** make them with Add User on the User Accounts page, or `/setup/` for the first Super Admin. The old `seed_accounts.php` and `official_accounts.php` were removed because they held real passwords; those passwords are still in git history, so on live run `php tools/check-default-passwords.php` (lists usernames only) and change any it reports.
- To sign in to the portal locally you need a **student** account that exists in your local SMS 2 database (for example a demo student) and the portal's API client registered in SMS 2.

## Run it locally (XAMPP on Windows)

1. SMS 2 and the portal sit side by side under `A:\xampp_new\htdocs`. PHP is `A:\xampp_new\php\php.exe`, MySQL is under `A:\xampp_new\mysql`. A harmless "Module openssl is already loaded" warning prints on every PHP call.
2. In the SMS 2 folder register the portal's API client once: `php tools/register-api-client.php student-portal --name="Student Portal" --roles=student --redirect=<portal>/callback.php --webhook=<portal>/webhook.php`. It prints a client secret and a webhook secret.
3. Copy `config/local.example.php` to `config/local.php` (gitignored) and paste those two secrets, plus `PORTAL_SMS2_URL` and `PORTAL_PUBLIC_URL`. The `sms2_portal` database is created on first use.
4. Open the portal and sign in with a student account. For live notifications run `php tools/send-webhooks.php` (or `--loop`) in the SMS 2 folder.
5. Without SMS 2 running you can still check pages: start `php -S 127.0.0.1:8095 -t .` with a small mock API that returns the same response shapes as `api/v1` and set `PORTAL_API_URL` to it (use a throwaway script outside the repo, never commit it).

## Where things are

- `login.php`, `logout.php`, `callback.php`, `open.php`, `profile.php`, `webhook.php`, `announcement-image.php`: shared pages and endpoints.
- `index.php` is the Announcement Bulletin (home after sign-in); `dashboard.php` is the Dashboard; `notifications.php`.
- `src/core/bootstrap.php`: session, `portal_api()` (Bearer call to SMS 2, caches GETs), `portal_api_raw()`, tokens, portal DB. `src/core/layout.php`: header, sidebar, badges, notes, file picker, the "File too big?" guide. `src/core/home-summary.php`: Dashboard profile, adviser and section, announcement banner. `src/core/modules.php`: module registry.
- `errors/page.php` + `src/core/error-page.php`: branded error pages and crash handling (`PORTAL_DEBUG=1` shows PHP errors locally).
- `src/modules/<key>/module.php` is each module's contract (sidebar, actions, webhook events, notification text). CRAD is live; Registrar, Payment and Accreditation are stubs with `enabled => false`. Pages of a module live in `<key>/` (for CRAD: `crad/`), start with `require_once __DIR__ . '/../src/core/bootstrap.php';` and use links relative to the portal root (the layout sets `<base href>`).
- New design: `assets/css/daan.css` (bump its `?v=` in `src/core/layout.php`), `src/core/views/`, `src/modules/crad/step-track.php`; `PORTAL_NEW_DESIGN=0` turns it off.
- My Research (`crad/index.php`): cards in `src/modules/crad/research-cards.php`; each opens `crad/step.php?do=<key>&view=window` in a window (`assets/js/crad/research-window.js`, `src/modules/crad/step-window.php`). A step has one form file for both the page and the window; form scripts go in `assets/js/crad/step-forms.js`, not inline. A new process needs a card there, a place in the `rw-grid` areas of `daan.css`, and an entry in `nav` of `module.php`.
- `assets/css/portal.css` (bump the `?v=` in `src/core/layout.php` when it changes; `login.php` does not use it), `assets/js/`, `database/portal_db.sql`, `Dockerfile`, `.github/workflows/ci.yml`.
- The login, code and error pages use `assets/css/bcp-auth.css` and `assets/js/bcp-auth.js`. The same two files are in the SMS 2 repo and must stay identical: change one, copy it to the other, bump `?v=` in `login.php` and `src/core/error-page.php`. Colours are tokens at the top of `bcp-auth.css`.

## CI and release

- `.github/workflows/ci.yml` runs on every PR and push to `develop` and `main`: PHP 8.2 lint, secret check (no `config/local.php`, no hard-coded secrets, gitleaks) and a Docker build with a smoke test (login page renders, `config/`, `src/`, `database/`, `storage/` and `.md` are blocked, `webhook.php` rejects unsigned calls, PHP upload limits are 16M/20M). Required checks: "PHP lint (8.2)", "Secret check", "Docker build + smoke test".
- Flow: work branch → PR to `develop` (wait for CI) → PR `develop` → `main` → redeploy the portal on HostForge from `main` → check the login page and sign in once as a student. When SMS 2 changed too, redeploy SMS 2 first.

## Working on this machine (agent notes)

- `gh` is at `C:\Program Files\GitHub CLI\gh.exe` and is not on PATH; call it by full path (logged in as `khnny`).
- In PowerShell 5.1 a multi-line `git commit -m` with quotes breaks. Write the message to a file and use `git commit -F <file>`; the same for `gh pr create --body-file`.
- Python is not installed. Use PHP, Bash or PowerShell for scripts. Chrome is at `C:\Program Files\Google\Chrome\Application\chrome.exe` for headless screenshots (`--headless=new --screenshot=...`).
- The SMS 2 local folder usually has another branch checked out. Change it through `git worktree add` instead of switching branches there.
- Untracked `.vscode/` is the editor's; do not commit it. Git prints LF/CRLF warnings on Windows; they are harmless.
- Verify before claiming: lint changed PHP with `php -l`, screenshot UI changes (desktop 1440 and phone 390), and say plainly what was not tested.
