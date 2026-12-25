# Chuẩn backend Laravel

## Quy tắc bắt buộc

- Dùng PHP/Laravel conventions hiện có và Pint; không format lan sang file không liên quan.
- Inject dependency qua constructor/type-hint; tránh `app()` trừ helper nền đã có pattern rõ ràng.
- Dùng `declare`/strict typing chỉ khi module đang áp dụng nhất quán; không trộn style tùy tiện.
- Không nhận raw `$request->all()` cho write; dùng `$request->validated()`.
- Không mass-assign field tenant/ownership/approval từ client.
- Không dùng `composer update` để xử lý feature.

## Controller, Request, Service, Repository

### Đúng

```php
public function store(StoreWarehouseDocumentRequest $request): JsonResponse
{
    return $this->successResponse(
        'Created successfully.',
        'create_success',
        self::HTTP_OK,
        $this->warehouseDocumentService->create($request->validated()),
    );
}
```

Reference: `app/Http/Controllers/Api/WarehouseDocumentController.php`.

### Không đúng

```php
public function store(Request $request)
{
    return WarehouseDocument::create($request->all());
}
```

Lỗi: bypass validation, tenant context, service transaction, foreign-key checks và API transformer.

## Validation

Dùng Form Request riêng cho use case. Với tenant-owned reference, dùng `Rule::exists(...)->where(...)` theo `business_id`, như `StoreWarehouseDocumentRequest` và `StoreInventoryOpeningRequest`. Các field server-owned như `status`, `approved_by`, `approved_at` phải dùng `prohibited` nếu client không được gửi.

Validation không thay thế authorization. Sau validation, service vẫn phải resolve context và kiểm tra ownership/lifecycle.

## Transactions và locking

Mở `DB::transaction()` ở service bao quanh toàn bộ operation cần atomic. Không ghi movement rồi mới snapshot ở transaction khác.

Inventory lock protocol hiện tại:

```text
Posting/Cancellation: document -> sorted stock keys -> sorted opening rows
Opening update:       sorted stock keys -> sorted opening rows
```

Stock keys phải sort ổn định theo `(warehouse_id, product_id)`. Khi stock row có thể chưa tồn tại, dùng cơ chế upsert/unique key đã được repository triển khai; không dựa vào `lockForUpdate()` trên row chưa tồn tại.

## Query và pagination

Ưu tiên `BaseBusinessRepository::queryForBusiness()`/`findForBusiness()`. Eager-load relation cần trả về bằng `$with` ở service/repository để tránh N+1. Pagination dùng `HasApiPagination` hoặc pattern module tương ứng.

Dynamic sort từ request phải có allowlist cột/order trước khi đưa vào `orderBy`. Không copy nguyên pattern legacy `HasApiPagination` vào flow mới nếu chưa kiểm tra whitelist và API compatibility.

## Model và relation

- `$fillable` chỉ chứa field được phép mass assign.
- Sensitive fields vào `$hidden`; `User` ẩn `password` và `remember_token`.
- Dùng casts cho boolean, date/datetime, decimal.
- Dùng relation typed (`BelongsTo`, `HasMany`, `BelongsToMany`).
- Dùng `SoftDeletes` chỉ khi domain cần giữ lịch sử; không dùng để che lỗi delete.
- Constants của domain như `WarehouseDocument::STATUS_*` và `InventoryStockMovement::SOURCE_*` được ưu tiên hơn string rải rác.

## Error handling và logging

Dùng `ValidationException` cho input/domain validation, `DomainException` cho lifecycle/invariant, `LogicException` cho state không thể tiếp tục. Không catch rồi trả success-shaped fallback. Khi job fail, log context tối thiểu như document ID nhưng không log token, password, JWT hoặc payload nhạy cảm.

`JwtMiddleware` hiện còn trả message exception trong một nhánh invalid token; đây là legacy behavior không được copy vào endpoint mới. Error response mới không được lộ stack trace, SQL hoặc exception message nội bộ.

## Auth, password và dependency injection

`AuthService` dùng `Hash::make`/`Hash::check`; `User` cast password là `hashed`. JWT do `JwtHelper` phát hành/giải mã bằng HS256, TTL từ `JWT_TTL`, secret từ `JWT_SECRET`. Không tự tạo cơ chế token khác cho module mới.

## Domain inventory

Inventory opening, warehouse posting và cancellation phải:

- giữ tenant scope;
- ghi append-only movement;
- aggregate toàn bộ movement hợp lệ, gồm reversal;
- cập nhật snapshot trong cùng transaction;
- giữ `avg_unit_cost = inventory_value / quantity_on_hand` khi quantity dương, ngược lại `0`;
- không tự thay đổi costing policy, không tự thêm FIFO/MWA.

`ProcessWarehouseDocumentInventory` phải kiểm tra fencing token trước movement, aggregate/snapshot và completed; catch của worker cũ không được ghi đè worker mới.

## Những pattern legacy cần tránh

- `BaseRepository` generic `getAll`, `find`, `findMany` không tenant-aware.
- Controller tự query model.
- Service con tự resolve business theo cách riêng thay vì `BusinessContext`.
- Trả model trực tiếp không qua Transformer khi endpoint đang dùng envelope hiện tại.
- Dùng string status/source thay vì constants.
- Sửa ledger movement lịch sử thay vì reversal.
