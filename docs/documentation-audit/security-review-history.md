# Báo cáo Audit Bảo mật Backend

> **Historical audit reference:** Tài liệu này giữ lại kết quả và bằng chứng của đợt security audit. Quy tắc bảo mật áp dụng cho code mới nằm tại `docs/coding-standards/security-and-multitenancy.md`; trạng thái cross-documentation nằm tại `cross-documentation-findings.md`. Không đọc các finding cũ như trạng thái runtime hiện tại nếu chưa đối chiếu source/tests.

**Dự án:** `the-gunners`
**Phạm vi:** Backend Laravel, từ route qua middleware, controller, service, repository, model, cấu hình, Docker và dependency Composer
**Loại đánh giá:** Audit mã nguồn chỉ đọc
**Ngày:** 2026-12-25

## Tóm tắt

Các vấn đề rủi ro cao nhất nằm ở phân quyền và cô lập tenant. Người dùng có thể kết hợp JWT được chọn cho một business với `business_id` của business khác trong request, khiến quyền được đánh giá theo membership không đúng tenant. Manager cũng có thể gán các trường membership cấp owner mà không qua kiểm tra phân quyền riêng. Ngoài ra, cập nhật chứng từ kho chấp nhận ID bản ghi liên quan được validate trên toàn hệ thống thay vì giới hạn trong tenant hiện tại.

Các vấn đề này cần được khắc phục và bổ sung regression test trước khi triển khai Production. Các cảnh báo dependency và việc tiết lộ thông tin lỗi cũng cần được xử lý trước khi public hệ thống.

## Danh sách phát hiện

| # | Mức độ | Trạng thái | Vị trí | Phát hiện |
|---|---|---|---|---|
| 1 | High | Đã xác nhận qua truy vết mã nguồn | `app/Http/Middleware/CheckPermission.php:27-30`; `app/Support/BusinessContext.php:101-114` | Permission được kiểm tra theo membership trong JWT, trong khi tenant của request có thể chuyển sang một membership khác. |
| 2 | High | Đã xác nhận qua truy vết mã nguồn | `app/Http/Requests/UpdateUserRequest.php:53-65`; `app/Services/UserService.php:150-168`; `app/Models/User.php:95-97`; `routes/api.php:27-32` | User có `users.update` có thể đặt `role=owner` hoặc `is_owner=true`, dẫn đến cấp quyền owner. |
| 3 | High | Đã xác nhận qua truy vết mã nguồn | `app/Http/Requests/UpdateWarehouseDocumentRequest.php:19,31,33`; `app/Services/WarehouseDocumentService.php:108-129`; `app/Repositories/WarehouseDocumentRepository.php:95-111` | ID warehouse, product và unit được validate toàn cục rồi lưu mà không xác nhận thuộc business hiện tại. |
| 4 | Medium | Đã xác nhận qua truy vết mã nguồn | `app/Http/Middleware/JwtMiddleware.php:38-55` | Authentication kiểm tra token và membership nhưng không kiểm tra `users.is_active`; user bị disable có thể tiếp tục truy cập đến khi token hết hạn hoặc bị blacklist. |
| 5 | Medium | Đã xác nhận qua truy vết mã nguồn | `bootstrap/app.php:34-62`; `app/Http/Middleware/JwtMiddleware.php:73-76` | Exception message, đường dẫn file, số dòng và chi tiết JWT parser được trả về client bất kể trạng thái debug Production. |
| 6 | Medium | Đã xác nhận qua lệnh audit; khả năng khai thác phụ thuộc call path | `composer.lock` / dependency tree của Composer | `composer audit --format=plain` báo 140 advisory ảnh hưởng 22 package, gồm các phiên bản đang cài của `firebase/php-jwt`, Guzzle và Laravel framework. |
| 7 | Low | Rủi ro tiềm ẩn | `routes/api.php:100` | Endpoint `/api/test` không yêu cầu authentication. Response hiện tại là dữ liệu tĩnh và chưa xác nhận tác động đáng kể. |
| 8 | Low | Rủi ro triển khai tiềm ẩn | `docker-compose.yml:12,23,32-33,55-82`; `Dockerfile:51` | Cấu hình development bật debug logging, credential yếu, public port cho database/phpMyAdmin và có thể copy `.env.example` với debug bật hoặc JWT secret mẫu. |

## Phân tích chi tiết

### 1. Không nhất quán tenant context và permission — High

`BusinessContext::resolveBusinessId()` chấp nhận `business_id` do client gửi nếu user thuộc business đó. Sau đó `CheckPermission` gọi `User::hasPermission()` mà không truyền business ID đã resolve, nên `User::resolveScopedMembership()` có thể sử dụng membership được chọn bởi JWT thay vì tenant trong request.

**Kịch bản khai thác:** User là owner hoặc manager của Business A nhưng chỉ là member quyền thấp ở Business B. User đăng nhập bằng token chọn A, sau đó gửi `business_id=B`. Các thao tác trên Business B có thể được authorize bằng quyền cao hơn của A. Điều này có thể làm lộ hoặc thay đổi dữ liệu tại tenant mà user không có quyền tương ứng.

**Hậu quả:** Nâng quyền xuyên tenant và truy cập/chỉnh sửa dữ liệu trái phép.

**Khắc phục:** Resolve một business context hiệu lực duy nhất cho mỗi request. Truyền business ID đó vào mọi permission check, policy check, repository query và service operation. Chỉ cho phép chuyển tenant khi có cơ chế được ủy quyền rõ ràng; JWT membership, request tenant, authorization và data scope phải cùng một tenant.

### 2. Gán owner trái phép — High

`UpdateUserRequest` chấp nhận các trường liên quan đến owner, và `UserService` lưu các trường này khi caller có permission update tương ứng. `User` xem membership owner là có toàn quyền. Route quản lý user không có policy riêng cho việc cấp quyền ownership.

**Kịch bản khai thác:** Manager gửi `role=owner` và/hoặc `is_owner=true` khi update user, hoặc tạo membership owner, rồi giành toàn quyền tenant.

**Hậu quả:** Nâng quyền toàn tenant, bao gồm khả năng quản trị user, inventory và business.

**Khắc phục:** Loại bỏ các trường owner khỏi input update user thông thường. Tạo policy/gate riêng, chỉ cho owner hoặc administrator được ủy quyền cấp/thu hồi ownership. Ngăn tự nâng quyền và áp dụng invariant về số lượng owner cũng như owner được bảo vệ.

### 3. Tham chiếu foreign key xuyên tenant — High

Validation chứng từ kho chỉ kiểm tra các ID liên quan có tồn tại, nhưng không giới hạn theo `business_id` hiện tại. Service và repository lưu các giá trị này mà không kiểm tra ownership lần hai.

**Kịch bản khai thác:** User được authorize ở Business A cập nhật chứng từ nháp tại A bằng warehouse, product hoặc unit ID thuộc Business B. Response eager-load có thể làm lộ tên/chi tiết của B; các bước xử lý inventory sau đó có thể thao tác lên bản ghi xuyên tenant.

**Hậu quả:** Rò rỉ dữ liệu xuyên tenant, sai lệch tính toàn vẹn dữ liệu và sai số hạch toán inventory.

**Khắc phục:** Scope mọi rule foreign key theo business đã resolve, ví dụ `Rule::exists(...)->where(...)`. Lặp lại kiểm tra ownership trong service/repository và áp dụng cùng invariant cho toàn bộ detail row trước khi lưu.

### 4. User bị disable vẫn dùng được JWT — Medium

`JwtMiddleware` validate token và membership active nhưng không từ chối user có `is_active=false`.

**Kịch bản khai thác:** Administrator disable tài khoản nhưng tài khoản đó vẫn dùng token đã cấp trước đó cho đến khi token hết hạn hoặc bị revoke.

**Hậu quả:** Tài khoản đã bị vô hiệu hóa vẫn tiếp tục truy cập trái phép.

**Khắc phục:** Từ chối user inactive bằng HTTP 401 trong JWT middleware. Revoke token hoặc dùng token-version/session-version check khi disable user.

### 5. Tiết lộ exception chi tiết — Medium

Global exception response bao gồm exception message, đường dẫn file nguồn và số dòng. JWT failure cũng ghép chi tiết exception từ parser vào response.

**Kịch bản khai thác:** Attacker chưa đăng nhập gửi input hoặc token malformed và nhận được đường dẫn filesystem, thông tin SQL/runtime, chi tiết framework hoặc hành vi parser.

**Hậu quả:** Rò rỉ thông tin hỗ trợ khai thác các lỗi khác.

**Khắc phục:** Trả response lỗi tổng quát trong Production. Log exception chi tiết phía server và redact dữ liệu nhạy cảm. Chỉ trả diagnostic detail khi `config('app.debug')` bật rõ ràng trong môi trường non-Production được kiểm soát.

### 6. Cảnh báo dependency — Medium

`composer audit --format=plain` báo 140 advisory ảnh hưởng 22 package. Audit xác định các phiên bản đang cài gồm `firebase/php-jwt` 6.11.1, `guzzlehttp/guzzle` 7.10.0, `guzzlehttp/psr7` 2.8.0 và Laravel framework 12.34.0, trong khi advisory có phiên bản đã được fix mới hơn.

Repository chưa chứng minh đầy đủ application có kiểm soát các call path Guzzle liên quan đến mọi advisory, nên chưa thể xác nhận toàn bộ khả năng khai thác thực tế.

**Khắc phục:** Đối chiếu từng advisory với call graph của ứng dụng, nâng cấp lên phiên bản tương thích đã fix, chạy toàn bộ test suite và lặp lại `composer audit` trong CI cũng như trước mỗi release.

## Các phần đã kiểm tra nhưng chưa xác nhận có lỗ hổng

- Chưa xác nhận SQL injection. Việc dùng `whereRaw` động trong `BaseBusinessCrudService` được kiểm tra với tên column cố định và value binding.
- Chưa xác nhận stored XSS trong các backend path đã review.
- API dùng bearer JWT thay vì cookie authentication; chưa xác nhận CSRF trong các flow đã kiểm tra.
- Login/register public chưa thể hiện application throttle trong mã nguồn đã review. Chưa thể xác minh rate limiting ở edge hoặc infrastructure.

## Rủi ro cấu hình Production

Repository không có đủ bằng chứng để xác minh deployment Production, reverse proxy, WAF, rate limiting bên ngoài, secret management hoặc quyền database thực tế. `docker-compose.yml` được đánh dấu dành cho local development, nhưng nếu dùng trực tiếp ở Production sẽ expose service không cần thiết và setting development yếu. Image build phải inject secret Production và không được phụ thuộc vào `.env.example`.

## Ưu tiên xử lý trước Production

1. Sửa tính nhất quán tenant context trong authorization và bổ sung regression test xuyên tenant.
2. Giới hạn cấp/thu hồi owner bằng policy riêng và ngăn tự nâng quyền.
3. Enforce ownership theo tenant cho mọi foreign key và detail row của chứng từ kho.
4. Từ chối user inactive và revoke/version JWT session khi disable tài khoản.
5. Loại bỏ exception detail và JWT parser detail khỏi response client.
6. Nâng cấp hoặc chấp nhận rủi ro có cơ sở cho từng Composer advisory, sau đó chạy lại `composer audit`.
7. Xác minh Production secret, `APP_DEBUG=false`, CORS, network exposure, rate limiting và deployment configuration.

## Validation và giới hạn

Các kiểm tra đã thực hiện gồm route inspection; tìm kiếm toàn repository về authorization, tenant scope, validation, raw query, secret, debug setting, Docker configuration và logging; kiểm tra cú pháp PHP cho application/configuration/routes; kiểm tra phiên bản dependency; và chạy `composer audit --format=plain`.

Trong quá trình audit không sửa code ứng dụng. Không có database live, tài khoản test đã xác thực, manifest deployment Production hoặc thông tin về security control bên ngoài, nên các khả năng khai thác phụ thuộc các hệ thống đó chưa thể được chứng minh độc lập.

---

## Phụ lục: trạng thái sau khi khắc phục và điều tra PHPUnit

Ba phát hiện High đã được triển khai khắc phục và có regression test tương ứng. Kết quả chạy trong Docker service `app`:

| Hạng mục | Trạng thái | Kết quả |
|---|---|---|
| Tenant Context | Đã khắc phục | Permission được đánh giá theo business hiệu lực; JWT chọn A/request B bị chặn; chuyển business hợp lệ vẫn hoạt động. |
| Owner Authorization | Đã khắc phục | API user thông thường không nhận `role=owner`/`is_owner`; ownership dùng policy và endpoint riêng; chặn self-escalation. |
| Foreign Key Tenant Scope | Đã khắc phục | Warehouse, product, unit, approved user và detail rows được scope theo tenant ở Request, Service và Repository. |
| Security regression tests | PASS | 11 tests, 20 assertions. |
| Toàn bộ PHPUnit suite | FAIL | 77 passed, 18 failed, 400 assertions. |

### Bảng tổng hợp phát hiện bảo mật

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🟠 HIGH | `app/Http/Middleware/CheckPermission.php` | 27-30 | Tenant context và permission có thể lệch business, dẫn đến authorization xuyên tenant. **Đã khắc phục và regression test PASS.** | 9/10 |
| 2 | 🟠 HIGH | `app/Http/Requests/UpdateUserRequest.php` | 53-65 | Luồng update user có thể nhận ownership fields và gây unauthorized owner assignment. **Đã khắc phục và regression test PASS.** | 9/10 |
| 3 | 🟠 HIGH | `app/Http/Requests/UpdateWarehouseDocumentRequest.php` | 19-33 | Foreign key của warehouse document có thể tham chiếu bản ghi tenant khác. **Đã khắc phục và regression test PASS.** | 9/10 |
| 4 | 🟡 MEDIUM | `app/Http/Middleware/JwtMiddleware.php` | 38-55 | User bị disable có thể tiếp tục dùng JWT đã cấp cho đến khi token hết hạn hoặc bị revoke. Chưa xử lý trong phạm vi này. | 8/10 |
| 5 | 🟡 MEDIUM | `bootstrap/app.php` | 34-62 | Exception detail có thể làm lộ thông tin runtime trong response. Chưa xử lý trong phạm vi này. | 8/10 |
| 6 | 🟡 MEDIUM | `composer.lock` | Dependency tree | Composer audit báo advisory ảnh hưởng 22 package; cần đối chiếu call path và nâng cấp có kiểm soát. | 7/10 |
| 7 | ⚪ LOW | `routes/api.php` | 100 | Endpoint test không yêu cầu authentication; response hiện tại là dữ liệu tĩnh. | 6/10 |

Không phát hiện Critical mới từ quá trình regression investigation. Các phát hiện Medium/Low trên là tồn tại/rủi ro từ audit trước và chưa được thay đổi trong đợt này.

### Phân loại 18 PHPUnit failures

So sánh cùng test suite trên baseline commit `aa6476e` trong worktree cô lập cho kết quả **69 passed, 18 failed**, với đúng cùng danh sách failure như working tree hiện tại (**77 passed, 18 failed**). Vì vậy cả 18 failure đều được xác nhận là **A — pre-existing**, không phải regression của security fix. Không sửa production code, test assertion hoặc fixture trong quá trình điều tra.

| # | Test / nhóm test | Failure chính | Nhóm | Bằng chứng / hướng xử lý |
|---|---|---|---|---|
| 1 | `WarehouseDocumentServiceHardeningTest::test_payload_for_save_create_confirmed_sets_creator_and_approval` | Payload create luôn đặt `status=draft`, không tạo approval fields theo input. | A/D | `app/Services/WarehouseDocumentService.php:155-178`; cần xác định lại contract status/approval. |
| 2 | `WarehouseDocumentServicePayloadTest::test_payload_for_save_update_clears_approval_when_status_is_cancelled` | Payload update không xử lý status và không clear approval fields. | A/D | `app/Services/WarehouseDocumentService.php:180-205`; cần sửa logic nghiệp vụ riêng. |
| 3 | `AuthFlowTest::test_register_creates_owner_business_membership_and_default_modules` | Test kỳ vọng 6 modules, service chỉ seed 4 module codes. | A/D | `app/Services/AuthService.php:192-210`; cần đồng bộ product contract, không đổi test tùy tiện. |
| 4 | `InventoryOpeningModuleTest::test_update_recalculates_total_cost_sets_updated_by_and_keeps_created_by_when_no_related_confirmed_document` | Inventory stock lookup trả `null`, sau đó truy cập `->id`. | A/D | `app/Services/InventoryOpeningService.php:164-168`; cần xử lý missing stock đúng nghiệp vụ. |
| 5 | `InventoryOpeningModuleTest::test_update_rejects_when_confirmed_warehouse_document_exists_for_same_business_warehouse_product` | Cùng lỗi missing inventory stock trong flow update. | A/D | Cùng stack trace tại `InventoryOpeningService.php:168`. |
| 6 | `InventoryOpeningModuleTest::test_update_is_not_blocked_when_confirmed_document_is_for_different_product` | Cùng lỗi missing inventory stock. | A/D | Cùng stack trace tại `InventoryOpeningService.php:168`. |
| 7 | `InventoryOpeningModuleTest::test_update_is_not_blocked_when_confirmed_document_is_for_different_warehouse` | Cùng lỗi missing inventory stock. | A/D | Cùng stack trace tại `InventoryOpeningService.php:168`. |
| 8 | `InventoryOpeningModuleTest::test_update_is_not_blocked_when_confirmed_document_is_for_different_business` | Cùng lỗi missing inventory stock. | A/D | Cùng stack trace tại `InventoryOpeningService.php:168`. |
| 9 | `InventoryOpeningModuleTest::test_index_supports_filters_and_orders_by_latest_id_first` | Response index/grouping không khớp contract test. | A/D | Cần truy vết query/transformer và fixture; không liên quan security scope fix. |
| 10 | `WarehouseDocumentModuleHardeningTest::test_store_rejects_foreign_warehouse_for_current_business` | Validation message khác expected message. | A/D | Rule tenant scope hoạt động; cần thống nhất API error contract. |
| 11 | `WarehouseDocumentModuleHardeningTest::test_store_rejects_foreign_product_in_details_for_current_business` | Validation message khác expected message. | A/D | Cùng nhóm contract message, không phải bypass tenant. |
| 12 | `WarehouseDocumentModuleHardeningTest::test_store_rejects_foreign_unit_in_details_for_current_business` | Validation message khác expected message. | A/D | Cùng nhóm contract message, không phải bypass tenant. |
| 13 | `WarehouseDocumentModuleHardeningTest::test_update_to_confirmed_sets_approver_and_approved_at` | Status/approval update không persist như test kỳ vọng. | A/D | `WarehouseDocumentService.php`; cần sửa contract status/approval. |
| 14 | `WarehouseDocumentModuleHardeningTest::test_update_to_cancelled_clears_approval_fields` | Status/approval clear không persist như test kỳ vọng. | A/D | `WarehouseDocumentService.php`; cần sửa contract status/approval. |
| 15 | `WarehouseDocumentModuleRegressionTest::test_update_with_details_replaces_rows_and_recalculates_totals` | Update status/approval không persist đúng trong flow có detail rows. | A/D | Cùng logic pre-existing của `WarehouseDocumentService`. |
| 16 | `WarehouseDocumentModuleRegressionTest::test_index_filters_by_document_type_status_and_date_range` | Index filter không khớp response mong đợi. | A/D | Cần kiểm tra query/filter contract độc lập security fix. |
| 17 | `WarehouseDocumentModuleRegressionTest::test_partial_update_should_keep_existing_fields_and_succeed` | Partial update status không giữ/ghi đúng behavior cũ. | A/D | Cần xác định payload update contract. |
| 18 | `WarehouseDocumentModuleRegressionTest::test_destroy_soft_deletes_document` | `BaseBusinessCrudService::$repository` chưa được khởi tạo khi gọi delete kế thừa. | A/D | `app/Services/BaseBusinessCrudService.php` và constructor `WarehouseDocumentService`; cần khởi tạo repository đúng. |

### Kết luận và giới hạn

- Security regression: **0 failure**, 11/11 test PASS.
- Regression do security fix: **0/18**.
- Baseline failures đã xác nhận: **18/18**.
- Test setup issue riêng biệt: **0 xác nhận**.
- Unknown: **0**, vì đã có baseline đối chiếu và stack trace.
- Các lỗi còn lại không được sửa trong đợt audit vì không phải regression bảo mật và việc sửa chúng cần quyết định mở rộng phạm vi.
- Chưa thể kết luận toàn bộ backend an toàn tuyệt đối: các rủi ro Medium/Low, dependency advisory, rate limiting production và cấu hình triển khai bên ngoài vẫn cần xác minh/xử lý riêng.
