# Phase 2A – Delete and Inventory Integrity Design Review

**Review type:** Read-only Backend design review
**Design direction:** Hybrid resource-specific delete/cancel policy
**Scope:** F-05/F-06, delete-capable resources, Warehouse Document lifecycle and Inventory Opening ledger/snapshot integrity
**Date:** 2026-12-28

> This document contains source-verified behavior, existing automated-test evidence, proposed design, and business decisions still requiring confirmation. No source, route, schema, database data, dependency, Docker or environment file was changed.

## 1. Executive Summary

The current Backend does not have one safe generic delete policy:

| Area | Current conclusion |
|---|---|
| User | Specialized membership removal exists and is transaction-scoped; it is not equivalent to deleting a system account |
| Master data | Generic business-scoped soft delete exists, but dependency and historical-use rules are not consistently enforced at service level |
| Warehouse Document | Confirm/cancel has inventory-aware behavior; generic DELETE can currently soft-delete without checking document status or reversing posted movements |
| Inventory Opening | DELETE route is a success-shaped no-op; no deletion, reversal or rejection policy is implemented |
| Ledger | Append-only movement and snapshot rebuild patterns are present for opening create/update and document post/cancel |
| Concurrency | Stock keys are sorted and locked consistently inside inventory flows, but transaction lock order differs between document and opening flows and requires a deliberate cross-flow protocol |
| Reconciliation | No read-only ledger-versus-snapshot reconciliation use case or report was found |

**Design recommendation:** keep resource-specific policies. Do not expose a generic DELETE operation for inventory-affecting resources. Draft Warehouse Documents may be deleted only after an explicit status guard. Confirmed/completed documents must use cancel/reversal. Inventory Opening should be rejected as DELETE until a business-approved void/reversal lifecycle is specified; if deletion is approved, it must be an auditable append-only reversal operation.

**Implementation readiness:**

- Ready to implement after normal technical review: explicit rejection of unsupported Inventory Opening DELETE; draft-only Warehouse Document delete guard; read-only reconciliation query/report; regression tests for already-defined cancel/post invariants.
- Requires business confirmation first: delete lifecycle Q-008, edit-after-confirm Q-009, Warehouse/Opening archive semantics, cancellation idempotency contract, and whether `detail.unit_price` is the official inventory valuation source.

## 2. Existing Architecture and Source Evidence

### 2.1 Request path and tenant boundary

The current preferred path is:

```text
routes/api.php
  -> jwt middleware
  -> permission:module,action middleware
  -> FormRequest
  -> Controller
  -> Service
  -> Repository / Eloquent query
  -> Model / database
  -> ApiResponse / Transformer
```

Evidence:

- Business routes and permissions: `routes/api.php:24-98`.
- Business scope request: `app/Http/Requests/BusinessActionRequest.php:1-15`.
- Trusted context resolution: `app/Services/BaseBusinessCrudService.php:229-237`, `app/Support/BusinessContext.php`.
- Generic tenant-scoped lookup/delete: `app/Services/BaseBusinessCrudService.php:215-224`, `app/Repositories/BaseBusinessRepository.php:18-57`.

`business_id` supplied by a client is not sufficient authority. Any proposed contract must resolve the effective business through `BusinessContext` and active membership. A client-supplied value can be accepted only through the existing validation/context rules.

### 2.2 Delete route inventory

All current DELETE routes are protected by JWT and a resource permission:

| Resource | Route evidence | Current handler |
|---|---|---|
| Users | `routes/api.php:26-32` | `UserController::destroy()` → specialized `UserService::delete()` |
| Units | `routes/api.php:35-41` | Generic CRUD service |
| Warehouses | `routes/api.php:43-48` | Generic CRUD service |
| Categories | `routes/api.php:51-57` | Generic CRUD service |
| Products | `routes/api.php:60-66` | Generic CRUD service |
| Customers | `routes/api.php:69-75` | Generic CRUD service |
| Suppliers | `routes/api.php:78-84` | Generic CRUD service |
| Warehouse Documents | `routes/api.php:87-94` | `WarehouseDocumentService::delete()` via generic base |
| Inventory Openings | `routes/api.php:96-102` | Controller success stub; no service call |

The route exists does not establish that deletion is a valid business operation.

### 2.3 Shared generic deletion

`BaseBusinessCrudService::delete()`:

1. Resolves the business from trusted context.
2. Loads the record using the business-scoped repository.
3. Calls `BaseBusinessRepository::deleteRecord()`.

`BaseBusinessRepository::deleteRecord()` calls Eloquent `delete()`. Whether this is a soft delete depends on the model. This is appropriate only for resources whose lifecycle does not require additional cross-aggregate work.

The generic path does not, by itself, check:

- document status;
- inventory processing state;
- dependent ledger movements;
- source-specific reversal requirements;
- idempotency semantics for a repeated request;
- resource-specific ownership or “last owner” constraints.

### 2.4 User deletion

`app/Services/UserService.php:218-240` implements a specialized operation:

- resolve the current business;
- find the user in that business;
- delete only the current `business_users` membership;
- soft-delete the User only if no memberships remain;
- execute the operation in a transaction.

`tests/Feature/UserManagementFlowTest.php:110-147` verifies that a user with another business membership remains available to that other business. This is automated evidence for the multi-business behavior. The exact repeated-request contract and last-owner protection require additional evidence/business confirmation.

### 2.5 Warehouse Document lifecycle

`WarehouseDocumentService` is a domain exception to generic CRUD:

- create/update: `app/Services/WarehouseDocumentService.php:83-141`, transaction-scoped;
- confirm: `:322-362`, locks the document, requires `draft` and details, changes inventory status to `pending`, dispatches processing after commit;
- cancel: `:365-456`, locks the document, rejects non-confirmed and processing documents, reverses completed movements, then marks the document cancelled;
- delete: controller delegates to inherited generic delete at `app/Http/Controllers/Api/WarehouseDocumentController.php:103-111`.

`tests/Feature/WarehouseDocumentModuleRegressionTest.php:343-357` confirms that a document can currently be soft-deleted and then returns 404 through the normal scoped read path. It does not prove that deletion is safe for confirmed/completed documents.

### 2.6 Inventory Opening lifecycle

`app/Services/InventoryOpeningService.php` contains the current inventory-aware behavior:

- create: `:109-142`;
- update: `:144-243`;
- snapshot resolution: `:306-322`;
- movement conversion/snapshot synchronization: `:346-385`.

Create and update run in a database transaction. They use sorted stock keys, lock stock rows, lock opening rows, append movements and rebuild the snapshot from the ledger.

The current controller is not wired to that service for deletion:

```text
app/Http/Controllers/Api/InventoryOpeningController.php:81-90
  return successResponse('Deleted successfully.', 'delete_success', ..., []);
```

No repository lookup, delete, reversal or snapshot update occurs. `frontend/src/api/inventoryOpening.api.ts:1-28` also has no delete method. This is confirmed source behavior, not a runtime inference.

### 2.7 Inventory tables and invariants

The database defines:

- append-style movement rows and a source-line-stock unique key: `database/migrations/2026_06_04_000100_create_inventory_stock_movements_table.php:15-43`;
- stock snapshot unique by `(business_id, warehouse_id, product_id)`: `database/migrations/2026_06_04_000200_create_inventory_stocks_table.php:15-35`;
- opening soft delete and unique stock key: `database/migrations/2026_04_29_000100_create_inventory_openings_table.php:16-34`;
- document soft delete: `database/migrations/2026_04_13_000200_create_warehouse_documents_table.php:15-43`.

The documented invariant is:

```text
quantity_on_hand = SUM(quantity_delta)
inventory_value  = SUM(value_delta)
avg_unit_cost    = inventory_value / quantity_on_hand, when quantity_on_hand > 0; otherwise 0
```

`InventoryStockMovementRepository::aggregateForStock()` at `app/Repositories/InventoryStockMovementRepository.php:75-105` implements the aggregate. No FIFO or Moving Weighted Average behavior should be introduced by this design.

## 3. Resource-specific Delete Policy Matrix

The following is a design proposal, not current implemented behavior. “Requires confirmation” means the API contract must not be finalized until the business owner accepts the policy.

| Resource/state | Current behavior | Proposed action | Data effect | Classification |
|---|---|---|---|---|
| User with memberships in multiple businesses | Removes current membership; keeps User | Keep specialized membership removal | Delete one membership only; retain User and other memberships | Implementable; add last-owner/retry decisions |
| User with only current membership | Deletes membership, then User if none remain | Allow only after last-owner/audit checks | Soft-delete account after membership removal | Requires business confirmation for last owner |
| Warehouse with no stock, opening, document or movement dependency | Generic soft delete | Allow archive/soft delete | Resource hidden from default queries; history retained | Requires dependency query definition |
| Warehouse with stock/opening/document/movement dependency | Generic path may soft-delete without explicit dependency guard | Reject delete; offer inactive/archive state | No ledger or historical row is removed | Recommended; business confirmation for archive UX |
| Draft Warehouse Document | Generic soft delete currently possible | Allow specialized draft-only delete | Soft-delete document and details through approved transaction | Ready after status guard and tests |
| Confirmed, pending or processing Document | Generic soft delete currently possible | Reject DELETE | No data or ledger mutation | Ready as safety guard; exact status response needs API confirmation |
| Completed Warehouse Document | Generic soft delete currently possible | Reject DELETE; require cancel | Preserve document and movements | Required by BR-016/BR-019 design |
| Cancelled Warehouse Document | Generic soft delete currently possible | Reject repeat cancel; delete only if explicitly approved for audit retention | No new movement; preserve cancellation history | Requires Q-008 confirmation |
| Inventory Opening without later operational movement | DELETE is no-op | Prefer explicit reject until void policy approved; alternative is audited reversal | Never delete movement history; opening visibility policy requires decision | Requires Q-008 |
| Inventory Opening with any later operational movement | DELETE is no-op | Reject delete, or use approved reversal/void workflow | Preserve opening and all movements; snapshot rebuilt only by transaction | Requires business confirmation |
| Product unused | Generic soft delete | Allow archive/soft delete | Preserve product history | Implementable after dependency test |
| Product referenced by opening/document/movement | Generic soft delete may hide it from new selectors | Archive/deactivate; do not hard-delete | Preserve historical joins and source names | Recommended |
| Unit unused | Generic soft delete | Allow archive/soft delete | Preserve history | Implementable after dependency test |
| Unit referenced by product/opening/document/movement | Generic soft delete may hide it | Reject hard delete; archive/deactivate | Preserve historical unit references | Recommended |
| Category | Generic soft delete; product FK is nullable | Allow soft delete; retain product category history as-is | Existing product category may remain/null only under explicit policy | Requires confirmation for reassignment semantics |
| Customer/Supplier | Generic soft delete | Prefer archive/deactivation when referenced | Preserve historical attribution | Requires transaction-schema verification |

### 3.1 Generic versus specialized delete classification

| Classification | Resources |
|---|---|
| Generic business-scoped soft delete may be suitable | Unused Category, unused Customer/Supplier, and unused master records after dependency checks |
| Specialized service required | User, Warehouse, Warehouse Document, Inventory Opening, and any resource affecting stock or membership |
| Delete should not be supported after posting/use | Completed Warehouse Document; Inventory Opening with operational movement |
| Requires additional business decision | Warehouse archive semantics, last-owner user behavior, Category history, Customer/Supplier transaction retention |

Physical deletion is not the default recommendation. Foreign keys with `restrictOnDelete` protect hard deletion, but they do not prevent application-level soft deletion from hiding records that remain relevant to history.

## 4. Lifecycle and State Transition Design

### 4.1 Warehouse Document

Current states are defined in `app/Models/WarehouseDocument.php:13-17`: `draft`, `confirmed`, `cancelled`. Inventory processing adds `pending`, `processing`, `completed` and `failed` values in the document columns/job flow.

Proposed lifecycle:

```text
draft
  ├─ DELETE -> soft-deleted (only if no processing/posting)
  └─ CONFIRM -> confirmed + pending
                  ├─ processing -> completed
                  └─ processing failure -> failed

confirmed/pending/failed -> CANCEL -> cancelled
completed                 -> CANCEL -> cancelled + reversal movements
processing                -> CANCEL rejected
cancelled                 -> CANCEL rejected/idempotent only by explicit contract
completed/cancelled       -> DELETE rejected
```

Design rules:

1. Confirmed/completed documents are historical inventory sources and must not be removed by generic DELETE.
2. Completed cancellation appends one reversal per original source line, keeps the original movement, and recomputes each affected snapshot.
3. Draft deletion must remove/hide the document and details atomically, but create no movement.
4. Failure during delete/cancel rolls back the whole transaction.
5. Repeated cancel must not create a second reversal. The existing source-line uniqueness and lookup pattern is the basis, but a dedicated concurrency/retry test is required.

### 4.2 Inventory Opening

Current source behavior:

```text
CREATE -> opening + opening movement + snapshot
UPDATE before operational movement -> opening update + reversal/replacement movement + snapshot
UPDATE after operational movement -> rejected
DELETE -> success-shaped no-op
```

Proposed safe lifecycle pending Q-008:

```text
created/open (no operational movement)
  ├─ UPDATE -> append reversal/replacement chain
  ├─ VOID/DELETE -> either explicit rejection (preferred default)
  │                 or audited opening reversal + soft delete
  └─ operational document posts -> locked against update/delete

operational movement exists
  └─ DELETE/VOID -> reject unless an approved reversal workflow exists
```

The existing `BR-014` rule says an opening remains locked after any related operational movement, including a movement later reversed by document cancellation. The design must not reopen that edit/delete capability merely because the current aggregate returns to an earlier quantity.

### 4.3 Partial failure and soft-delete behavior

All movement creation, reversal, aggregate and snapshot writes must be in one transaction. If a document is soft-deleted while its movements remain, normal source queries can hide the document while the ledger still changes stock. Therefore:

- posted documents must not be soft-deleted;
- source IDs in movements must remain traceable to a non-deleted source, or the API must expose an audit lookup that includes trashed sources;
- no movement may be physically deleted to “repair” a soft-delete mismatch.

## 5. Inventory Ledger and Snapshot Integrity

### 5.1 Existing lifecycle evidence

| Operation | Current source behavior | Evidence | Automated evidence |
|---|---|---|---|
| Opening create | Locks stock/opening keys, creates opening movement, rebuilds snapshot | `InventoryOpeningService.php:109-142` | `InventoryOpeningModuleTest.php` opening/snapshot tests |
| Opening update | Locks old/new keys, checks concurrent row, appends reversal/replacement if changed | `InventoryOpeningService.php:144-243` | `InventoryOpeningModuleTest.php:656-809` and related cases |
| Document confirm | Locks document, requires draft/details, marks pending, dispatches after commit | `WarehouseDocumentService.php:322-362` | Warehouse document regression/hardening tests |
| Document post | Claims token, locks document then sorted stock/opening keys, creates movements, rebuilds snapshots | `ProcessWarehouseDocumentInventory.php:29-151` | Retry/reclaim/fencing tests in `InventoryOpeningModuleTest.php:656-809` |
| Document cancel | Rejects processing, appends inverse movements for completed source lines, rebuilds snapshots | `WarehouseDocumentService.php:365-456` | `InventoryOpeningModuleTest.php:889-935` |
| Opening delete | No mutation | `InventoryOpeningController.php:81-90` | No direct delete regression found |
| Document delete | Generic soft delete, no status/reversal guard | `WarehouseDocumentController.php:103-111`, `BaseBusinessCrudService.php:215-224` | Soft-delete test only; no posted-delete safety test |

### 5.2 Required invariants for any future delete/void implementation

1. `InventoryStockMovement` is append-only. Never update or delete historical movements.
2. Reversal movement must reference the original source/document line and negate quantity/value.
3. Snapshot values must be recalculated from all ledger rows for the same `(business_id, warehouse_id, product_id)`.
4. A failed reversal or snapshot save rolls back the source state and all newly-created movements.
5. The unique source-line-stock constraint must reject duplicate posting/reversal writes.
6. Average cost remains `inventory_value / quantity_on_hand` only when quantity is positive; otherwise zero.
7. Negative quantity after an export or reversal must be rejected according to current BR-021 behavior.
8. Opening update/delete decisions must consider “ever had operational movement,” not only current net quantity.

### 5.3 Required scenarios

| Scenario | Required outcome |
|---|---|
| Opening delete before any document movement | Explicit rejection or approved audited reversal; never false success |
| Opening delete after document movement | Reject by default; preserve opening/movement history |
| Confirmed document cancellation | Append reversal, retain original, snapshot equals ledger |
| Repeated cancellation | No duplicate reversal; response contract explicitly defined |
| Document soft-delete after posting | Reject; no hidden source with active ledger |
| Failure during reversal/snapshot update | Transaction rollback; original document and ledger remain consistent |

## 6. Transaction, Locking and Concurrency Design

### 6.1 Current transaction boundaries

- Opening create/update use `DB::transaction()` in `InventoryOpeningService`.
- Document create/update/confirm/cancel use `DB::transaction()` in `WarehouseDocumentService`.
- Posting job uses `DB::transaction()` in `ProcessWarehouseDocumentInventory`.
- Processing claim/reclaim occurs in a separate conditional update before the posting transaction in `WarehouseDocumentRepository::claimInventoryProcessing():179-230`.

### 6.2 Current lock order

| Flow | Current order |
|---|---|
| Opening create | sorted stock rows → sorted opening rows → movement/snapshot |
| Opening update | sorted old/new stock rows → sorted opening rows → movement/snapshot |
| Document posting | document row → sorted stock rows → sorted opening rows → movement/snapshot |
| Document cancellation | document row → sorted stock rows → sorted opening rows → movement/snapshot |

The protocol is internally consistent for document post/cancel, and stock/opening keys are sorted by `(warehouse_id, product_id)`. Opening update does not lock a document row because it is a different aggregate. A potential deadlock remains if a future path acquires an opening row first and then a document row, or if a new cross-aggregate workflow mixes the two orders.

### 6.3 Recommended lock protocol

For a use case involving a document:

```text
1. Begin transaction.
2. Lock the document row and validate status/lease.
3. Derive and sort all stock keys by (warehouse_id, product_id).
4. Upsert missing stock rows only where the existing flow permits it.
5. Lock all stock rows in sorted order.
6. Lock all related Inventory Opening rows in the same sorted order.
7. Re-check status, lease, dependency and idempotency conditions.
8. Append movements/reversals.
9. Aggregate ledger and update snapshots.
10. Update source status.
11. Commit.
```

For opening-only create/update/void:

```text
1. Begin transaction.
2. Derive and sort old/new stock keys.
3. Lock stock rows.
4. Lock opening rows.
5. Re-check operational movement and uniqueness conditions.
6. Append opening/reversal movements.
7. Rebuild snapshots.
8. Commit.
```

Do not create a movement before its stock row is locked. The current posting, cancellation and opening flows follow this principle; any new implementation must preserve it.

### 6.4 Idempotency and uniqueness

Current evidence:

- `inventory_stock_movements` has unique source-line-stock constraint.
- Posting checks for an existing source movement before creating one.
- Cancellation checks for an existing reversal per source line.
- Processing claim uses a UUID token and conditional status update.
- Lease is checked before movement and snapshot/status writes.

Required strengthening before production:

- add explicit feature tests for two concurrent cancel requests;
- verify duplicate reversal insert races are converted into a safe idempotent result;
- define whether repeated DELETE/cancel returns 404, 409, or the current state;
- ensure every future reversal type has a unique source identity compatible with the existing constraint.

### 6.5 Deadlock, retry and fencing

The stable stock-key ordering reduces deadlock risk. SQLite tests do not prove MySQL/InnoDB lock behavior, deadlock handling or isolation; `docs/coding-standards/testing.md` explicitly limits that evidence.

The processing lease/fencing pattern is present:

- claim/reclaim: `WarehouseDocumentRepository.php:179-230`;
- lock claimed token: `:232-242`;
- lease checks before writes: `ProcessWarehouseDocumentInventory.php:52-151`.

Residual design risks:

- stale-worker overlap and transaction duration beyond the 15-minute reclaim threshold need a MySQL/independent-connection test;
- `markInventoryProcessingFailed()` runs after the transaction exception and must not overwrite a newer worker’s state because it is token-scoped; this should be tested explicitly;
- retry behavior must distinguish deadlock/lock timeout from business rejection and must not create a second movement.

Worker fencing is not needed for synchronous draft deletion, but is required for any asynchronous reversal/posting extension.

## 7. Read-only Reconciliation Design

No reconciliation command or service was found in the reviewed source. The following design is read-only and must not update, insert or delete data.

### 7.1 Data sources and key

Primary reconciliation key:

```text
(business_id, warehouse_id, product_id)
```

Sources:

- `inventory_stock_movements`: ledger quantity/value and latest movement;
- `inventory_stocks`: cached quantity/value/average/last movement;
- `inventory_openings`: opening source rows and soft-delete state;
- `warehouse_documents`: document source/status/soft-delete state;
- `warehouse_document_details`: source lines;
- optionally `users`, `warehouses`, `products`, `units` for diagnostic labels.

### 7.2 Read-only aggregate pseudocode

```sql
-- Illustrative SELECT only; do not execute as a write.
WITH ledger AS (
  SELECT business_id, warehouse_id, product_id,
         SUM(quantity_delta) AS ledger_quantity,
         SUM(value_delta) AS ledger_value,
         MAX(id) AS ledger_last_movement_id
  FROM inventory_stock_movements
  GROUP BY business_id, warehouse_id, product_id
),
snapshot AS (
  SELECT business_id, warehouse_id, product_id,
         quantity_on_hand, inventory_value, avg_unit_cost,
         last_movement_id
  FROM inventory_stocks
)
SELECT COALESCE(l.business_id, s.business_id) AS business_id,
       COALESCE(l.warehouse_id, s.warehouse_id) AS warehouse_id,
       COALESCE(l.product_id, s.product_id) AS product_id,
       l.ledger_quantity, s.quantity_on_hand,
       l.ledger_value, s.inventory_value,
       l.ledger_last_movement_id, s.last_movement_id
FROM ledger l
FULL OUTER JOIN snapshot s
  ON s.business_id = l.business_id
 AND s.warehouse_id = l.warehouse_id
 AND s.product_id = l.product_id;
```

MySQL does not provide `FULL OUTER JOIN` directly; an implementation would use a union of left/right joins or a union of key sets. This is design pseudocode only.

Opening/source diagnostics should separately group:

- opening source movements by `source_type = inventory_opening`;
- opening reversal movements by `source_type = inventory_opening_reversal`;
- document movements by `source_type = warehouse_document`;
- document reversals by `source_type = warehouse_document_reversal`.

### 7.3 Mismatch rules

Use the database decimal convention rather than binary floating-point comparison:

- quantity tolerance: `0.01` at the current two-decimal storage precision;
- value tolerance: `0.01`;
- average cost is derived only when quantity is greater than zero;
- a difference at or below tolerance is `MATCH`; above tolerance is `MISMATCH`.

The tolerance must be confirmed against the final quantity/cost precision policy before implementation.

### 7.4 Findings and severity

| Reconciliation result | Severity | Diagnostic evidence |
|---|---|---|
| Ledger quantity/value differs from snapshot above tolerance | High | Key, both values, delta, latest movement |
| Stock row exists without ledger rows | High | Snapshot ID and timestamps |
| Ledger key has no stock snapshot | High | Latest movement and source metadata |
| Movement source has no source record | High | Source type/id/line, tenant key |
| Source opening has no opening movement | High | Opening ID, soft-delete state |
| Source document line has no posting movement when completed | High | Document status/inventory status/detail ID |
| Reversal has no matching original or wrong opposite delta | Critical/High | Original/reversal IDs and quantity/value sum |
| Duplicate source-line movement blocked only by application assumptions | High | Count by unique source identity |
| Negative aggregate quantity | High/Critical | Key, aggregate, export/source movements |
| Soft-deleted posted document still has ledger | High diagnostic, not automatically corruption | Document deleted timestamp and active ledger |

“Soft-deleted posted document with movement” should be reported as a lifecycle violation under the proposed policy, while preserving the ledger for investigation.

### 7.5 Report format

Each row should contain:

```text
severity
business_id
warehouse_id / warehouse label
product_id / product label
ledger quantity/value
snapshot quantity/value/average
delta quantity/value
latest movement ID/time
source type/ID/line
document/opening status and deleted_at
possible cause
recommended investigation
```

The reconciliation operation must be read-only. Repair must be a separate, explicitly authorized operation with its own design and tests; this review does not authorize automatic repair.

## 8. API Contract Proposal

The following contracts are proposals. Permission names already present in routes should be reused. New permission names are marked **REQUIRES CONFIRMATION** rather than invented.

### 8.1 Delete draft Warehouse Document

```text
DELETE /api/warehouse-documents/{id}
Middleware: jwt, permission:warehouse_documents,delete
Request: path id; optional existing business context only
```

Validation and checks:

- resolve active business through `BusinessContext`;
- find the document within business;
- require `status = draft`;
- require inventory status is not processing/completed;
- lock document in a transaction;
- soft-delete document and dependent details according to the chosen retention behavior.

Success proposal:

```json
{
  "message": "Deleted successfully.",
  "code": "delete_success",
  "data": { "id": 123, "status": "draft", "deleted": true }
}
```

Errors:

- `404` for another business/not found;
- `403` for missing permission;
- `409` for non-draft or processing state;
- `422` for invalid request/context;
- `500` only for unexpected failure, with no internal details.

Repeated delete: **REQUIRES CONFIRMATION**. Recommended contract is `404` because default Eloquent scope no longer finds a soft-deleted record; an idempotent `200` may be preferable for clients but must be explicit.

### 8.2 Cancel confirmed Warehouse Document

```text
POST /api/warehouse-documents/{id}/cancel
Middleware: jwt, permission:warehouse_documents,cancel
Request: existing transition request; no client-owned business override
```

Checks:

- business-scoped locked document;
- status must be `confirmed`;
- reject `inventory_status = processing`;
- for `completed`, append source-line reversals and rebuild affected snapshots;
- for `pending`/`failed` with no movements, cancel without reversal according to existing behavior;
- keep original movements.

Success proposal: current document envelope with `status = cancelled`, `inventory_status = null`, and a response code such as `cancel_success`.

Errors:

- `404` cross-business/not found;
- `403` missing cancel permission;
- `409` invalid state or processing;
- `422` invalid transition request.

Repeated cancel: recommended `409` for an already cancelled document, unless the business explicitly requires idempotent success. A unique reversal check remains mandatory even if the endpoint is made idempotent.

### 8.3 Inventory Opening DELETE or rejection

Current route:

```text
DELETE /api/inventory-openings/{id}
Middleware: jwt, permission:inventory,delete
```

Immediate safe contract until Q-008 is decided:

- replace the current false success with `409`/`422` domain rejection stating that Inventory Opening deletion is not supported;
- perform a business-scoped lookup before returning the rejection so cross-tenant IDs do not disclose existence;
- do not modify opening, movement or snapshot.

If business approves void/reversal, use a separate specialized endpoint rather than overloading generic DELETE:

```text
POST /api/inventory-openings/{id}/void
Permission: inventory,delete or a business-approved existing permission
```

This endpoint would require:

- no operational movement for the stock key, or an explicit approved reversal policy;
- sorted stock/opening locks;
- append-only opening reversal;
- aggregate and snapshot rebuild in the same transaction;
- soft-delete/void status update only after successful reversal;
- idempotency key or unique reversal source identity.

The route/method/permission is **REQUIRES BUSINESS CONFIRMATION**; do not create a new permission name without approval.

### 8.4 Warehouse delete with dependencies

```text
DELETE /api/warehouses/{id}
Middleware: jwt, permission:inventory,delete
```

Recommended behavior:

- resolve tenant and lock the warehouse;
- reject if stock, opening, document or movement dependencies exist;
- otherwise soft-delete/archive;
- never cascade-delete history.

Suggested conflict response: `409` with dependency categories and counts. Exact response shape and whether inactive archive is a separate endpoint are **REQUIRES CONFIRMATION**.

### 8.5 User membership removal

```text
DELETE /api/users/{id}
Middleware: jwt, permission:users,delete
```

Keep the current specialized operation:

- remove only current business membership;
- preserve User if other memberships remain;
- prevent removal of the last owner or require a replacement owner, **REQUIRES BUSINESS CONFIRMATION**;
- transactionally update membership and account state;
- do not trust a client business ID outside existing `BusinessContext`.

Repeated removal: define either `404` or idempotent `200`; the current source/test does not establish a final contract.

### 8.6 Other resource DELETE APIs

Products, Units, Categories, Customers and Suppliers should use generic soft delete only after resource-specific dependency checks are added or explicitly accepted. No resource should be physically deleted by default when historical inventory/document references exist.

## 9. Regression Test Matrix

The following are required tests. “Existing” means source evidence is present; it does not mean this review ran the test.

### A. Resource deletion

| ID | Scenario | Preconditions/action | Expected DB/API | Test location |
|---|---|---|---|---|
| DEL-01 | User with multiple businesses | DELETE current membership | Current membership removed; User and other membership remain; 200 | Existing `UserManagementFlowTest.php`; add repeat/owner cases |
| DEL-02 | Last owner | DELETE sole owner | Rejected or replacement-owner workflow; no orphan business | New feature test; business confirmation required |
| DEL-03 | Warehouse with dependencies | DELETE used warehouse | 409/422; no warehouse/history mutation | New warehouse feature regression |
| DEL-04 | Warehouse unused | DELETE unused warehouse | Approved soft-delete/archive | New warehouse feature regression |
| DEL-05 | Draft document | DELETE draft | Soft-deleted document/details; no movement | Extend `WarehouseDocumentModuleRegressionTest.php` |
| DEL-06 | Completed document | DELETE completed | 409; document and movements remain | New regression |
| DEL-07 | Repeated delete | DELETE same resource twice | Explicit chosen idempotency response; no duplicate side effects | Each specialized delete suite |
| DEL-08 | Cross-business ID | DELETE foreign ID | 404/contracted denial; no foreign mutation/disclosure | Security regression suite |

### B. Warehouse Document lifecycle

| ID | Scenario | Expected result | Test location |
|---|---|---|---|
| WD-01 | Confirm draft with details | Confirmed/pending; after processing completed; one movement per line | Existing warehouse/inventory tests; verify response/status |
| WD-02 | Confirm empty draft | Rejected; no movement | Existing `WarehouseDocumentService` tests or add |
| WD-03 | Cancel processing | 409/domain rejection; no reversal | Add to `WarehouseDocumentModuleRegressionTest.php` |
| WD-04 | Cancel completed import/export | One inverse movement per source line; original retained; snapshot equals ledger | Existing `InventoryOpeningModuleTest.php:889-935`; add repeated call |
| WD-05 | Cancel repeated/concurrent | No duplicate reversal; explicit response | New MySQL concurrency test |
| WD-06 | Soft-delete posted document | Rejected | New regression |
| WD-07 | Processing failure/retry | Rollback, failed token state, retry without duplicate movement | Existing retry tests; add stale overlap |

### C. Inventory Opening lifecycle

| ID | Scenario | Expected result | Test location |
|---|---|---|---|
| IO-01 | Create opening | Opening, movement and snapshot in one transaction | Existing `InventoryOpeningModuleTest.php` |
| IO-02 | Update before operational movement | Reversal/replacement chain; snapshot equals ledger | Existing opening tests |
| IO-03 | Delete before document movement | Explicit reject or approved void; never false success | New test after Q-008 |
| IO-04 | Delete after operational movement | Reject by default; no mutation | New test after Q-008 |
| IO-05 | Cancelled document still blocks opening update | Reject because movement history exists | Existing `InventoryOpeningModuleTest.php:1117-1177` |
| IO-06 | Opening reversal failure | Full rollback; no partial movement/snapshot/source state | New transaction regression |
| IO-07 | Concurrent update/void | One serialized result; no duplicate reversal | New MySQL concurrency test |

### D. Concurrency and security

| ID | Scenario | Expected result |
|---|---|---|
| CON-01 | Post and cancel concurrently | Document lock serializes; only valid transition commits |
| CON-02 | Opening update and document posting same stock key | Stable stock/opening lock order; no deadlock or inconsistent snapshot |
| CON-03 | Two cancel requests | One reversal chain; second explicit conflict/idempotent result |
| CON-04 | Stale worker after reclaim | Old token cannot create movement, update snapshot or mark completed |
| CON-05 | Deadlock/lock timeout retry | Safe retry, no duplicate movement |
| SEC-01 | Client sends foreign business_id | Context rejects or ignores it; no cross-tenant mutation |
| SEC-02 | Insufficient permission | 403; no state change |

SQLite Feature tests do not establish MySQL lock/deadlock behavior. `CON-*` tests require MySQL/integration execution with independent connections or workers.

### E. Reconciliation

| ID | Scenario | Expected result |
|---|---|---|
| REC-01 | Matching ledger/snapshot | MATCH, no write |
| REC-02 | Quantity mismatch | HIGH finding with delta/source trail |
| REC-03 | Value mismatch | HIGH finding with decimal delta |
| REC-04 | Missing snapshot | HIGH finding; no auto-repair |
| REC-05 | Orphan movement/source | HIGH finding with source type/id |
| REC-06 | Invalid reversal | HIGH/CRITICAL finding with original/reversal comparison |
| REC-07 | Soft-deleted posted document | Lifecycle violation reported; ledger untouched |

## 10. Implementation Plan

### Phase 2A.1 — Business policy confirmation

Resolve Q-008 and related decisions before changing behavior:

1. Is draft Warehouse Document deletion allowed?
2. Are confirmed/completed documents cancellation-only?
3. Is Inventory Opening deletion forbidden, pre-movement-only, or an auditable void/reversal?
4. What is the repeated cancel/delete response contract?
5. Can the last owner be removed?
6. Is warehouse archive allowed while historical dependencies exist?

Update the business rule/scenario/changelog documents after formal decisions. Do not infer decisions from the existence of current routes.

### Phase 2A.2 — Inventory lifecycle safety

1. Remove Inventory Opening false-success behavior by explicit rejection or approved specialized lifecycle.
2. Add document status guards before any delete.
3. Preserve append-only movement and snapshot invariants.
4. Add explicit idempotency and concurrency tests.
5. Verify MySQL locking and deadlock behavior.

Dependencies: Q-008, Q-009, ledger policy and permission confirmation.

### Phase 2A.3 — Resource-specific services

1. Keep User membership deletion specialized.
2. Add Warehouse dependency checks.
3. Add draft-only Warehouse Document delete.
4. Keep master-data delete as soft-delete/archive with historical dependency checks.
5. Do not add a generic delete implementation for Inventory Opening or posted documents.

### Phase 2A.4 — Regression and reconciliation

1. Add the `DEL-*`, `WD-*`, `IO-*`, `CON-*`, `SEC-*` tests.
2. Add read-only reconciliation service/report.
3. Run focused suites, then full Backend regression.
4. Run MySQL integration/concurrency tests separately from SQLite Feature tests.
5. Review API response/idempotency contracts and tenant assertions.

### Phase 2A.5 — Verification gate

Implementation is not ready for release until:

- no success-shaped no-op remains;
- posted source documents cannot be hidden by generic delete;
- all reversals are append-only and linked;
- snapshot equals ledger after every supported lifecycle operation;
- cross-business and permission tests pass;
- repeated and concurrent requests are covered;
- reconciliation is read-only and produces actionable evidence;
- full Backend suite and MySQL concurrency evidence pass.

Frontend integration is outside this design review.

## 11. Open Business Decisions and Risks

### Open decisions

- **Q-008 Delete lifecycle:** open in `docs/business-wiki/11-open-questions-and-decisions.md`; directly blocks final Inventory Opening and posted Document delete contracts.
- **Q-009 Document edit after confirm:** affects whether status transitions must reset/reprocess inventory.
- **Q-003 Negative stock:** current processing rejects negative aggregate; business override policy remains open.
- **Q-005 Costing policy:** current document movement uses detail `unit_price` as unit cost; final valuation policy is not independently confirmed.
- **Q-002 Unit conversion:** no conversion factor exists in stock keys or movement rows.
- Last-owner removal and warehouse archive/dependency semantics are not conclusively specified.

### Confirmed rules to preserve

- BR-014: opening is locked after operational movement, including movement later reversed.
- BR-016: movement ledger is append-only.
- BR-017/BR-024/BR-025: snapshot is derived from ledger; value is sum of value deltas; average is value/positive quantity.
- BR-018: source-line idempotency.
- BR-019/BR-020: completed cancellation reverses; processing cancellation is rejected.
- BR-027/BR-028: processing failure and tenant scope must be preserved.

### Residual risks

1. Generic soft delete can hide a posted document while movements remain.
2. Inventory Opening DELETE can report success while changing nothing.
3. Existing tests do not prove MySQL concurrency/deadlock behavior.
4. Reversal idempotency under concurrent cancellation is not fully evidenced.
5. No read-only reconciliation job/report was found.
6. Soft-deleted source records and append-only movements need an audit lookup convention.

## 12. Final Design Recommendation

1. **Adopt the hybrid resource-specific policy.** Do not use generic DELETE for inventory-affecting resources.
2. **Immediately remove false success semantics from Inventory Opening DELETE** by returning an explicit domain rejection until Q-008 is resolved.
3. **Restrict Warehouse Document DELETE to draft** and require cancel/reversal for confirmed/completed documents.
4. **Keep User deletion as membership removal**, with explicit last-owner protection.
5. **Use archive/soft delete for master data only when dependency and historical-use checks are defined.**
6. **Preserve the current ledger/snapshot policy:** append-only movements, reversal rows, aggregate-based snapshots and existing average-cost formula.
7. **Standardize lock ordering per aggregate:** document first when a document is involved, then sorted stock keys, then sorted opening keys; opening-only flows use sorted stock then opening locks.
8. **Add read-only reconciliation before enabling new destructive lifecycle operations.**
9. **Treat SQLite tests as insufficient for concurrency claims; require MySQL integration evidence.**
10. **Do not implement new permissions, status values or API routes until the open business decisions are formally recorded.**

### Final status

| Area | Status |
|---|---|
| Existing architecture trace | CONFIRMED from source |
| User membership deletion design | SUFFICIENT WITH LAST-OWNER DECISION |
| Draft Warehouse Document delete design | SUFFICIENT FOR IMPLEMENTATION AFTER STATUS-GUARD REVIEW |
| Confirmed/completed Document deletion | MUST BE REJECTED; cancellation policy is established |
| Inventory Opening DELETE | NOT SAFE; BUSINESS DECISION REQUIRED |
| Ledger/snapshot integrity constraints | CONFIRMED and must be preserved |
| MySQL concurrency proof | UNVERIFIED |
| Read-only reconciliation | DESIGN PROPOSED; NOT IMPLEMENTED |

## 13. Phase 2A Design Refinement

This section refines the previous proposal without changing the hybrid resource-specific direction. It supersedes any earlier statement that treated `MAX(id)` as sufficient evidence for movement recency or treated generic soft delete as safe for every resource.

### 13.1 A — Inventory Opening DELETE versus VOID/REVERSAL

#### Option comparison

| Option | Behavior | Ledger impact | Snapshot impact | Risk | Decision state |
|---|---|---|---|---|---|
| A. Reject DELETE completely | `DELETE /inventory-openings/{id}` returns an explicit domain conflict; no source or ledger mutation | None | None | Lowest integrity risk; no correction workflow | Recommended safe default; business must confirm API/product behavior |
| B. Support specialized VOID/REVERSAL | A separate operation appends an inverse opening movement, rebuilds snapshot, then marks the opening voided/soft-deleted | Original opening movement remains; one linked reversal is appended | Recomputed from the complete ledger in the same transaction | Requires clear rules for later operational movements, idempotency and audit display | Requires Q-008 business confirmation |

#### Mandatory BR-014 constraint

The current confirmed rule is stronger than “current stock is zero”:

- an Opening cannot be edited or removed after the stock key has **ever** had an operational Warehouse Document movement;
- this remains true when that movement was later reversed by document cancellation;
- a net-zero aggregate is not evidence that the Opening is safe to delete.

Evidence: `docs/business-wiki/09-business-rules-catalog.md:13-18`, `docs/business-wiki/10-scenarios-and-edge-cases.md:8-18`, `InventoryStockMovementRepository::hasOperationalMovementForStockKeys()` at `app/Repositories/InventoryStockMovementRepository.php:30-55`, and opening regression coverage in `tests/Feature/InventoryOpeningModuleTest.php:1117-1177`.

#### Option A recommendation

Until Q-008 is formally resolved, the safest implementation is:

1. Keep the route and permission boundary for compatibility.
2. Perform a tenant-scoped existence lookup.
3. Return an explicit `409 Conflict` such as `inventory_opening_delete_not_supported`.
4. Do not call `delete()`, do not create a movement, and do not update a snapshot.
5. Add a regression test proving the current row, movement chain and snapshot are unchanged.

This removes the current false-success behavior without inventing a new permission or status.

#### Option B design if approved

Use a specialized `POST /api/inventory-openings/{id}/void` or equivalent business-approved route rather than overloading generic DELETE. The service must:

1. Resolve the active business and lock all sorted stock keys.
2. Lock the Opening row(s) for those keys.
3. Check for any operational movement, including reversed historical movement.
4. Reject if BR-014 applies.
5. Append exactly one opening-reversal movement with a unique source identity.
6. Recalculate quantity, value, average and last-movement fields from the ledger.
7. Mark the Opening voided/soft-deleted only after all ledger/snapshot writes succeed.
8. Commit the source, reversal and snapshot atomically.

If the business wants void after operational movement, that is a new rule and must explicitly define how later Warehouse Documents, historical reports and opening uniqueness behave. It cannot be inferred from the existing `SoftDeletes` column.

### 13.2 B — Warehouse Document Draft DELETE race analysis

The current `confirm()` and `cancel()` flows lock the Document row with `lockForUpdate()` inside a transaction (`app/Services/WarehouseDocumentService.php:326-330,369-373`). The generic `delete()` path currently does not apply a status guard or document-row lock before soft delete.

The required draft-delete implementation must use the same document lock:

```text
BEGIN
  SELECT warehouse_documents
    WHERE business_id = effective_business
      AND id = requested_id
    FOR UPDATE;
  require status = draft;
  require inventory_status is not processing/completed;
  delete document according to approved detail-retention policy;
COMMIT
```

Race outcomes:

| Interleaving | Required result |
|---|---|
| DELETE locks first while status is draft | DELETE commits; CONFIRM waits, then must return 404/409 because the document is no longer available |
| CONFIRM locks first | CONFIRM changes status to confirmed/pending and commits; DELETE waits, then must return 409 because status is no longer draft |
| CONFIRM commits and dispatches `afterCommit` | The job can only see the committed confirmed document; DELETE must never delete it |
| DELETE sees processing/completed | DELETE returns 409; no source, detail, movement or snapshot mutation |
| Transaction fails | All state changes roll back; no job is dispatched because dispatch is after commit |

`ProcessWarehouseDocumentInventory::dispatch(...)->afterCommit()` at `WarehouseDocumentService.php:355-358` is important: a draft delete that commits first cannot leave a queued posting job from the uncommitted confirm transaction. The design still requires a test proving that no stale job can post a deleted draft.

#### Detail-row retention clarification

`warehouse_document_details.warehouse_document_id` has `cascadeOnDelete` in `database/migrations/2026_04_13_000300_create_warehouse_document_details_table.php:15-23`, but that FK cascade applies to physical parent deletion. The current models do not establish that detail rows are soft-deleted with a parent. Therefore “soft-delete document and details” must not be assumed:

- either draft deletion physically removes draft details in the same transaction;
- or a detail soft-delete/archive policy is introduced after business approval;
- or the parent is retained as an archived record.

The implementation must choose one explicit policy and test the database state.

### 13.3 C — Read-only Inventory Reconciliation refinement

#### Movement recency

Current source uses `latest('id')` in `InventoryStockMovementRepository::latestOpeningMovement()` and `aggregateForStock()` (`app/Repositories/InventoryStockMovementRepository.php:65-105`). This is a current implementation detail, not a domain guarantee that the highest ID is the latest posted movement.

For reconciliation, “latest” should be defined as:

```text
ORDER BY posted_at DESC, id DESC
```

Rationale:

- `posted_at` is the business posting timestamp;
- `id` is only a deterministic tie-breaker for equal timestamps;
- `created_at` can be useful as a diagnostic but is not the posting date;
- an insertion with a larger ID can have an earlier `posted_at`.

Reconciliation should report both `last_ledger_posted_at` and `last_ledger_id`, then compare them with `inventory_stocks.last_movement_id/last_movement_at`. A mismatch is diagnostic even when quantity/value match.

#### Effective precision and rounding

Migration precision is authoritative for stored values:

- `inventory_stock_movements.quantity_delta`: `DECIMAL(18,2)`;
- `unit_cost`: `DECIMAL(18,2)`;
- `value_delta`: `DECIMAL(18,2)`;
- `inventory_stocks.quantity_on_hand`, `inventory_value`, `avg_unit_cost`: `DECIMAL(18,2)`;
- opening and document monetary/quantity fields are also `DECIMAL(18,2)`.

Evidence: movement migration `2026_06_04_000100_create_inventory_stock_movements_table.php:25-27`, stock migration `2026_06_04_000200_create_inventory_stocks_table.php:22-24`, opening migration `2026_04_29_000100_create_inventory_openings_table.php:24-26`.

The movement model casts some fields to four decimal places (`app/Models/InventoryStockMovement.php:60-64`), but the database stores two decimals. Reconciliation must compare the persisted DECIMAL values, not PHP binary floats. Use exact decimal SQL expressions where possible; format output to two decimal places.

Recommended comparison:

```text
quantity_delta = ROUND(ledger_quantity - snapshot.quantity_on_hand, 2)
value_delta    = ROUND(ledger_value - snapshot.inventory_value, 2)
```

`MATCH` means both rounded deltas equal zero. If an implementation uses tolerance for driver-level decimal conversion, use `0.01` only as a presentation/diagnostic tolerance and document it; do not silently round away a persisted one-cent discrepancy.

Average-cost check:

```text
expected_avg = CASE
  WHEN ledger_quantity > 0
  THEN ROUND(ledger_value / ledger_quantity, 2)
  ELSE 0
END
```

The current source uses the same formula in opening, posting and cancellation paths. This review does not introduce FIFO or Moving Average costing.

#### MySQL-compatible key-set query

MySQL has no `FULL OUTER JOIN`. A read-only reconciliation can build a key set with `UNION` and left join each aggregate:

```sql
WITH
ledger AS (
    SELECT business_id, warehouse_id, product_id,
           SUM(quantity_delta) AS ledger_quantity,
           SUM(value_delta) AS ledger_value,
           MAX(posted_at) AS max_posted_at
    FROM inventory_stock_movements
    GROUP BY business_id, warehouse_id, product_id
),
snapshot AS (
    SELECT business_id, warehouse_id, product_id,
           quantity_on_hand, inventory_value, avg_unit_cost,
           last_movement_id, last_movement_at
    FROM inventory_stocks
),
keys AS (
    SELECT business_id, warehouse_id, product_id FROM ledger
    UNION
    SELECT business_id, warehouse_id, product_id FROM snapshot
)
SELECT k.business_id, k.warehouse_id, k.product_id,
       l.ledger_quantity, l.ledger_value, l.max_posted_at,
       s.quantity_on_hand, s.inventory_value, s.avg_unit_cost,
       s.last_movement_id, s.last_movement_at,
       ROUND(COALESCE(l.ledger_quantity, 0) - COALESCE(s.quantity_on_hand, 0), 2)
           AS quantity_delta,
       ROUND(COALESCE(l.ledger_value, 0) - COALESCE(s.inventory_value, 0), 2)
           AS value_delta
FROM keys k
LEFT JOIN ledger l
  ON l.business_id = k.business_id
 AND l.warehouse_id = k.warehouse_id
 AND l.product_id = k.product_id
LEFT JOIN snapshot s
  ON s.business_id = k.business_id
 AND s.warehouse_id = k.warehouse_id
 AND s.product_id = k.product_id;
```

This is illustrative SELECT-only SQL and was not executed. A production implementation should add a `ROW_NUMBER()`/ordered subquery or a separate query for the latest movement using `(posted_at DESC, id DESC)`, because `MAX(posted_at)` alone does not identify the row ID.

#### Source and movement diagnostics

For each `inventory_opening` source, compare its expected opening movement and any `inventory_opening_reversal`. For each completed Warehouse Document detail, compare its expected `warehouse_document` movement and matching reversal. Do not treat a cancelled document's original movement as orphaned: the original and reversal are both required historical rows.

#### Index and performance

Current indexes support the primary grouping and source lookups:

- `(business_id, warehouse_id, product_id, movement_date)`;
- `(business_id, product_id, movement_date)`;
- `(business_id, source_type, source_id)`;
- `(business_id, posted_at)`;
- unique source-line-stock key.

These are evidence from `2026_06_04_000100_create_inventory_stock_movements_table.php:36-42`. A reconciliation should:

1. require a business or bounded business/date scope for operational runs;
2. aggregate by key in chunks rather than load the entire ledger into PHP;
3. use `EXPLAIN` as a read-only review step before production scheduling;
4. query source diagnostics by indexed `(business_id, source_type, source_id)`;
5. avoid adding an index speculatively in this design document.

No SQL was executed and no performance claim is made from source inspection alone.

### 13.4 D — Idempotency and MySQL concurrency refinement

#### Two concurrent cancel requests

Both requests must enter `WarehouseDocumentService::cancel()` and acquire the same document row lock:

```text
T1: lock document
T2: waits for document lock
T1: status confirmed; lock stock/opening; create reversals; update snapshot; set cancelled; commit
T2: obtains lock; reloads status cancelled; returns chosen conflict/idempotent response; creates nothing
```

The current source has the first half of this protocol (`findForBusinessOrFail(..., true)`), and checks for an existing reversal per source line. The current test suite does not prove two independent MySQL connections execute this race correctly.

The unique constraint `uq_ism_source_line_stock` is a second defense against duplicate reversal rows, but it is not a substitute for document locking or a defined response contract. The reversal identity must remain unique by:

```text
business_id + source_type + source_id + source_line_id + warehouse_id + product_id
```

Snapshot correctness requires that the winning transaction aggregate after its reversal insert and save the locked stock row before commit. The losing request must not recompute and overwrite an older snapshot after observing the stale pre-lock state.

#### Proposed MySQL integration test

The test is proposed, not executed:

1. Use a MySQL test database, not SQLite.
2. Create one confirmed/completed document with at least two detail lines.
3. Open two independent `DB::connection()` connections or two worker processes.
4. Synchronize both requests so they attempt cancel for the same document.
5. Assert one transaction obtains the document lock first.
6. Assert exactly one reversal per source line exists.
7. Assert document ends in `cancelled`.
8. Assert stock equals the ledger aggregate and no negative result is introduced.
9. Assert the second response is the agreed `409` or idempotent `200`.
10. Roll back/clean the isolated test database after completion.

This test must not use shared in-process state or a single connection because that would not prove row-lock behavior.

#### Stale worker and fencing

The current claim/reclaim flow is:

- conditional claim/reclaim: `WarehouseDocumentRepository.php:179-230`;
- token-scoped row lock: `:232-242`;
- lease checks before movement, snapshot and status writes: `ProcessWarehouseDocumentInventory.php:52-151`;
- failure mark is also token-scoped.

The proposed test must start worker A, allow its lease to become stale, reclaim with worker B, then let worker A attempt each write boundary. Worker A must fail the lease check and must not:

- insert a movement;
- update a stock snapshot;
- mark the document completed;
- mark a newer worker's processing state failed.

The 15-minute stale threshold and a transaction longer than the lease need explicit MySQL evidence. No stale-worker concurrency claim is marked PASS from current SQLite tests.

### 13.5 E — API status and regression contract refinement

The previous design left repeated-operation statuses open. The following is the recommended consistent contract, subject to API review:

| Operation | First valid request | Repeated/invalid state | Cross-business/not found |
|---|---:|---:|---:|
| DELETE draft Warehouse Document | `200` | `409` if the record exists but is no longer draft; `404` if already soft-deleted and hidden | `404` |
| CANCEL confirmed/completed Document | `200` | `409` for already cancelled, processing or non-confirmed state | `404` |
| Inventory Opening DELETE while unsupported | `409` explicit domain rejection | same `409`, no mutation | `404` after scoped lookup |
| Warehouse with dependencies | `409` dependency conflict | same `409`, no mutation | `404` |
| User membership removal | `200` | `404` if membership is already absent, unless idempotent success is approved | `404` |

`403` remains reserved for an authenticated user without the route permission. `422` is for request/business validation fields, not ordinary lifecycle conflicts. `500` must not expose internal exception details.

#### Existing versus proposed tests

| Test category | Existing evidence | Proposed but not executed |
|---|---|---|
| User multi-business removal | `tests/Feature/UserManagementFlowTest.php:110-147` | Last owner, repeat removal, concurrent membership removal |
| Warehouse Document soft delete | `tests/Feature/WarehouseDocumentModuleRegressionTest.php:343-357` | Draft-only guard, posted-delete rejection, delete/confirm race |
| Document cancel/reversal | `tests/Feature/InventoryOpeningModuleTest.php:889-935` and related hardening tests | Two-connection cancel race, repeated cancel response |
| Opening update/movement lock | `tests/Feature/InventoryOpeningModuleTest.php:656-809,1117-1177` | Opening DELETE rejection/void, concurrent opening/document operation |
| Processing retry/fencing | `tests/Feature/InventoryOpeningModuleTest.php:656-809` | stale-worker overlap on MySQL with independent workers |
| Tenant/permission | `tests/Feature/ManagementRoutePermissionTest.php`, `HighSeveritySecurityRegressionTest.php`, `JwtTenantContextRegressionTest.php` | Delete-specific foreign ID and business_id spoof cases |
| Reconciliation | No reconciliation test found | All `REC-*` cases in this document |

No test listed as proposed was run by this refinement.

## 14. Refined Readiness, Acceptance Criteria and Delivery Order

### 14.1 Sufficient to implement now

These items have enough source/rule evidence to begin implementation without choosing an unconfirmed business policy:

1. Replace Inventory Opening success-shaped DELETE with an explicit scoped rejection.
2. Add document-row locking and a draft-only guard to Warehouse Document DELETE.
3. Reject DELETE for confirmed, processing and completed Documents.
4. Preserve append-only movement, reversal and snapshot formulas.
5. Add read-only reconciliation as a separate operation with no repair behavior.
6. Add existing-resource tenant/permission regression tests.

### 14.2 Business confirmation required

1. Whether Inventory Opening gets no DELETE permanently or a separate VOID/REVERSAL workflow.
2. Whether a pre-movement Opening can ever be voided and how it appears in history.
3. Whether draft detail rows are physically removed, archived or retained.
4. Whether repeated cancel/delete is `409`, `404` or idempotent `200`.
5. Last-owner removal and Warehouse archive semantics.
6. Final quantity/value tolerance and valuation policy confirmation.

### 14.3 Technical risks still open

- SQLite cannot prove InnoDB deadlock, isolation or lock ordering behavior.
- Current movement “latest” queries use `id`, which is not a guaranteed posting-time order.
- Generic Warehouse Document soft delete can hide a posted source while movements remain.
- Reversal uniqueness is protected by a database key, but concurrent endpoint behavior is not tested.
- Lease reclaim timing versus long-running worker transactions is not proven.
- No reconciliation implementation exists; all reconciliation content here is design-only.

### 14.4 Proposed implementation order

1. **Safety guard:** explicit Inventory Opening DELETE rejection; add regression.
2. **Document lifecycle guard:** lock document, draft-only delete, reject processing/completed/confirmed; add delete/confirm race tests.
3. **Business decision gate:** approve Opening VOID/REVERSAL, detail retention and repeated-status contracts.
4. **Specialized lifecycle implementation:** only approved Opening void/reversal and dependency-aware Warehouse/master-data policies.
5. **Concurrency verification:** MySQL independent-connection cancel, post/cancel, stale-worker and opening/document tests.
6. **Read-only reconciliation:** indexed, bounded SELECT reporting with source/reversal diagnostics.
7. **Full regression gate:** focused tests, MySQL integration tests, then full Backend suite.

### 14.5 Acceptance criteria by work group

| Work group | Acceptance criteria |
|---|---|
| Inventory Opening safety | DELETE never returns success without a committed mutation; unsupported DELETE returns agreed conflict; BR-014 remains true; no movement/snapshot change on rejection |
| Opening VOID/REVERSAL, if approved | One linked reversal per opening; no physical movement deletion; source and snapshot update atomically; operational-history guard enforced; retry is idempotent |
| Draft Document delete | Document row is locked; only draft is deletable; confirm/delete race yields one valid winner; no job is dispatched from an uncommitted confirm; details follow approved retention policy |
| Posted Document lifecycle | Confirmed/processing/completed DELETE is rejected; completed cancel preserves originals and creates one inverse movement per line; repeated cancel cannot duplicate |
| Warehouse/master data | Dependency checks are tenant-scoped; no historical ledger is deleted; conflict responses are stable; permission and cross-business tests pass |
| Reconciliation | SELECT-only operation; MySQL-compatible SQL; latest movement ordered by `posted_at DESC, id DESC`; DECIMAL comparison at documented precision; indexed/bounded execution; no repair writes |
| Concurrency/fencing | Independent MySQL connections prove lock serialization; exactly one reversal chain; snapshots equal ledger; stale worker cannot write after lease loss |
| API contract | Status codes and repeated-operation semantics are documented and tested; no client `business_id` can bypass context; errors contain no internal details |
*** End of File
