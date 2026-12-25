# Security và multi-tenancy

Đây là tài liệu bắt buộc cho mọi module mới.

## Authentication

JWT hiện dùng `firebase/php-jwt`, HS256, secret từ `JWT_SECRET`, TTL từ `JWT_TTL` mặc định 7200 giây. `JwtMiddleware` đọc bearer token, kiểm tra blacklist cache, decode token, load user và active membership, rồi bind `jwt_user`, `jwt_active_membership`, `jwt_business_id`.

Logout blacklist token theo hash/expiry. Không tự decode hoặc phát hành JWT bằng secret/algorithm khác.

## Effective business context

`BusinessContext` là nguồn chuẩn để resolve business. User có thể thuộc nhiều business qua `business_users`; role/owner nằm ở membership. `business_id` từ client không được tin trực tiếp: phải xác nhận active membership và giữ context ổn định trong request.

Mọi service business-scoped phải dùng `resolveBusinessId()`. Không tự lấy business đầu tiên bằng query riêng, không tin business ID trong URL/payload mà bỏ qua membership.

## Authorization

Route protected dùng `jwt` và `permission:module,action`. `User::hasPermission()` hiện map role `owner`, `manager`, `staff` trong code; đây là MVP permission model, không tự mô tả như hệ permission DB hoàn chỉnh.

Ownership mutation dùng `BusinessUserPolicy` và dedicated endpoint `/users/{id}/ownership`. Không cho generic user create/update sửa `role`/`is_owner` nếu không qua authorization riêng.

Frontend permission chỉ dùng để ẩn/hiện UX. Backend phải kiểm tra lại.

## Tenant isolation

Bắt buộc:

- query tenant-owned bằng `where business_id` hoặc `BaseBusinessRepository`;
- foreign key reference phải cùng business;
- model lookup theo ID phải thêm effective tenant;
- tạo mới phải gắn `business_id` từ trusted context/repository;
- test phải có Business A/B và chứng minh không đọc/sửa chéo.

Không được:

- tin client-supplied `business_id`;
- dùng global `Model::find($id)` cho resource tenant-owned;
- chỉ dựa vào frontend permission;
- bỏ authorization vì route đã authenticated;
- trả foreign resource qua relation chưa tenant-check.

Reference: `BaseBusinessRequest`, `BusinessContext`, `BaseBusinessRepository`, `StoreWarehouseDocumentRequest`, `HighSeveritySecurityRegressionTest`, `JwtTenantContextRegressionTest`.

## Input, output và secrets

- Dùng validated payload.
- Cấm server-owned fields bằng `prohibited`.
- Không log password, JWT, fencing token, secret hoặc dữ liệu nhạy cảm.
- Không trả stack trace/SQL/exception details.
- Password dùng Laravel hash cast/`Hash::make`, không tự mã hóa reversible.
- Secret chỉ ở environment/secret manager, không trong docs/test fixture production.

## Inventory security invariants

Tenant isolation, movement ledger, stock snapshot và transaction là business rules, không phải style:

- movement/snapshot cùng transaction;
- aggregate đúng business/warehouse/product;
- reversal append-only;
- lock order ổn định;
- worker fencing token được kiểm tra tại các điểm ghi;
- retry không tạo duplicate;
- cancel/post/opening update không làm lệch ledger.

Reference: `InventoryOpeningService`, `WarehouseDocumentService`, `ProcessWarehouseDocumentInventory`, `InventoryStockMovementRepository`, `InventoryOpeningModuleTest`.

## Exception và regression

Không copy behavior legacy trả raw exception message của `JwtMiddleware`. Khi sửa security, thêm regression test cho unauthorized, cross-tenant IDOR, foreign reference, ownership escalation và invalid token.
