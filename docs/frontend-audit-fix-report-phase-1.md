# Frontend Audit Fix Plan - Phase 1 Code Review

**Review type:** Read-only code review  
**Review date:** 2026-12-25  
**Scope:** Changes implemented for `F-01`, `F-02`, `F-07`, `F-08`, `F-11`, and `F-15`, plus regression review of the earlier Inventory Opening snapshot work.

## 1. Executive summary

The reviewed P1 changes are generally correct and preserve the existing Inventory Opening transaction and locking behavior. No source file was modified during this review.

**Conclusion: ACCEPT WITH CONDITIONS**

Conditions:

1. Complete browser/runtime tests for the full 401/403/422/500 mutation matrix.
2. Complete browser verification of the newly implemented field-level validation mapping.
3. Ensure every deployment environment supplies `VITE_API_URL`; the production build can still succeed while the application fails at runtime when the variable is absent.

## 2. Git and worktree review

### Commands and results

| Check | Result |
|---|---|
| `git status --short` | Worktree contains the prior Inventory Opening changes, the audit plan, and the P1 changes |
| `git diff --stat` | 15 tracked files changed; 404 insertions and 78 deletions in the combined worktree diff |
| `git diff --check` | Pass |
| `php artisan route:list --path=api/test` | No matching route |

### File classification

**Pre-existing changes from the earlier Inventory Opening implementation/audit planning:**

- `app/Http/Requests/StoreInventoryOpeningRequest.php`
- `app/Http/Requests/UpdateInventoryOpeningRequest.php`
- `app/Services/InventoryOpeningService.php`
- `tests/Feature/InventoryOpeningModuleTest.php`
- `frontend/src/types/inventoryOpening.ts`
- `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue` (mixed: prior snapshot changes plus P1 error/tenant changes)
- `docker-compose.yml`
- `bootstrap/cache/.gitignore`
- `docs/frontend-audit-fix-plan.md`

**P1 implementation changes:**

- `frontend/src/stores/auth.store.ts`
- `frontend/src/utils/axios.ts`
- `frontend/src/utils/notify.ts`
- `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue`
- `frontend/src/views/admin/WarehouseDocuments/WarehouseDocumentView.vue`
- `frontend/src/views/admin/users/UserListView.vue`
- `routes/api.php`
- `tests/Feature/ApiAuthenticationRouteTest.php`

**New files:** No new source file was created by the P1 implementation. The untracked `docs/frontend-audit-fix-plan.md` predates this review and belongs to the earlier documentation task. This review report is the only file created by this review.

No prior dirty file was reverted or overwritten.

## 3. Finding-by-finding review

### F-01 — `VITE_API_URL`

**Result: ACCEPT WITH CONDITION**

- Validation occurs during module evaluation in `frontend/src/utils/axios.ts:3-7`, before the Axios instance is created.
- The Vite production build itself is not blocked when the variable is absent; the generated application throws when the module is evaluated in the browser.
- Docker supplies `VITE_API_URL` through `docker-compose.yml` with default `http://localhost:18080/api`.
- Local startup using the blank `frontend/.env.example` now fails explicitly instead of silently sending relative requests to the frontend origin.
- The configured Docker build and frontend type-check passed.

**Residual risk:** Deployment systems that do not inject `VITE_API_URL` will produce a build artifact that fails at application startup. This is intentional fail-fast behavior, but deployment validation is still required.

### F-02 — Logout and JWT blacklist

**Result: ACCEPT WITH CONDITION**

- `frontend/src/stores/auth.store.ts:46-63` calls `logoutApi()` once per active logout operation.
- `isLoggingOut` is set before the request and prevents concurrent duplicate calls.
- Success, network failure, timeout, and 401 all reach `finally`, clear local state, and redirect to `/login`.
- `frontend/src/utils/axios.ts:34` excludes `auth/logout` from the generic 401 redirect path, avoiding an interceptor/store redirect race.
- Backend `AuthController::logout()` blacklists the bearer token.
- `tests/Feature/AuthFlowTest.php` verifies that `/api/auth/me` rejects the same token after logout.

**Residual risk:** If a timeout occurs after the Backend processed the request, the Frontend cannot know whether the token was blacklisted. If the request never reached Backend, the token remains valid until expiry. Browser-level verification of this scenario was not performed.

### F-11 — Tenant/business context

**Result: ACCEPT WITH CONDITION**

Actual mutation requests reviewed:

| Flow | Frontend request | `business_id` sent? |
|---|---|---|
| User create | `UserListView.vue:181-189` | No |
| User update | `UserListView.vue:192-204` | No |
| Inventory Opening create | `InventoryOpeningView.vue:211-218` | No |
| Inventory Opening update | `InventoryOpeningView.vue:220-224` | No |

The User form still retains `business_id` as display/state data at `UserListView.vue:62,168,281,372`, and `CreateUserRequest` still declares it as optional. However, the actual create payload omits it and the update payload also omits it.

Backend tenant resolution is performed by:

- `JwtMiddleware.php:31-68`, which loads the JWT business membership and binds `jwt_active_membership` and `jwt_business_id`.
- `BaseBusinessRequest`, which resolves the business from trusted request context when the client omits the field.
- `BusinessContext`, which rejects a conflicting requested business and verifies membership.

`JwtTenantContextRegressionTest` and the focused regression suite pass.

**Residual risk:** No Frontend business-switching flow was found. If a user changes business, the JWT must be reissued/refreshed with the new business context; merely changing UI state would not switch Backend tenant context. The current change does not introduce a bypass.

### F-15 — Public `/api/test`

**Result: ACCEPT**

- The route and unused `TestController` import were removed from `routes/api.php`.
- `php artisan route:list --path=api/test` reports no matching route.
- `ApiAuthenticationRouteTest::test_debug_test_route_is_not_registered()` explicitly asserts that the route URI is absent.
- The focused route test passed.

The regression test checks non-registration, which is stronger than checking only that the endpoint rejects unauthenticated access.

### F-07 — Inventory Opening mutation errors

**Result: ACCEPT — field-level mapping verified**

- `InventoryOpeningView.vue:207-237` now catches rejected create/update requests.
- The form is not reset in the failure path, so entered values remain available.
- `submitLoading` is always reset in `finally`.
- `normalizeApiError()` now accepts both Laravel validation envelopes used by this project: top-level `errors` and validation fields under `data`.
- Multiple messages are preserved per field and bracket paths are normalized to dot paths.
- Known 422 fields are mapped to Element Plus `el-form-item` error bindings; unmapped fields still produce a general notification.
- Editing a field clears only that field's server error, and opening a new form clears all prior errors.
- 401, 403, and 500 responses receive a user-facing fallback message.
- The payload remains server-authoritative and does not send Product/Unit snapshot fields or `business_id`.

**Root cause fixed:** the view previously delegated all rejected requests to a single-message helper and had no server-error state associated with form fields.

Browser verification confirmed multiple field messages, preserved form data after failure, and clearing only the edited field. Backend 401/403 responses commonly use an `error` property rather than `message`; the shared normalizer supports that property.

### F-08 — Warehouse Document mutation errors

**Result: ACCEPT — field-level mapping verified**

- `WarehouseDocumentView.vue:283-333` now uses `submitLoading`, preventing duplicate submit clicks through the existing button binding.
- Errors are shown through `ElMessage`.
- Form state is preserved when create/update rejects because the close/reset path runs only after success.
- `submitLoading` is reset in `finally`.
- The request payload and document lifecycle calls were not changed by this P1 patch.
- Document-level 422 fields are mapped to their matching form items.
- Nested `details.N.field` errors are associated with stable per-row `clientKey` values, so deleting or reordering rows does not transfer an old error to another row.
- New rows do not inherit old server errors; removing a row removes its associated errors.
- Multiple messages per field are displayed together, and editing a field clears only that field's error.

**Root cause fixed:** the view previously had only general notification handling and indexed detail rows directly without a server-error mapping layer.

Browser verification confirmed document-level and nested detail-line errors, row-specific clearing, and preservation of remaining row errors after deletion. 401/403 responses are normalized from either `message` or `error`.

## 4. Inventory Opening regression review

The prior server-authoritative snapshot implementation remains intact:

- Create resolves Product and default Unit from the current business in `InventoryOpeningService.php:127-128,306-322`.
- Update preserves the existing snapshot when Product is unchanged.
- Update resolves a new snapshot when Product changes.
- Legacy client snapshot fields remain accepted for compatibility but are ignored by the service authority.
- Create and update remain wrapped in `DB::transaction()` at `InventoryOpeningService.php:111` and `146`.
- Lock order remains stock keys first, then Inventory Opening rows at lines `117-118` and `164-165`.
- Movement reversal/replacement, ledger synchronization, and stock snapshot rebuild logic remain in place.

The focused Inventory Opening and security regression suite passed:

**46 tests, 244 assertions — pass**

This includes same-Product snapshot preservation, Product-change snapshot resolution, rollback behavior, movement behavior, and tenant cases.

## 5. Validation performed

- Frontend `vue-tsc --build`: pass.
- Focused PHP regression suite: **46 passed, 244 assertions**.
- Full PHPUnit run previously completed: **118 passed, 542 assertions**.
- `git diff --check`: pass.
- `php artisan route:list --path=api/test`: no route found.
- Browser logout checks: **3/3 pass** (success, 401, and network failure); each issued exactly one logout request, redirected to `/login`, and cleared both local-storage keys.
- Missing `VITE_API_URL` browser check: **pass**; the production build completed, then browser startup raised `VITE_API_URL must be configured before starting the frontend.`
- Frontend production build after field-error implementation: **pass**; type-check also passed.
- `git diff --check` after field-error implementation: **pass**.
- Temporary Playwright browser validation script: **pass**; Inventory Opening mapped multiple field messages and cleared only the edited field while preserving the form, and Warehouse Document mapped document/detail errors, cleared only the edited row field, and preserved remaining row errors after deletion.
- Host Playwright suite: **9/9 pass**. Evidence JSON: `/tmp/the-gunners-playwright-host/final-browser-results.json`.

The 9/9 host browser suite covered GET 401, GET 403, POST 403, POST 500, Logout success, Logout 401, Logout network failure, F-07 Inventory Opening 422, and F-08 Warehouse Document 422. These are route-interception browser tests, not live authenticated Backend integration tests.

## 6. Interim decision (superseded by Section 10)

**ACCEPT WITH CONDITIONS**

The reviewed changes do not show a confirmed security regression or Inventory Opening regression. The requested mock browser matrix now passes 9/9, including the full business API 401/403/500 cases and prior logout/F-07/F-08 regressions. Remaining conditions are deployment-specific `VITE_API_URL`/CORS verification and unresolved findings explicitly deferred to Phase 2.

## 7. Final Phase 1 exit audit

### 7.1 Finding status inventory

| Finding | Status | Evidence / rationale |
|---|---|---|
| F-01 | PARTIALLY FIXED | Startup fail-fast exists and missing-URL browser behavior was verified; deployment environments still require explicit `VITE_API_URL` verification. |
| F-02 | FIXED | Logout calls the Backend once, clears local state on success/401/network failure, and prior browser regression plus Backend blacklist tests passed. |
| F-03 | DEFERRED TO PHASE 2 | Permission-aware Frontend routing/menu behavior was not in the implementation scope. Backend authorization remains the boundary. |
| F-04 | DEFERRED TO PHASE 2 | Pagination reset was not changed in this phase. |
| F-05 | STILL EXISTS | Delete controls remain incomplete/no-op in affected Frontend flows; no delete implementation was added. |
| F-06 | STILL EXISTS | Inventory Opening DELETE remains a success-shaped Backend no-op; intentionally not changed in this phase. |
| F-07 | FIXED | Field-level Laravel 422 mapping, multiple messages, preservation, clear behavior, and browser verification passed. |
| F-08 | FIXED | Document and nested detail 422 mapping using stable `clientKey`, row deletion behavior, preservation, and browser verification passed. |
| F-09 | STILL EXISTS | Remote option loading/error handling remains inconsistent; this phase did not complete the shared selector error-state work. |
| F-10 | STILL EXISTS | Delete confirmation/loading/refresh lifecycle remains incomplete because the underlying delete workflows remain incomplete. |
| F-11 | PARTIALLY FIXED | User and Inventory Opening mutation payloads no longer send `business_id`; Frontend business switching and deployment-wide tenant context remain unverified. |
| F-12 | DEFERRED TO PHASE 2 | Login field validation was not changed in this phase. |
| F-13 | STILL EXISTS | Empty/duplicate Product API module remains. |
| F-14 | STILL EXISTS | Several fetch/detail handlers still rely on console-only error handling. |
| F-15 | FIXED | `/api/test` is removed, route listing finds no match, and the explicit regression test passes. |
| F-16 | UNVERIFIED | Rate limiting was not proven from the current runtime/gateway configuration. |
| F-17 | DEFERRED TO PHASE 2 | Stock/Movement read API remains a scope decision, not a Phase 1 fix. |
| F-18 | DEFERRED TO PHASE 2 | Sort allowlist hardening was not changed in this phase. |
| H-01 | FIXED WITH RESIDUAL RISK | Inventory snapshot authority and regression coverage pass; live Product Options response capture remains outstanding. |
| H-02 | PARTIALLY FIXED / UNVERIFIED | User role/ownership flow was not fully verified and remains outside this phase. |
| H-03 | STILL EXISTS | Tracked by F-05. |
| H-04 | STILL EXISTS | Tracked by F-06. |
| H-05 | DEFERRED TO PHASE 2 | Tracked by F-18. |

### 7.2 Browser HTTP error verification

| Test case | Method | Expected | Actual | Result |
|---|---|---|---|---|
| Business API 401 read | Playwright interception of `GET http://localhost:18080/api/inventory-openings**` | Redirect to `/login`, clear both auth keys, no loop, loading reset | One request; redirect occurred; `token` and `token_expired_at` were cleared | PASS |
| Business API 403 read | Playwright interception of `GET http://localhost:18080/api/inventory-openings**` | Stay authenticated, no login redirect, permission message, loading reset | One request; token retained; no login redirect; permission message shown; loading reset | PASS |
| Business API 403 write | Playwright interception of Inventory Opening POST | Preserve form, show permission error, reset loading, no logout, allow retry | Two POST attempts plus initial list GET; token/form retained; error shown; loading reset; retry issued | PASS |
| Business API 500 write | Playwright interception of Inventory Opening POST | Preserve form, show generic system error, reset loading, allow retry, no logout | Two POST attempts plus initial list GET; token/form retained; system error shown; loading reset; retry issued | PASS |

These are mock API browser results using Playwright route interception, not live authenticated Backend integration results.

### 7.3 Browser regression evidence

- Logout success, logout 401, and logout network failure: **PASS**, exactly one logout request each, redirect to `/login`, and removal of `token` and `token_expired_at`.
- F-07 422: **PASS**, multiple field messages, multiple messages on one field, preservation after failure, and field-specific clearing.
- F-08 422: **PASS**, document-level and nested detail errors, stable row association after deletion, field-specific clearing, and preserved remaining-row errors.
- Missing `VITE_API_URL`: verified to fail explicitly at browser startup.
- JSON evidence: `/tmp/the-gunners-playwright-host/final-browser-results.json`.

### 7.4 Final technical checks

| Check | Result |
|---|---|
| `docker compose exec frontend npm run type-check` | PASS |
| `docker compose exec frontend npm run build` | PASS |
| `docker compose exec app php artisan test` | PASS — 118 tests, 542 assertions |
| Focused auth/inventory/warehouse suite | PASS — 67 tests, 349 assertions |
| `docker compose exec app php artisan route:list --path=api/test` | PASS — no matching route |
| `git diff --check` | PASS |
| Dependency manifests changed | No |
| Database schema/data changed by this audit | No evidence |
| Browser 401/403/500 mock matrix | PASS — 4/4 |
| Browser regression suite | PASS — 9/9 |

`docker-compose.yml` is already dirty in the worktree and was not changed during this final audit. No package manifest, lockfile, `.env`, database migration, commit, or push was performed.

### 7.5 Remaining issues and Phase 2

The confirmed remaining issues are F-05/F-06 delete behavior, F-09/F-10/F-14 inconsistent error and delete lifecycle handling, and F-13 duplicate Product API module. Deferred scope includes F-03, F-04, F-12, F-17, and F-18/H-05. F-16 and part of F-11/H-02 remain unverified.

Recommended Phase 2 order:

1. **P1/P0 safety and data integrity:** F-05/F-06 delete semantics, confirmation, reversal/audit policy, and false-success removal.
2. **P2 runtime reliability:** F-09/F-10/F-14 shared loading/error handling and delete lifecycle states.
3. **P2 authorization and authentication hardening:** F-03 permission-aware UX, F-12 login validation, F-16 rate-limit verification.
4. **P2 contract hardening:** F-18/H-05 sort allowlists, H-02 ownership integration, and H-01 Product Options response contract.
5. **P3 scope and maintainability:** F-04 pagination reset, F-13 duplicate Product API cleanup, and F-17 Stock/Movement read integration after scope approval.

Deployment owners must still verify `VITE_API_URL`, CORS, and business-switching behavior before production. Those are release conditions, not missing mock browser tests.

## 8. Final acceptance decision

**COMPLETED WITH CONDITIONS**

The Phase 1 implementation scope is verified: the 9/9 mock browser suite passes, F-02/F-07/F-08/F-15 are fixed, and the required regression suites pass. It is not marked plain `COMPLETED` because F-01 deployment injection/CORS and F-11 business-switching behavior remain environment-dependent, while F-16/H-02 remain unverified and F-05/F-06 remain unresolved findings tracked for Phase 2.

## 9. Complete FE–BE API mapping

The Backend route inventory was obtained with `php artisan route:list --path=api --json`. FE paths are relative to `frontend/src`.

| Module | FE API | BE Route | Request Match | Response Match | Status | Findings |
|---|---|---|---|---|---|---|
| Authentication | `api/auth.api.ts:6-10` | `POST api/auth/login`; `POST api/auth/logout` | Login sends email/password; logout has no payload. | Login reads `data.access_token`; logout only uses success/rejection. | PARTIAL | Logout blacklist is integrated and tested. `GET /auth/me` and register have no FE integration. |
| Categories | `api/category.api.ts:8-20` | `GET/POST api/categories`; `GET/PUT api/categories/{id}` | Typed query/form payloads are passed through Axios. | Expects `ApiResponse<T>.data`; list expects items/pagination. | MATCH | Backend DELETE has no FE API/action. |
| Customers | `api/customer.api.ts:8-23` | `GET/POST api/customers`; `GET/PUT api/customers/{id}` | Typed CRUD fields are passed directly. | Expects standard envelope and typed list data. | MATCH | Backend DELETE is not integrated; live resource capture is absent. |
| Inventory Opening | `api/inventoryOpening.api.ts:13-27` | `GET/POST api/inventory-openings`; `GET/PUT api/inventory-openings/{id}` | Create/update omit `business_id`, Product/Unit snapshots, and send current form fields. | FE expects grouped `data.items`; Backend tests confirm authoritative snapshots. | PARTIAL | Backend DELETE remains a success-shaped no-op; no FE delete API. Live list envelope/sort allowlist remains unverified. |
| Products | `api/product.api.ts:14-33` | `GET/POST api/products`; `GET/PUT api/products/{id}` | Selector appends `is_option=1`; CRUD payloads are typed. | List expects items/pagination; options expects `data` array. | PARTIAL | Raw options response is not live-captured; `products.api.ts` is an empty duplicate; DELETE is not integrated. |
| Suppliers | `api/supplier.api.ts:8-18` | `GET/POST api/suppliers`; `GET/PUT api/suppliers/{id}` | Typed query/form fields pass directly. | Standard envelope and typed list data expected. | MATCH | Backend DELETE is not integrated; live resource capture is absent. |
| Units | `api/unit.api.ts:8-19` | `GET/POST api/units`; `GET/PUT api/units/{id}` | Typed query/form fields pass directly. | Standard envelope and typed list data expected. | MATCH | Backend DELETE is not integrated. |
| Users | `api/user.api.ts:15-27` | `GET/POST api/users`; `GET/PUT api/users/{id}` | Current create/update payloads omit client `business_id`. | Standard envelope and typed user/list data expected. | PARTIAL | Ownership PATCH and DELETE have no FE integration; H-02 remains unverified. |
| Warehouses | `api/warehouse.api.ts:8-30` | `GET/POST api/warehouses`; `GET/PUT api/warehouses/{id}` | Selector appends `is_option=1`; CRUD fields pass directly. | Options expects a simple `data` array; lists expect pagination. | PARTIAL | Backend DELETE is not integrated; live option/list shape is not captured. |
| Warehouse Documents | `api/warehouseDocument.api.ts:13-24` | `GET/POST api/warehouse-documents`; `GET/PUT api/warehouse-documents/{id}` | Nested payload excludes local `clientKey`; document lifecycle payload is preserved. | Expects document `data`, nested details, and list items/pagination. | PARTIAL | Backend cancel/confirm/delete have no FE API integration. Nested 422 mapping is browser-verified; live success envelope is not. |
| Empty Product module | `api/products.api.ts` | No request | No request | No response | NOT INTEGRATED | Empty duplicate can cause incorrect imports or future divergence. |

### Backend routes without Frontend integration

- `POST api/auth/register` and `GET api/auth/me`
- DELETE routes for categories, customers, inventory openings, products, suppliers, units, users, warehouses, and warehouse documents
- `PATCH api/users/{id}/ownership`
- `POST api/warehouse-documents/{id}/cancel`
- `POST api/warehouse-documents/{id}/confirm`
- Stock/Movement read APIs were not found in the Backend route inventory or Frontend API modules.

These are scope gaps unless the product requires the corresponding UI. Delete and document lifecycle endpoints require explicit product, authorization, and audit decisions before integration.

## 10. Reconciled final status

The earlier “Not performed” list is superseded by this table:

| Finding | Final status | Evidence |
|---|---|---|
| F-01 | PARTIALLY FIXED | Fail-fast and missing-variable browser behavior pass; deployment injection/CORS remains unverified. |
| F-02 | FIXED | One logout request, local cleanup on success/401/network failure, Backend blacklist tests, and prior browser regression pass. |
| F-03 | DEFERRED TO PHASE 2 | Permission-aware FE routing/menu not changed. |
| F-04 | DEFERRED TO PHASE 2 | Pagination reset not changed. |
| F-05 | STILL EXISTS | Delete controls remain no-op/log-only. |
| F-06 | STILL EXISTS | Inventory Opening DELETE remains success-shaped without mutation. |
| F-07 | FIXED | Multiple Laravel 422 messages, field mapping, field-specific clear, and preservation browser checks pass. |
| F-08 | FIXED | Document/nested detail mapping, stable row association, deletion preservation, and field-specific clear browser checks pass. |
| F-09 | STILL EXISTS | Remote option loading/error handling remains inconsistent. |
| F-10 | STILL EXISTS | Delete confirmation/loading/refresh lifecycle remains incomplete. |
| F-11 | PARTIALLY FIXED | Mutation payloads omit `business_id`; business switching/deployment context remains unverified. |
| F-12 | DEFERRED TO PHASE 2 | Login field validation not changed. |
| F-13 | STILL EXISTS | Empty duplicate Product API module remains. |
| F-14 | STILL EXISTS | Console-only fetch/error handlers remain. |
| F-15 | FIXED | Route removed and explicit regression test passes. |
| F-16 | UNVERIFIED | Rate limiting not proven from runtime/gateway configuration. |
| F-17 | DEFERRED TO PHASE 2 | Stock/Movement read integration remains a scope decision. |
| F-18 | DEFERRED TO PHASE 2 | Sort allowlist hardening not changed. |
| H-01 | FIXED WITH RESIDUAL RISK | Snapshot authority/regression tests pass; live Product Options envelope remains unverified. |
| H-02 | PARTIALLY FIXED / UNVERIFIED | Ownership FE flow not fully integrated or verified. |
| H-03 | STILL EXISTS | Tracked by F-05. |
| H-04 | STILL EXISTS | Tracked by F-06. |
| H-05 | DEFERRED TO PHASE 2 | Tracked by F-18. |

### Final assessment

**NOT SAFE**

This is the repository-level assessment, not only the implemented fixes. Phase 1 is **COMPLETED WITH CONDITIONS**: all requested mock browser cases pass 9/9 and the implemented Phase 1 fixes have regression evidence, but F-05/F-06 remain High findings in the repository, F-01/F-11 retain deployment/tenant-context conditions, and F-16/H-02 remain unverified. These conditions are explicitly transferred to the Phase 2/release-risk register.
