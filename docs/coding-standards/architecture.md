# Kiến trúc dự án

## Công nghệ và cấu trúc đã xác nhận

- Laravel `12.34.0`, PHP `8.2`, Composer lock được commit.
- API nằm trong `routes/api.php`, controller tại `app/Http/Controllers/Api`.
- Request validation tại `app/Http/Requests`.
- Business logic chính tại `app/Services`.
- Data access tại `app/Repositories`.
- Eloquent models tại `app/Models`.
- Policy hiện có tại `app/Policies`; permission runtime hiện được resolve từ role trong `User`.
- API serialization dùng `app/Transformers` và `league/fractal`, không có `app/Http/Resources`.
- Shared API behavior dùng `app/Traits/ApiResponse.php` và `HasApiPagination.php`.
- Tenant context dùng `app/Support/BusinessContext.php`.
- Background inventory job là `app/Jobs/ProcessWarehouseDocumentInventory.php`.
- Events/listeners và console command nghiệp vụ chưa được xác nhận; `routes/console.php` chỉ có `inspire`.
- Frontend gồm hai phần: Blade views với Laravel Vite/Tailwind/Axios trong `resources/`, và Vue/TypeScript/Pinia/Vue Router application độc lập trong `frontend/`.

## Dependency direction

Luồng preferred của API business-scoped là:

```text
Route -> Middleware -> Controller -> Form Request
      -> Service -> Repository -> Model/Query -> Transformer -> ApiResponse
```

Controller không nên chứa query hoặc business rule. Request chuẩn hóa/validate input. Service điều phối nghiệp vụ và transaction. Repository đóng gói query/data access, đặc biệt tenant scope. Model giữ relation, cast, fillable/hidden, constant và behavior gắn trực tiếp với entity. Transformer định nghĩa payload API.

Không thêm DTO, domain layer, CQRS, event bus hoặc interface abstraction chỉ để đủ tầng; chỉ thêm khi có behavior thực tế và được review.

## Trách nhiệm từng lớp

### Controller

**Được làm:** nhận Form Request, gọi một service, chọn transformer/pagination và trả `successResponse`/`errorResponse`.

**Không được làm:** `Model::query()` trực tiếp, tự resolve `business_id`, tự kiểm tra role, tự mở transaction hoặc tính ledger.

Tham khảo: `WarehouseDocumentController`, `InventoryOpeningController`.

### Form Request

**Được làm:** validation, normalize input trước validation, tenant-aware `Rule::exists`/`Rule::unique`, cấm field privileged bằng `prohibited`.

`BaseBusinessRequest` gom resolution/validation nền cho `business_id`; các request cụ thể như `StoreWarehouseDocumentRequest` phải kiểm tra foreign key cùng business.

`authorize()` hiện thường trả `true` vì authorization được xử lý ở JWT/permission middleware và service/policy. Không coi `authorize(): true` là bỏ qua authorization.

### Service

Service điều phối use case, resolve context, transaction, gọi repository và áp dụng business rule. `BaseBusinessCrudService` là preferred cho CRUD business-scoped đơn giản; `WarehouseDocumentService`, `InventoryOpeningService` là approved domain exceptions vì có lifecycle, ledger và locking riêng.

### Repository

Repository chứa query/data access và các helper scope. `BaseBusinessRepository` là cổng chuẩn cho `queryForBusiness`, `findForBusiness`, `createForBusiness`. Các method nền `BaseRepository::getAll/find/update` không tự tenant-scope và là legacy; không dùng cho request business-scoped mới.

### Model

Model định nghĩa `$fillable`, `$hidden`, casts, relations, SoftDeletes và constants. Không đưa use case nhiều bước hoặc cross-aggregate transaction vào model.

Tham khảo `User`, `WarehouseDocument`, `InventoryStockMovement`.

### Policy và middleware

Middleware `JwtMiddleware` xác thực token và bind user/membership/business context. `CheckPermission` kiểm tra module/action. `BusinessUserPolicy` bảo vệ grant/revoke ownership. Resource-level authorization vẫn phải kiểm tra business và ownership trong service/policy khi use case yêu cầu.

### Transformer và response

Dùng Transformer hiện có thay vì trả model thô. `ApiResponse` chuẩn hóa envelope; `HasApiPagination` chuẩn hóa `items`, page metadata. Không tạo response contract mới nếu chưa có quyết định API.

### Job

Inventory job được application dispatch sau khi confirm; với `QUEUE_CONNECTION=sync` hiện tại, job chạy inline sau commit, không có worker độc lập. Chỉ khi chuyển sang async backend mới cần worker/process-manager. Dù chạy inline hay async, job phải claim document, giữ fencing token, dùng transaction và kiểm tra lease trước các ghi movement/snapshot/status.

## Request lifecycle

1. Route chọn middleware JWT và permission.
2. JWT decode bằng `JwtHelper`, nạp active membership và bind context.
3. Permission middleware resolve target business và role permission.
4. Form Request normalize/validate payload.
5. Controller gọi service.
6. Service resolve `BusinessContext`, thực hiện transaction/query.
7. Repository truy vấn tenant-scoped data.
8. Transformer và `ApiResponse` tạo JSON response.

## Domain invariants quan trọng

- Mọi tenant-owned read/write phải có `business_id` scope.
- Foreign key giữa các resource tenant phải cùng business.
- Inventory movement là append-only; reversal là movement bù trừ, không sửa lịch sử.
- `inventory_stock_movements` là ledger; `inventory_stocks` là snapshot/cache phải được rebuild từ ledger trong cùng transaction.
- `quantity_on_hand = SUM(quantity_delta)` và `inventory_value = SUM(value_delta)` cho cùng business/warehouse/product.
- Opening update phải giữ reversal chain và không được tạo double-count.
- Posting, cancellation và opening update phải giữ lock protocol ổn định; nhiều stock key sort theo `(warehouse_id, product_id)`.
- Fencing token ngăn worker cũ ghi sau khi bị reclaim.

Evidence: `InventoryOpeningService`, `WarehouseDocumentService`, `ProcessWarehouseDocumentInventory`, `InventoryStockMovementRepository`, `InventoryStockRepository`, `InventoryOpeningModuleTest`.

## Những lỗi kiến trúc không được nhân rộng

- Query global theo ID cho tenant-owned resource.
- Tin `business_id` client gửi mà không qua `BusinessContext`.
- Chỉ đưa permission check vào frontend.
- Dùng `BaseRepository::find/getAll` cho API business-scoped.
- Tạo movement hoặc snapshot ngoài transaction.
- Tự tạo tầng/interface/DTO khi không có behavior cần thiết.
- Copy dynamic sort hoặc response không whitelist từ legacy code mà không review security.
