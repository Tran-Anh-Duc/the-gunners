# Frontend Audit Fix Plan

## 1. Executive Summary

### Phạm vi và cách đếm

Audit gần nhất ghi nhận **18 finding hiện tại**, gồm:

| Severity | Số lượng |
|---|---:|
| Critical | 0 |
| High | 8 |
| Medium | 7 |
| Low | 3 |

Ngoài 18 finding hiện tại, audit đã re-check 5 mã lịch sử `H-01` đến `H-05`. Các mã lịch sử được giữ lại để traceability, nhưng không cộng thêm vào tổng số vì một số mã trùng root cause với finding hiện tại:

- `H-01`: đã được xử lý trong luồng Inventory Opening server-authoritative, còn residual risk về runtime Product Options.
- `H-02`: chưa hoàn tất xác minh và vẫn cần rà soát User Role flow.
- `H-03`: tương ứng với `F-05`.
- `H-04`: tương ứng với `F-06`.
- `H-05`: tương ứng với rủi ro sort allowlist, cần hardening.

### Phân loại bằng chứng

- **Confirmed bug:** `F-02`, `F-04`, `F-05`, `F-06`, `F-07`, `F-08`, `F-09`, `F-10`, `F-12`, `F-13`, `F-14`, `F-15`, `F-17`.
- **Potential issue / risk:** `F-01`, `F-03`, `F-11`, `F-18`, `H-05`.
- **Unverified:** `F-16`; runtime HTTP/browser behavior của nhiều flow.
- **Historical status:** `H-01` fixed by source and regression evidence; `H-02` partially resolved/unverified; `H-03` and `H-04` still exist.

Frontend hiện **NOT SAFE FOR PRODUCTION**. Các rủi ro trực tiếp nhất là logout không blacklist JWT, delete giả/no-op, lifecycle Warehouse Document chưa tích hợp, lỗi submit không hiển thị cho người dùng, tenant ID do UI gửi và public debug route.

Type-check Frontend đã pass trong môi trường tạm có dependency. Full PHPUnit hiện pass `117 tests / 541 assertions`. Chưa có browser smoke test hoặc live authenticated API test trong audit.

## 2. Findings Inventory

### F-01 — API URL không có fallback hoặc fail-fast validation

- **Severity:** High
- **Classification:** Potential issue
- **Module:** API infrastructure / deployment
- **Evidence:** `frontend/src/utils/axios.ts:3–5`; `frontend/.env.example:1`.
- **Problem:** Axios dùng trực tiếp `VITE_API_URL`, trong khi example environment để trống.
- **Expected:** Frontend phải fail rõ ràng khi thiếu API URL hoặc dùng deployment value đã được xác minh.
- **Actual:** Request có thể chạy relative tới frontend origin nếu biến không được inject.
- **Root cause:** Chưa có runtime configuration validation.
- **Business impact:** Toàn bộ API có thể lỗi sau deploy dù build vẫn thành công.
- **Proposed fix:** Xác định contract `VITE_API_URL`, validate lúc startup và thêm deployment smoke test.
- **Dependencies:** Docker/Vite deployment, CORS, Backend base URL.

### F-02 — Logout chỉ clear state phía Frontend

- **Severity:** High
- **Classification:** Confirmed bug
- **Module:** Authentication
- **Evidence:** `frontend/src/stores/auth.store.ts:36–43`; API wrapper `frontend/src/api/auth.api.ts:9–10`; Backend route `routes/api.php:20–22`.
- **Problem:** Store không gọi `POST /api/auth/logout`.
- **Expected:** Backend blacklist JWT, sau đó Frontend clear local session.
- **Actual:** Chỉ xóa local token/state và redirect.
- **Root cause:** Logout API đã có nhưng chưa được nối vào auth store.
- **Business impact:** Token bị logout phía UI vẫn có thể được dùng đến khi hết hạn.
- **Proposed fix:** Gọi API logout, xử lý cả trường hợp request thất bại, sau đó luôn clear local state.
- **Dependencies:** JWT blacklist, Axios 401 handling, auth store.

### F-03 — Permission guard Frontend chỉ kiểm tra token

- **Severity:** Medium
- **Classification:** Potential issue
- **Module:** Router / authorization UX
- **Evidence:** `frontend/src/router/guards.ts:4–27`; Backend permission middleware `routes/api.php:27–100`.
- **Problem:** Guard không kiểm tra permission theo module/action.
- **Expected:** FE có thể ẩn route/action không phù hợp để UX chính xác; Backend vẫn là authorization boundary.
- **Actual:** User có token có thể mở route UI rồi mới nhận 403 từ Backend.
- **Root cause:** Chưa có permission matrix dùng chung ở Frontend.
- **Business impact:** UX sai, thao tác thất bại muộn, khó phân biệt thiếu quyền với lỗi API.
- **Proposed fix:** Đồng bộ permission context từ auth/membership và dùng cho route/menu/action visibility.
- **Dependencies:** User membership, Backend permission mapping, business switching.

### F-04 — Reset filter không reset pagination

- **Severity:** Low
- **Classification:** Confirmed bug
- **Module:** Users list
- **Evidence:** `frontend/src/views/admin/users/UserListView.vue:127–132`.
- **Problem:** Reset filter không đưa page về trang đầu.
- **Expected:** Reset filter phải fetch page 1.
- **Actual:** Có thể tiếp tục fetch trang cuối và hiển thị danh sách rỗng.
- **Root cause:** Pagination state không nằm trong reset routine.
- **Business impact:** Người dùng tưởng không có dữ liệu.
- **Proposed fix:** Reset `page` cùng filter state trước khi fetch.
- **Dependencies:** Shared pagination behavior.

### F-05 / H-03 — Delete controls không thực hiện thao tác

- **Severity:** High
- **Classification:** Confirmed bug
- **Module:** Users, Warehouses, Warehouse Documents, Inventory Opening UI
- **Evidence:** `frontend/src/views/admin/users/UserListView.vue:139–152`; `frontend/src/views/admin/Warehouses/WarehouseListView.vue:64–77`; `frontend/src/views/admin/WarehouseDocuments/WarehouseDocumentView.vue:117–131`; `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue:285–287`.
- **Problem:** Delete action chỉ log hoặc hiển thị cảnh báo.
- **Expected:** Confirmation, API request, loading state, error handling và refresh list.
- **Actual:** Không có mutation thực tế.
- **Root cause:** Delete API/UI flow chưa hoàn tất.
- **Business impact:** Người dùng hiểu sai rằng dữ liệu đã bị xóa.
- **Proposed fix:** Theo từng module, chỉ expose action sau khi Backend delete policy và API contract hoàn chỉnh.
- **Dependencies:** Backend lifecycle/delete policy, permission, audit/history requirements.

### F-06 / H-04 — Inventory Opening DELETE là no-op nhưng trả success

- **Severity:** High
- **Classification:** Confirmed bug
- **Module:** Inventory Opening
- **Evidence:** `app/Http/Controllers/Api/InventoryOpeningController.php:81–89`; `frontend/src/api/inventoryOpening.api.ts` không có delete function.
- **Problem:** Backend trả `delete_success` nhưng không gọi Service/Repository.
- **Expected:** Endpoint phải xóa/reverse theo business policy hoặc trả lỗi rõ ràng.
- **Actual:** Response success-shaped nhưng database không đổi.
- **Root cause:** Controller action chưa triển khai.
- **Business impact:** Client khác có thể mất niềm tin vào trạng thái dữ liệu; rủi ro audit/history.
- **Proposed fix:** Tạm ẩn/disable endpoint hoặc triển khai lifecycle riêng sau quyết định delete.
- **Dependencies:** Inventory ledger, reversal, Q-008 delete lifecycle, authorization.

### F-07 — Inventory Opening submit không hiển thị lỗi

- **Severity:** High
- **Classification:** Confirmed bug
- **Module:** Inventory Opening form
- **Evidence:** `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue:207–233`.
- **Problem:** `handleSubmit()` có `finally` nhưng không có `catch`.
- **Expected:** Hiển thị lỗi 401/403/422/500 và giữ dữ liệu form hợp lý.
- **Actual:** Request fail nhưng không có user-facing notification.
- **Root cause:** Error handling chưa được chuẩn hóa.
- **Business impact:** Người dùng không biết vì sao opening không được tạo/cập nhật.
- **Proposed fix:** Dùng error normalizer chung, map validation errors vào form và thông báo lỗi hệ thống.
- **Dependencies:** Axios error contract, Element Plus form validation.

### F-08 — Warehouse Document submit chỉ log lỗi

- **Severity:** High
- **Classification:** Confirmed bug
- **Module:** Warehouse Documents
- **Evidence:** `frontend/src/views/admin/WarehouseDocuments/WarehouseDocumentView.vue:282–329`.
- **Problem:** Error được ghi console thay vì thông báo/field validation.
- **Expected:** Người dùng nhận được lỗi rõ ràng, loading được reset.
- **Actual:** Có thể không biết submit thất bại.
- **Root cause:** View tự xử lý lỗi, chưa dùng error handling dùng chung.
- **Business impact:** Chứng từ có thể không được lưu nhưng UX vẫn không rõ.
- **Proposed fix:** Chuẩn hóa submit state, API error mapping và retry behavior.
- **Dependencies:** Warehouse Document validation/status contract.

### F-09 — Remote option search có unhandled rejection

- **Severity:** Medium
- **Classification:** Confirmed bug
- **Module:** Warehouse Document options và các remote selectors
- **Evidence:** `frontend/src/views/admin/WarehouseDocuments/WarehouseDocumentView.vue:332–378`.
- **Problem:** Một số option-search request không có `catch`.
- **Expected:** Loading reset và lỗi được xử lý khi request thất bại.
- **Actual:** Có thể phát sinh unhandled rejection hoặc state loading không đúng.
- **Root cause:** Các View tự gọi API nhưng không dùng helper chung.
- **Business impact:** Selector bị treo hoặc console có lỗi runtime.
- **Proposed fix:** Tạo pattern xử lý option loading/error thống nhất.
- **Dependencies:** Axios error normalization, shared selector components.

### F-10 — Delete thiếu confirmation/loading/refresh

- **Severity:** Medium
- **Classification:** Confirmed bug
- **Module:** CRUD list views
- **Evidence:** Các delete handlers tại `UserListView.vue:139–152`, `WarehouseListView.vue:64–77`, `WarehouseDocumentView.vue:117–131`.
- **Problem:** Do delete chưa thực thi nên cũng thiếu toàn bộ state lifecycle.
- **Expected:** Chặn duplicate click, xác nhận, cập nhật list và hiển thị lỗi.
- **Actual:** Action no-op/log-only.
- **Root cause:** Chưa có delete workflow hoàn chỉnh.
- **Business impact:** Dữ liệu list và trạng thái người dùng không đáng tin cậy.
- **Proposed fix:** Xử lý cùng phase với F-05, không sửa riêng UI nếu Backend contract chưa sẵn sàng.
- **Dependencies:** F-05/F-06, delete policy.

### F-11 — Frontend gửi tenant ID/default business ID

- **Severity:** High
- **Classification:** Potential issue, chưa chứng minh Backend bypass
- **Module:** Tenant context
- **Evidence:** `frontend/src/views/admin/users/UserListView.vue:75–88,177–190`; `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue:124–132,207–219`.
- **Problem:** Một số form có thể gửi `business_id`, có nơi dùng default `1`.
- **Expected:** Business context lấy từ membership/auth context; Backend không tin client ID.
- **Actual:** FE có thể gửi tenant ID từ UI payload.
- **Root cause:** Form type/state trộn tenant context với input nghiệp vụ.
- **Business impact:** Sai business context, request bị 403/422 hoặc tạo rủi ro IDOR nếu Backend không bảo vệ.
- **Proposed fix:** Tách trusted business context khỏi form payload; vẫn giữ Backend tenant checks.
- **Dependencies:** Auth store, business switching, `BusinessContext`, API request contracts.

### F-12 — Login validation chưa đầy đủ

- **Severity:** Medium
- **Classification:** Confirmed bug
- **Module:** Authentication UI
- **Evidence:** `frontend/src/views/auth/LoginView.vue`.
- **Problem:** Chưa có bằng chứng validation bắt buộc/format đầy đủ trước submit.
- **Expected:** Validate email/password ở UI và hiển thị field-level errors.
- **Actual:** Dựa nhiều vào generic failure response.
- **Root cause:** Form validation chưa hoàn chỉnh.
- **Business impact:** Request thừa, UX kém, lỗi khó hiểu.
- **Proposed fix:** Thêm validation UI nhưng vẫn giữ Backend validation là nguồn cuối.
- **Dependencies:** Login request contract, error normalizer.

### F-13 — API module `products.api.ts` rỗng/duplicate

- **Severity:** Low
- **Classification:** Confirmed code-quality issue
- **Module:** Product API layer
- **Evidence:** `frontend/src/api/products.api.ts` rỗng; implementation nằm ở `frontend/src/api/product.api.ts`.
- **Problem:** Có hai naming convention cho cùng module.
- **Expected:** Một API module canonical.
- **Actual:** File rỗng có thể khiến import nhầm hoặc tạo duplicate implementation.
- **Root cause:** Module naming chưa được dọn dẹp.
- **Business impact:** Tăng chi phí bảo trì, dễ tạo API call không nhất quán.
- **Proposed fix:** Xác định canonical module và cập nhật imports; không thay đổi contract.
- **Dependencies:** Toàn bộ Product consumers.

### F-14 — Nhiều fetch handlers chỉ `console.error`

- **Severity:** Low
- **Classification:** Confirmed bug
- **Module:** List/detail views
- **Evidence:** Nhiều View trong `frontend/src/views/admin`, đặc biệt Warehouse Documents và các option loaders.
- **Problem:** Lỗi không được hiển thị cho người dùng.
- **Expected:** Notification/empty/error state rõ ràng.
- **Actual:** Chỉ console log hoặc fallback im lặng.
- **Root cause:** Thiếu error handling abstraction dùng chung.
- **Business impact:** Người dùng không phân biệt được empty data và request failure.
- **Proposed fix:** Chuẩn hóa `ApiError` mapping và state model.
- **Dependencies:** F-07, F-08, F-09.

### F-15 — Public debug route

- **Severity:** High
- **Classification:** Confirmed Backend/runtime security issue
- **Module:** API exposure
- **Evidence:** `routes/api.php:102–103`; route list xác nhận `/api/test` tồn tại ngoài JWT group.
- **Problem:** Debug endpoint public.
- **Expected:** Không có debug endpoint production hoặc endpoint phải được bảo vệ.
- **Actual:** Có thể gọi không cần JWT.
- **Root cause:** Route test còn đăng ký.
- **Business impact:** Exposure không cần thiết và có thể tạo attack surface.
- **Proposed fix:** Xóa khỏi production route set hoặc bảo vệ bằng environment/middleware.
- **Dependencies:** Backend routing/deployment.

### F-16 — Chưa xác minh rate limiting cho auth

- **Severity:** Medium
- **Classification:** Unverified
- **Module:** Authentication security
- **Evidence:** `routes/api.php:16–19` không thấy route-level throttle; chưa đủ bằng chứng về global `RateLimiter`.
- **Problem:** Chưa xác định login/register có rate limit hay không.
- **Expected:** Auth public endpoints có throttling phù hợp.
- **Actual:** Chưa thể kết luận.
- **Root cause:** Cấu hình runtime chưa được xác minh đầy đủ.
- **Business impact:** Có thể tăng rủi ro brute-force.
- **Proposed fix:** Kiểm tra `RateLimiter`, middleware stack và production gateway trước khi sửa.
- **Dependencies:** Laravel middleware, ingress/WAF, deployment configuration.

### F-17 — Không có Stock/Movement read API

- **Severity:** Medium
- **Classification:** Confirmed scope gap
- **Module:** Inventory read integration
- **Evidence:** `routes/api.php` không có route đọc Stock/Movement; Frontend không có API module tương ứng.
- **Problem:** Không có contract cho màn hình tồn kho/ledger nếu FE cần sử dụng.
- **Expected:** Có endpoint và FE integration nếu module nằm trong product scope.
- **Actual:** Chưa có route/API.
- **Root cause:** Module chưa được tích hợp hoặc chưa thuộc MVP.
- **Business impact:** Không thể xây dựng stock/ledger UI đầy đủ.
- **Proposed fix:** Xác nhận scope trước; nếu cần, thiết kế API riêng, không tự thêm trong phase sửa FE hiện tại.
- **Dependencies:** Product scope, inventory read model, authorization.

### F-18 — Sort field/direction cần allowlist

- **Severity:** Medium
- **Classification:** Potential issue
- **Module:** List/pagination contract
- **Evidence:** FE types/views gửi `sort_by`/`sort_order`; Backend pagination dùng shared sorting tại `app/Traits/HasApiPagination.php` và các controller gọi paginate.
- **Problem:** Chưa có bằng chứng allowlist nhất quán cho mọi endpoint.
- **Expected:** Mỗi resource chỉ nhận sort columns hợp lệ.
- **Actual:** Có rủi ro dynamic sort field không được kiểm soát.
- **Root cause:** Shared pagination/sorting contract chưa được xác nhận đầy đủ.
- **Business impact:** Request lỗi, behavior không nhất quán hoặc rủi ro identifier injection.
- **Proposed fix:** Backend allowlist theo resource; FE chỉ expose các field được hỗ trợ.
- **Dependencies:** Tất cả list API consumers, pagination tests.

### Historical H-01 — Product Options và Unit snapshot

- **Status:** FIXED by current source; tested by Inventory Opening regression suite.
- **Evidence:** `ProductService::$with`, `ProductController@index`, `InventoryOpeningService`, `InventoryOpeningModuleTest`.
- **Current behavior:** Backend resolve snapshot; FE không gửi snapshot fields; update cùng Product preserve snapshot; đổi Product resolve snapshot mới.
- **Residual risk:** Product Options response vẫn trả raw Eloquent collection và chưa được live HTTP capture.

### Historical H-02 — User Role update

- **Status:** PARTIALLY FIXED / UNVERIFIED.
- **Evidence:** Backend tách ownership endpoint; FE chưa có flow đầy đủ cho ownership change.
- **Required follow-up:** Đối chiếu `user.api.ts`, `UserListView.vue`, `UpdateUserRequest`, `ChangeUserOwnershipRequest` và `UserService`.

### Historical H-05 — Sort allowlist

- **Status:** STILL EXISTS as a hardening concern.
- **Cross-reference:** `F-18`.

## 3. Fix Priority

### P0 — Critical

Hiện chưa có finding Critical.

### P1 — High, trước production

1. `F-15`: bảo vệ/xóa public debug route.
2. `F-02`: logout phải blacklist JWT.
3. `F-01`: xác minh và fail-fast API URL.
4. `F-11`: tách tenant context khỏi form payload.
5. `F-07`, `F-08`: không để mutation fail im lặng.
6. `F-05`, `F-06`: không cho UI/API trả success giả về delete.

Đây là các finding có thể gây lỗi bảo mật, false success hoặc mất khả năng vận hành trực tiếp.

### P2 — Medium, đợt sửa kế tiếp

1. `F-03`: permission-aware routing/menu UX.
2. `F-09`, `F-10`, `F-14`: chuẩn hóa loading/error state.
3. `F-12`: login form validation.
4. `F-16`: xác minh và bổ sung rate limiting nếu thiếu.
5. `F-17`: xác nhận scope Stock/Movement.
6. `F-18`/`H-05`: Backend sort allowlist.

### P3 — Low, cải thiện sau

1. `F-04`: reset pagination.
2. `F-13`: dọn API module duplicate/rỗng.

## 4. Implementation Plan

### Phase 0 — Baseline và contract freeze

**Mục tiêu:** cố định evidence trước khi sửa.

- **Findings:** tất cả.
- **Files dự kiến:** không bắt buộc sửa; dùng các file hiện tại để lập baseline.
- **Steps:**
  1. Ghi nhận API route list.
  2. Chạy full PHPUnit.
  3. Chạy Frontend type-check/build.
  4. Capture API envelope và validation responses ở môi trường có auth.
  5. Chốt danh sách permission và business context.
- **Tests:** route list, full PHPUnit, type-check, build, API smoke.
- **Acceptance criteria:** mọi finding có evidence hoặc được đánh dấu unverified.
- **Risks:** môi trường local có thể khác production.
- **Gate:** không bắt đầu sửa auth/tenant trước khi xác nhận context contract.

### Phase 1 — Security và authentication

**Mục tiêu:** loại bỏ rủi ro auth, tenant context và public exposure.

- **Findings:** `F-01`, `F-02`, `F-03`, `F-11`, `F-15`, `F-16`.
- **Files dự kiến:**
  - `frontend/src/utils/axios.ts`
  - `frontend/src/stores/auth.store.ts`
  - `frontend/src/api/auth.api.ts`
  - `frontend/src/router/guards.ts`
  - `frontend/src/views/admin/users/UserListView.vue`
  - Backend route/middleware files nếu cần cho `F-15`/`F-16`
- **Steps:**
  1. Xác định `VITE_API_URL` bắt buộc.
  2. Nối logout store với Backend logout.
  3. Chuẩn hóa 401/expired-token behavior.
  4. Tách business context khỏi form data.
  5. Đối chiếu permission matrix FE/BE.
  6. Xác minh rate limiting trước khi thay đổi Backend.
  7. Bảo vệ hoặc loại bỏ debug route.
- **Tests:**
  - Auth API integration.
  - JWT blacklist sau logout.
  - 401/403 handling.
  - Business A/B tenant tests.
  - Permission route tests.
  - Debug route exposure test.
- **Acceptance criteria:**
  - Logout token cũ bị từ chối.
  - Không có default business ID hardcoded.
  - Debug route không public.
  - Thiếu API URL fail rõ ràng.
- **Risks:** ảnh hưởng startup auth, business switching và deployment.
- **Gate:** security regression pass và API URL được xác nhận trên môi trường chạy thật.

### Phase 2 — Mutation error handling và form integrity

**Mục tiêu:** mọi create/update/search failure đều hiển thị đúng.

- **Findings:** `F-07`, `F-08`, `F-09`, `F-12`, `F-14`.
- **Files dự kiến:**
  - `frontend/src/utils/axios.ts`
  - `frontend/src/utils/notify.ts`
  - `frontend/src/views/auth/LoginView.vue`
  - `frontend/src/views/admin/InventoryOpenings/InventoryOpeningView.vue`
  - `frontend/src/views/admin/WarehouseDocuments/WarehouseDocumentView.vue`
  - Các View có remote option/list fetch
- **Steps:**
  1. Chuẩn hóa error shape.
  2. Map 422 vào field errors.
  3. Bảo đảm loading reset ở success/failure.
  4. Chống duplicate submit.
  5. Thêm catch cho remote options.
  6. Thêm validation login.
- **Tests:**
  - Component tests cho submit failure.
  - API 401/403/422/500 tests.
  - Remote search failure tests.
  - Login validation tests.
- **Acceptance criteria:** không còn mutation failure chỉ xuất hiện trong console.
- **Risks:** Backend validation key/message có thể khác giữa module.
- **Gate:** error matrix được kiểm thử với response thật.

### Phase 3 — Delete và Warehouse Document lifecycle

**Mục tiêu:** loại bỏ UI false success và hoàn thiện lifecycle đúng contract.

- **Findings:** `F-05`, `F-06`, `F-10`, `H-03`, `H-04`.
- **Files dự kiến:**
  - Delete-capable API modules.
  - `UserListView.vue`
  - `WarehouseListView.vue`
  - `WarehouseDocumentView.vue`
  - `InventoryOpeningView.vue`
  - Backend delete/controller/service files khi contract đã được phê duyệt.
- **Steps:**
  1. Quyết định delete policy từng resource.
  2. Không expose action nếu Backend chưa hỗ trợ thật.
  3. Implement confirmation/loading/error/refresh.
  4. Thêm confirm/cancel Warehouse Document API calls.
  5. Không triển khai Inventory Opening delete ngoài business decision.
- **Tests:**
  - Delete success/failure.
  - Permission denied.
  - Refresh after mutation.
  - Warehouse confirm/cancel lifecycle.
  - Inventory Opening no-op regression test.
- **Acceptance criteria:** không endpoint nào trả success nếu state không đổi.
- **Risks:** inventory ledger/history không cho phép delete đơn giản.
- **Gate:** Backend lifecycle và audit/history policy được phê duyệt.

### Phase 4 — Contract hardening và list UX

**Mục tiêu:** giảm mismatch và behavior không nhất quán giữa các list API.

- **Findings:** `F-04`, `F-13`, `F-17`, `F-18`, `H-01`, `H-02`, `H-05`.
- **Files dự kiến:**
  - `frontend/src/api/products.api.ts`
  - `frontend/src/api/product.api.ts`
  - List types/views
  - `app/Traits/HasApiPagination.php`
  - Product Options transformer/controller nếu contract cần explicit hơn
  - User role/ownership consumers
- **Steps:**
  1. Chuẩn hóa API module naming.
  2. Reset page khi reset filter.
  3. Backend allowlist sort fields.
  4. Xác nhận Product Options nested Unit contract.
  5. Hoàn tất User Role/ownership mapping.
  6. Xác nhận Stock/Movement scope.
- **Tests:**
  - Pagination/filter/sort contract tests.
  - Product Options response tests.
  - User role/ownership integration tests.
  - Type-level request/response tests.
- **Acceptance criteria:** mọi sort field FE gửi đều được Backend hỗ trợ/allowlist; không còn API module duplicate.
- **Risks:** shared pagination thay đổi có thể ảnh hưởng nhiều module.
- **Gate:** toàn bộ list API regression pass.

### Phase 5 — Runtime/browser verification

**Mục tiêu:** xác minh behavior không thể chứng minh bằng source hoặc PHPUnit.

- **Findings:** residual risks của `F-01`, `F-02`, `F-03`, `F-07`, `F-08`, `F-09`, `F-11`, `H-01`.
- **Steps:**
  1. Login với owner/manager/staff.
  2. Logout và thử dùng token cũ.
  3. Chuyển Business.
  4. Mở direct URL thiếu permission.
  5. Tạo/cập nhật Inventory Opening.
  6. Gửi validation-invalid request.
  7. Xác minh CORS và API URL.
  8. Thử network failure/timeout.
- **Tests:** Browser smoke, authenticated API integration, security/permission matrix.
- **Acceptance criteria:** không có false success, tenant cross-read/write hoặc silent failure.
- **Risks:** cần dữ liệu và credential test an toàn.
- **Gate:** runtime report có request/response evidence.

## 5. FE–BE Contract Fix Matrix

| Module | API | Current Problem | Expected Contract | Proposed Fix | Backend Dependency | Test |
|---|---|---|---|---|---|---|
| Auth | `POST auth/logout` | Store không gọi API | JWT phải bị blacklist | Nối auth store với logout API | JWT blacklist route | Logout/token reuse |
| Auth | `POST auth/login` | FE validation yếu | Email/password hợp lệ trước submit | Thêm form validation | Login request contract | Component + API 422 |
| Auth | `GET auth/me` | FE không expose wrapper | Startup có thể xác minh session server | Quyết định có cần me flow | Auth response contract | Refresh/startup auth |
| Users | CRUD users | Delete/ownership chưa đầy đủ | Delete và ownership theo permission endpoint | Tách API actions, không gửi owner generic | User policies/requests | Permission/ownership tests |
| Users | User update | Role mapping chưa đủ evidence | Role/ownership đúng endpoint | Xác minh H-02 trước sửa | `ChangeUserOwnershipRequest` | Role integration |
| Units | CRUD units | FE thiếu delete flow | Delete contract rõ ràng | Chỉ expose khi Backend delete hoạt động | Unit delete policy | CRUD/delete |
| Warehouses | CRUD warehouses | Delete UI no-op | Delete response phản ánh state thật | Implement hoặc ẩn action | Warehouse delete route | CRUD/delete |
| Categories | CRUD categories | FE thiếu delete | CRUD đầy đủ nếu UI hỗ trợ | Bổ sung theo Backend policy | Category delete route | CRUD/delete |
| Products | Product Options | Raw model/nested Unit chưa explicit | Option response ổn định | Transformer/contract test nếu cần | Product eager load | Product options |
| Products | Product delete | FE chưa tích hợp | Delete thật hoặc không expose | API function + UI flow | Product delete policy | Delete/permission |
| Customers | Customer CRUD | FE thiếu delete | Contract đồng nhất | Bổ sung/ẩn action | Customer delete route | CRUD/delete |
| Suppliers | Supplier CRUD | FE thiếu delete | Contract đồng nhất | Bổ sung/ẩn action | Supplier delete route | CRUD/delete |
| Warehouse Documents | confirm/cancel | FE chưa gọi action | Lifecycle action phải có API/UI | Thêm action functions và state | Status transition rules | Confirm/cancel |
| Warehouse Documents | create/update | Lỗi chỉ log | 422/500 hiển thị rõ | Error normalizer + form mapping | Request validation | Submit failure |
| Inventory Opening | create/update | Legacy snapshot fields trước đây có thể bị tin | FE gửi Product input; BE resolve snapshot | Đã triển khai, giữ regression | Product/Unit tenant scope | 38 opening tests |
| Inventory Opening | delete | Backend success giả/no-op | Không false success | Tạm ẩn/sửa contract theo policy | Ledger/delete decision | No-op regression |
| Stock/Movement | read | Không có route/API | Chỉ thêm nếu module thuộc scope | Xác nhận product scope trước | Inventory read model | API integration |
| List APIs | sort | Allowlist chưa đủ evidence | Chỉ sort cột hợp lệ | Backend allowlist + FE restriction | Shared pagination | Sort contract |

## 6. Regression Test Plan

### Đã có bằng chứng

- Full PHPUnit: `117 tests / 541 assertions` — pass.
- Inventory Opening regression: snapshot, tenant, rollback, movement/reversal — pass.
- Frontend `vue-tsc --build` — pass trong thư mục tạm có dependency.
- Route list API — pass.

### Cần bổ sung

#### Unit/component tests

- Axios error normalization.
- Login required-field validation.
- Logout store gọi API và clear state khi API lỗi.
- Pagination reset.
- Delete confirmation/loading.
- Inventory Opening submit 422 mapping.
- Warehouse Document submit/remote option failure.
- Permission-aware menu/route visibility.

#### API integration tests

- Login/logout/token blacklist.
- 401 expired token.
- 403 permission denied.
- 422 field validation.
- Business A/B switching.
- Product Options nested Unit response.
- Sort allowlist.
- Warehouse confirm/cancel.

#### Browser/runtime tests

- Login, refresh, logout.
- Direct route access thiếu permission.
- CORS/API URL.
- Create/update Inventory Opening.
- Product change và Unit read-only.
- Network timeout/offline.
- Duplicate submit.

#### Security tests

- Cross-tenant Product/Warehouse/Opening IDs.
- Client-supplied `business_id`.
- User ownership escalation.
- Public debug route.
- Auth rate limiting.

### Chưa thể chạy trong audit

- Browser automation.
- Live authenticated HTTP calls.
- Production deployment smoke test.
- Concurrent MySQL behavior từ Frontend.
- Rate-limit verification nếu chưa có deployment/gateway evidence.

## 7. Risk & Dependency Register

| Risk/Dependency | Ảnh hưởng | Điều kiện xử lý |
|---|---|---|
| JWT logout/blacklist | Auth/security | Chốt sequence logout và 401 handling |
| `VITE_API_URL` | Toàn bộ API | Xác minh deployment env/CORS |
| Business context | Tenant isolation | Không dùng default ID; kiểm tra membership |
| Delete lifecycle | Users, warehouses, documents, openings | Có policy rõ ràng trước khi expose UI |
| Inventory ledger | Inventory Opening delete/update | Giữ append-only/reversal invariant |
| Warehouse status transitions | Warehouse Documents | FE phải dùng đúng Backend lifecycle |
| Shared sort/pagination | Tất cả list API | Allowlist và regression toàn module |
| Product Options raw response | Product/Inventory Opening | Explicit response contract hoặc contract test |
| Auth rate limiting | Login/register | Kiểm tra Laravel/gateway trước khi kết luận |
| Stock/Movement scope | Inventory UI | Business owner xác nhận module scope |
| Dependency vulnerabilities | Frontend build/runtime | Review 16 audit warnings; không tự động chạy `npm audit fix` |
| Missing frontend test framework | UI regression | Chốt framework/test strategy trước khi mở rộng component tests |

## 8. Progress Tracking

### Current findings

- [ ] F-01 Pending
- [ ] F-02 Pending
- [ ] F-03 Pending
- [ ] F-04 Pending
- [ ] F-05 Pending
- [ ] F-06 Pending
- [ ] F-07 Pending
- [ ] F-08 Pending
- [ ] F-09 Pending
- [ ] F-10 Pending
- [ ] F-11 Pending
- [ ] F-12 Pending
- [ ] F-13 Pending
- [ ] F-14 Pending
- [ ] F-15 Pending
- [ ] F-16 Pending
- [ ] F-17 Pending
- [ ] F-18 Pending

### Historical findings

- [x] H-01 Implemented — source and regression evidence available
- [x] H-01 Tested — Inventory Opening feature tests pass
- [ ] H-02 Pending — partially resolved/unverified
- [ ] H-03 Pending — tracked by F-05
- [ ] H-04 Pending — tracked by F-06
- [ ] H-05 Pending — tracked by F-18

Không đánh dấu `Implemented`, `Tested` hoặc `Verified` cho các finding còn lại khi chưa có evidence tương ứng.

