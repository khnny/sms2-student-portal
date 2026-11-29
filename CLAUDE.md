# CLAUDE.md (Student Portal)

Read `docs/STATUS.md` first: architecture, environment variable names, deploy steps, branch workflow and the open task list for this repo and SMS 2 / CRAD (`khnny/sms2-capstone-v4`).

- This repo is an **API client** of SMS 2. It never connects to the SMS 2 database and never loads assets from SMS 2. Contract: `docs/INTEGRATION-API.md` in the SMS 2 repo. Module layout: `README.md`.
- Never push to `main`. Branch from `develop` (`portal/`, `integration/`, `docs/`) and open a PR to `develop`.
- Never commit secrets or `config/local.php`.
