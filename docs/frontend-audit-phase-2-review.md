# Phase 2 Read-only Frontend–Backend Audit

**Repository:** `Tran-Anh-Duc/the-gunners`  
**Audit type:** Read-only source and test review  
**Scope:** Phase 1 findings `F-01`–`F-18`, historical findings `H-01`–`H-05`, with deep trace of `F-05`/`F-06`  
**Date:** 2026-12-28

## 1. Executive summary

Phase 1 fixes are present in the current source, but the repository is **NOT SAFE FOR PRODUCTION**. The highest-risk unresolved issue is delete/data-integrity behavior:

- `F-05/H-03`: visible Frontend delete actions for Users, Warehouses and Warehouse Documents are log-only; no request, confirmation, feedback, loading state or refresh occurs.
- `F-06/H-04`: `DELETE /api/inventory-openings/{id}` is authorized and returns `delete_success`, but the controller does not mutate data. Inventory Opening has no Frontend delete API.

Other confirmed gaps remain in pagination reset, option-loader error handling, generic fetch error UX, duplicate Product API module and unrestricted dynamic sorting. Auth logout, server-authoritative Inventory Opening snapshots, field-level 422 mapping and `/api/test` removal have source and automated evidence, but several deployment/runtime contracts remain unverified.

Evidence is deliberately separated:

| Evidence type | Meaning in this report |
|---|---|
| Source | Current repository implementation inspected directly; strongest evidence for actual code paths |
| Automated | Existing PHPUnit/browser artifacts referenced by the repository reports; browser artifact is route-interception/mock evidence |
| Live runtime | Authenticated request against a running deployed/backend environment; no new live test was run in this read-only audit |

## 2. Finding matrix

| Finding | Severity | Status | Source evidence | Automated evidence | Live runtime evidence |
|---|---|---|---|---|---|
| F-01 | High | PARTIALLY FIXED | `frontend/src/utils/axios.ts:3-7` fails fast when `VITE_API_URL` is absent | Phase 1 reports missing-variable browser check and build/type-check pass | Deployment injection, CORS and production startup UNVERIFIED |
| F-02 | High | FIXED | `frontend/src/stores/auth.store.ts:46-63`; `frontend/src/utils/axios.ts:34-42`; Backend logout blacklist | `tests/Feature/AuthFlowTest.php:122-150`; Phase 1 records 3 logout mock tests passing | Live timeout/blacklist outcome and deployed auth flow UNVERIFIED |
| F-03 | Medium | DEFERRED | `frontend/src/router/guards.ts:4-28` checks token/expiry only; no permission matrix | No permission-aware FE test found | UNVERIFIED |
| F-04 | Low | STILL EXISTS | `frontend/src/views/admin/users/UserListView.vue:127-132` resets filters but not `pagination.page` | No regression test found | UNVERIFIED |
| F-05 | High | STILL EXISTS | Delete handlers are log-only in `UserListView.vue:139-152`, `WarehouseListView.vue:64-77`, `WarehouseDocumentView.vue:209-211`; Inventory Opening warns at `InventoryOpeningView.vue:285-287` | Backend delete tests exist, but no FE delete-flow test | UNVERIFIED |
| F-06 | High | STILL EXISTS | `InventoryOpeningController.php:81-90` returns success without service call; `inventoryOpening.api.ts:1-28` has no delete method | No direct Inventory Opening DELETE regression test | UNVERIFIED |
| F-07 | High | FIXED | `InventoryOpeningView.vue:142-163,250-277`; shared `normalizeApiError` | Phase 1 records F-07 mock browser validation PASS and backend regression coverage | Live Laravel 422 integration UNVERIFIED |
| F-08 | High | FIXED | `WarehouseDocumentView.vue:105-155,367-414`; stable `clientKey` row association | Phase 1 records nested 422 mock browser PASS | Live Laravel nested 422 integration UNVERIFIED |
| F-09 | Medium | PARTIALLY FIXED | Warehouse Document loaders catch/log; Inventory Opening loaders use `try/finally` without `catch` at `InventoryOpeningView.vue:205-231` | No selector failure regression found | UNVERIFIED |
| F-10 | Medium | STILL EXISTS | Delete lifecycle is absent because handlers are no-op; same files as F-05 | No FE confirmation/loading/refresh test | UNVERIFIED |
| F-11 | High | PARTIALLY FIXED | Mutation payloads omit `business_id` in `UserListView.vue:177-205` and `InventoryOpeningView.vue:250-269`; form state still retains business fields | Tenant regression tests pass per Phase 1 | Business switching and deployed tenant context UNVERIFIED |
| F-12 | Medium | DEFERRED | `frontend/src/views/auth/LoginView.vue:10-61` has no required/field-level validation | Backend `AuthFlowTest` covers auth behavior, not FE validation | UNVERIFIED |
| F-13 | Low | STILL EXISTS | `frontend/src/api/products.api.ts` is empty; implementation is `frontend/src/api/product.api.ts:11-35` | No module hygiene test | UNVERIFIED |
| F-14 | Low | STILL EXISTS | Console-only errors remain in `UserListView.vue:115-119,155-174` and `WarehouseDocumentView.vue:258-276,346-365` | No comprehensive fetch-error UI test | UNVERIFIED |
| F-15 | High | FIXED | `/api/test` absent from `routes/api.php` | `ApiAuthenticationRouteTest.php:38-44`; route-list evidence in Phase 1 | Deployment route parity UNVERIFIED |
| F-16 | Medium | UNVERIFIED | Public auth routes in `routes/api.php:14-22`; no explicit throttle shown in `bootstrap/app.php:18-30` | No rate-limit test found | Gateway/global limiter UNVERIFIED |
| F-17 | Medium | DEFERRED | No Stock/Movement read routes in `routes/api.php`; no FE module | No test because scope is not implemented | UNVERIFIED |
| F-18 | Medium | DEFERRED | `HasApiPagination.php:41-53` passes request `sort_by` directly to `orderBy`; requests validate string, not allowlist | No invalid-sort/allowlist test found | UNVERIFIED |
| H-01 | Medium | FIXED WITH RESIDUAL RISK | `InventoryOpeningService.php:306-322` resolves Product/Unit snapshot server-side | Inventory Opening regression suite covers authority/preservation/replacement | Product Options HTTP envelope UNVERIFIED |
| H-02 | Medium | PARTIALLY FIXED | Backend ownership route exists; `frontend/src/api/user.api.ts:14-30` has no ownership wrapper/flow | Backend ownership authorization regression exists | FE ownership workflow UNVERIFIED |
| H-03 | High | STILL EXISTS | Duplicate of F-05 | Same as F-05 | UNVERIFIED |
| H-04 | High | STILL EXISTS | Duplicate of F-06 | No direct DELETE regression | UNVERIFIED |
| H-05 | Medium | DEFERRED | Duplicate of F-18; dynamic `orderBy` remains | No allowlist test | UNVERIFIED |

## 3. F-05/F-06 deep dive

### 3.1 Frontend → API

The Frontend renders delete actions but does not implement them:

- `frontend/src/views/admin/users/UserListView.vue:18-26,139-152`: action is visible; handler only logs the row.
- `frontend/src/views/admin/Warehouses/WarehouseListView.vue:20-30,64-77`: action is visible; handler only logs the row.
- `frontend/src/views/admin/WarehouseDocuments/WarehouseDocumentView.vue:43-52,203-212`: action is visible; handler only logs the row.
- `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue:285-287`: warning states deletion is not implemented.
- `frontend/src/api/warehouseDocument.api.ts:1-31` and `frontend/src/api/inventoryOpening.api.ts:1-28` expose no delete method. The same absence applies to the other listed resource API modules.

Therefore no Frontend request, payload, confirmation, per-row loading state, error mapping or list refresh occurs. This is a confirmed Frontend bug, independent of whether a Backend delete contract exists.

### 3.2 API route → controller

Backend delete routes are registered under JWT and permission middleware:

- Users: `routes/api.php:26-32`
- Warehouses: `routes/api.php:43-48`
- Warehouse Documents: `routes/api.php:83-90`
- Inventory Openings: `routes/api.php:93-98`

For normal CRUD resources, controllers delegate to service deletion. For example, `WarehouseDocumentController::destroy()` at `app/Http/Controllers/Api/WarehouseDocumentController.php:103-111` calls `WarehouseDocumentService::delete()`.

Inventory Opening is different: `app/Http/Controllers/Api/InventoryOpeningController.php:81-90` returns:

```php
delete_success, []
```

without calling `InventoryOpeningService`, repository or model. This is a confirmed success-shaped no-op.

### 3.3 Service → repository → model → database

The generic path is tenant-scoped:

- `app/Services/BaseBusinessCrudService.php:215-224` resolves the active business, finds the record through the business-scoped repository, calls `deleteRecord()`, then returns the record.
- `app/Repositories/BaseBusinessRepository.php:53-57` applies `where('business_id', $businessId)`.
- `BaseBusinessRepository::deleteRecord()` calls Eloquent `delete()`, so model `SoftDeletes` determines physical behavior.
- `WarehouseDocument` uses this generic path; `WarehouseDocumentModuleRegressionTest.php:343-357` verifies soft deletion and a subsequent 404.
- User deletion is specialized in `app/Services/UserService.php:218-240` to remove memberships and delete only when no memberships remain; `UserManagementFlowTest.php:110-147` covers the multi-business behavior.

Inventory Opening has `SoftDeletes` in `app/Models/InventoryOpening.php:7-11`, but its controller never reaches the service/repository. Its migration (`database/migrations/2026_04_29_000100_create_inventory_openings_table.php:16-34`) also shows:

- restrictive warehouse/product/unit/user foreign keys;
- soft-delete column;
- unique business/warehouse/product key;
- inventory opening fields that are the source for stock movements.

`InventoryOpeningService::create()` and `update()` at `app/Services/InventoryOpeningService.php:105-237` create/reverse/synchronize stock movements and snapshots. No delete/reversal method exists in that service. Consequently, implementing deletion blindly could violate ledger, snapshot, audit and opening uniqueness invariants.

### 3.4 Data-integrity risk and required decision

`F-06` is not merely a missing CRUD call. An opening creates an operational stock movement and updates an inventory snapshot. A safe policy must decide whether an opening is:

1. immutable after operational movement;
2. soft-deletable only before downstream movement;
3. cancelled through an auditable reversal movement; or
4. hidden/disabled at API level until a lifecycle contract is approved.

The current source proves no policy implementation for DELETE. The correct Phase 2 implementation must be preceded by a business decision and tests for movement reversal, idempotency, concurrency, tenant isolation, audit history and retry behavior.

### 3.5 Current evidence conclusion

| Question | Result |
|---|---|
| Does the FE delete button issue a request? | No; source proves log-only/no-op |
| Do normal Backend delete routes mutate data? | Yes for covered generic resources; Warehouse Document soft-delete is tested |
| Does Inventory Opening DELETE mutate data? | No; source proves success-shaped controller stub |
| Is Inventory Opening ledger-safe deletion implemented? | No; no service/reversal/delete path found |
| Is the FE delete behavior browser-tested? | No |
| Is live authenticated delete behavior tested? | No |

## 4. API and lifecycle gaps

Backend routes without current Frontend integration include:

- `POST /api/auth/register`, `GET /api/auth/me`
- DELETE routes for categories, customers, products, suppliers, units, users, warehouses, warehouse documents and inventory openings
- `PATCH /api/users/{id}/ownership`
- `POST /api/warehouse-documents/{id}/confirm`
- `POST /api/warehouse-documents/{id}/cancel`
- Stock/Movement read endpoints, which are absent rather than merely unintegrated

The absence is not automatically a defect for out-of-scope product capabilities. It is a confirmed integration gap wherever the UI exposes the corresponding action, especially delete controls.

## 5. Risk assessment

| Risk | Severity | Impact | Evidence state | Mitigation direction |
|---|---|---|---|---|
| Inventory Opening false-success DELETE | High | Client believes data was deleted while opening/movement/snapshot remain | Confirmed source | Remove/disable route or implement approved auditable lifecycle |
| Visible delete actions do nothing | High | User state and UI expectation diverge; no audit feedback | Confirmed source | Hide until contract exists or implement confirmation/API/loading/error/refresh |
| Unrestricted dynamic sorting | Medium | Unsupported columns, inconsistent behavior, possible identifier injection risk | Confirmed source | Per-resource backend allowlists and tests |
| Tenant switching context | High | UI business state could diverge from JWT tenant context | Partial source/test evidence | Define switch/reissue contract and live multi-business test |
| Auth rate limiting | Medium | Brute-force protection not established | Unverified source/runtime | Inspect Laravel/global gateway limiter and run bounded test |
| Silent selector/list failures | Medium/Low | Empty and failed states indistinguishable; unhandled rejection risk | Confirmed source | Shared error/loading state and UI tests |
| Deployment API URL/CORS | High | Build succeeds but app cannot initialize or call API | Partial source evidence | Deployment smoke test with production-like env |
| Product Options envelope | Medium | Selector mapping may fail if raw response differs from type assumption | Residual risk | Capture live authenticated response and contract test |

## 6. Phase 2 implementation plan

### Phase 2A — Delete and inventory integrity (highest priority)

**Findings:** `F-05`, `F-06`, `H-03`, `H-04`, `F-10`.

1. Decide delete policy for each resource, explicitly separating generic soft-delete from inventory ledger reversal.
2. For Inventory Opening, define whether DELETE is forbidden, pre-movement only, or an audited reversal/cancellation operation.
3. Remove success-shaped behavior if no operation is supported.
4. Integrate only approved Frontend actions with confirmation, authorization-aware handling, row loading, retry-safe errors and refresh.
5. Preserve business scope and test cross-tenant IDs as 404/403 according to existing contract.

**Likely files:** `routes/api.php`, `InventoryOpeningController.php`, `InventoryOpeningService.php`, inventory repositories/models, warehouse/user/document services as required, corresponding API modules and views, and feature/browser regression tests.

**Acceptance tests:** no-op DELETE cannot return success; approved delete changes expected persistence; movement/reversal and stock snapshots remain consistent; repeated requests are idempotent; concurrent updates are safe; UI never reports success without a committed response.

### Phase 2B — Error/loading and lifecycle consistency

**Findings:** `F-09`, `F-14`, remaining `F-10`.

Standardize fetch and option-loader state, user-facing error messages, retry behavior, and cancellation/unmount handling. Add tests for 401/403/422/500/network failure and ensure data/form state preservation.

### Phase 2C — Authorization and auth hardening

**Findings:** `F-03`, `F-12`, `F-16`, `H-02`.

Define the permission context exposed to Frontend, add login field validation, verify Laravel and gateway rate limiting, and implement/explicitly defer ownership UI. Backend authorization remains authoritative.

### Phase 2D — Contract hardening

**Findings:** `F-01`, `F-11`, `F-18`, `H-01`, `H-05`.

Add deployment startup/CORS checks, document tenant switching/reissue behavior, allowlist sort fields per resource, and capture Product Options response shape with an automated contract test.

### Phase 2E — Scope and maintainability

**Findings:** `F-04`, `F-13`, `F-17`.

Reset pagination on all filter resets, select one canonical Product API module, and decide whether Stock/Movement read APIs belong in product scope before designing routes or UI.

## 7. Recommended regression matrix

| Area | Required regression |
|---|---|
| Inventory Opening delete/lifecycle | create/update/delete-or-reject, reversal, stock aggregate, movement ledger, idempotency, concurrency, soft-delete visibility, cross-tenant access |
| Generic delete UI | confirmation, permission denial, server error, retry, row loading, refresh, no false success |
| Warehouse Document | draft/confirmed/cancelled delete policy, movement side effects, lifecycle endpoint integration |
| Tenant/auth | two businesses, expired token, 401/403 distinction, ownership permissions, business switch |
| Validation/error UX | field-level 422, nested rows after add/remove/reorder, 403/500/network, preserved form |
| List contracts | pagination reset, invalid sort rejection/allowlist, option response envelope |
| Deployment | missing `VITE_API_URL`, CORS, authenticated API smoke against production-like configuration |

## 8. Overall assessment

**Phase 2 audit status:** complete as a read-only review.  
**Repository assessment:** **NOT SAFE FOR PRODUCTION**.  
**Phase 2 readiness:** proceed first with the delete/data-integrity decision and F-05/F-06 implementation design. Do not expose or claim Inventory Opening deletion until the ledger/reversal policy and regression suite are approved.

