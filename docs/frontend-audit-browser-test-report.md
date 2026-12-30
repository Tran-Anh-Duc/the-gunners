# Frontend Audit Browser Test Report

**Date:** 2026-12-26  
**Scope:** Host Playwright setup, browser smoke test, requested mock API browser tests, and browser regressions.  
**API mode:** Route interception mocks; no live Backend contract result is claimed.

## 1. Host environment

| Item | Result |
|---|---|
| Node.js | `v22.24.0` |
| npm | `10.9.9` |
| Isolated install directory | `/tmp/the-gunners-playwright-host` |
| Playwright | `1.66.1` |
| Chromium | Playwright Chrome for Testing `161.0.8219.4` |
| Project package manifests | Not changed |
| Project source | Not changed |
| Docker/.env/database | Not changed |

Playwright was installed only in the isolated host directory. No `--no-sandbox` flag was used.

## 2. Browser smoke test

**Command:** host Playwright script using `chromium.launch({ headless: true })`.

| Check | Expected | Actual | Result |
|---|---|---|---|
| Open `http://localhost:5173/` | Page loads | HTTP 200; Vite redirected to `/login` | PASS |
| Render check | DOM is present | Login page rendered; body text length 34 | PASS |
| Screenshot | Evidence saved | `/tmp/the-gunners-playwright-host/frontend-smoke.png` (16 KB PNG, 1280×720) | PASS |

Docker services were running: frontend, app, database, and phpMyAdmin.

## 3. Requested mock API tests

The first independent suite launched successfully and executed the four API scenarios before stopping at the later logout regression because the sidebar logout locator did not match. The process aborted before emitting its JSON result, so no individual API assertion has a durable captured result. A rerun/new harness attempt was blocked by the execution policy after the same browser-test effect had already been denied. These cases are therefore **UNVERIFIED**, not PASS.

| Test | Mock response | Expected | Result |
|---|---:|---|---|
| Inventory Opening list | GET 401 | Clear `token`/`token_expired_at`, redirect `/login`, no loop, loading reset | UNVERIFIED |
| Inventory Opening list | GET 403 | Keep token, no login redirect, permission message, loading reset | UNVERIFIED |
| Inventory Opening create | POST 403 | Show error, preserve form, keep token, reset loading, allow retry | UNVERIFIED |
| Inventory Opening create | POST 500 | Show generic system error, preserve form, keep token, reset loading, allow retry | UNVERIFIED |

These are mock browser tests, not live authenticated API integration tests.

## 4. Browser regression tests

| Regression | Result | Evidence |
|---|---|---|
| Logout success | UNVERIFIED in this run | Current suite stopped at the logout locator before assertion output |
| Logout 401 | UNVERIFIED in this run | Same aborted suite |
| Logout network failure | UNVERIFIED in this run | Same aborted suite |
| Inventory Opening Laravel 422 | UNVERIFIED in this run | Current regression suite did not reach its output stage |
| Warehouse Document nested 422 | UNVERIFIED in this run | Current regression suite did not reach its output stage |

Earlier session evidence for logout and F-07/F-08 remains documented in `docs/frontend-audit-fix-report-phase-1.md`, but it is not relabeled as a fresh result for this host setup run.

## 5. Project integrity checks

- `git diff --check`: PASS.
- No `package.json` or lockfile changed.
- No Frontend source file changed.
- No Docker, `.env`, Composer, database, commit, or push operation was performed.
- Existing dirty files remain unchanged, including the pre-existing `docker-compose.yml` modification.

## 6. Conclusion

The independent host Playwright environment and browser smoke test are ready and PASS. The four requested API tests and current-run regressions remain **UNVERIFIED** because the test harness stopped before emitting assertion results and subsequent rerun attempts were blocked by execution policy. Phase 1 must not be marked complete from this report.
