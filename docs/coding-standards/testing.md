# Chuẩn testing

## Framework và cấu hình hiện tại

- PHPUnit `^11.5.3` theo `composer.json`.
- Test tại `tests/Unit`, `tests/Feature`, shared setup tại `tests/TestCase.php`.
- `RefreshDatabase` được dùng rộng rãi trong Feature tests.
- PHPUnit ép SQLite in-memory, queue `sync`, cache/session test drivers.
- Chưa có frontend test framework hoặc Vue test suite được xác nhận.

## Phân loại test

### Unit

Dùng cho service payload/logic cô lập, ví dụ `WarehouseDocumentServicePayloadTest` và `WarehouseDocumentServiceHardeningTest`. Không coi unit test là bằng chứng transaction/concurrency.

### Feature/API

Dùng route, middleware, request, service, database và response contract. Kiểm tra status, envelope, database state và permission.

### Security regression

Mỗi security fix phải có test chống regression: tenant A/B, unauthorized role, foreign references, ownership escalation, JWT context. Reference `HighSeveritySecurityRegressionTest`, `BusinessScopeApiTest`, `JwtTenantContextRegressionTest`.

### Inventory regression

Test phải kiểm tra movement chain, reversal, snapshot, quantity/value invariant, retry/idempotency, failed/stale claim, fencing và rollback. Reference `InventoryOpeningModuleTest` và warehouse document regression tests.

## SQLite limitation

SQLite pass không chứng minh:

- MySQL row locking/lock order;
- deadlock/lock wait;
- concurrent upsert/missing stock row;
- MySQL transaction isolation;
- MySQL DDL, FK, index và unique behavior;
- nhiều worker queue chạy đồng thời.

Thay đổi liên quan locking, unique constraint, transaction, MySQL-specific SQL hoặc concurrency bắt buộc có MySQL integration test. Real concurrency phải dùng independent DB connections hoặc worker processes. Không tuyên bố repository có đầy đủ MySQL suite nếu chưa có evidence riêng.

## Test data và isolation

Dùng factory/helper/test fixtures trong test database cô lập. Không dùng production data. Không hardcode auto-increment ID nếu có thể assert bằng relation/source key. Tạo business/user/membership rõ ràng để test tenant scope.

## Test rules

- Không xóa failing test để làm pass.
- Không giảm assertion hoặc đổi test thành `assertTrue(true)` mà không có lý do được review.
- Không skip test không có documented reason.
- Không sửa business behavior chỉ để phù hợp test cũ; xác định test hay requirement sai.
- Chạy test hẹp trước, sau đó suite phù hợp với impact.
- Review diff và test evidence trước khi kết luận.
