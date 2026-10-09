# Backend Bug Fix & Improvement Roadmap

> **Phạm vi tài liệu:** kế hoạch remediation tĩnh, được xác minh lại với source và tài liệu hiện có tại thời điểm 2026-11-04. Đây không phải xác nhận đã sửa hoặc đã triển khai. Trạng thái từng task được quản lý trong Task Register; task chờ quyết định nghiệp vụ chưa có được đánh dấu **Blocked**.

## 1. Executive Summary

Audit xác nhận các rủi ro trọng yếu trong phân quyền giữa nhiều Business, gán quyền owner, sửa tài khoản toàn cục, liên kết foreign key chéo Business, tính nhất quán tồn kho và luồng xác nhận phiếu kho. Một số đường API hiện báo thành công nhưng không thực hiện (xóa Inventory Opening); một số đường khác có thể lỗi runtime (xóa Warehouse Document). Cấu hình lỗi production và các quy tắc tồn kho còn phụ thuộc cấu hình triển khai hoặc quyết định nghiệp vụ, nên không được coi là đã xác minh đầy đủ.

Kế hoạch chia thành **6 phase**, gồm **25 task**. Ưu tiên trước production là thống nhất business context và quyền, ngăn privilege escalation, sửa xử lý tài khoản/JWT, đóng lỗ hổng tenant FK, làm đúng ledger/snapshot, hoàn thiện posting có transaction/idempotency, và loại bỏ rò rỉ exception. Các lựa chọn về module entitlement, quy đổi unit, tồn âm, costing và master data inactive phải được chủ nghiệp vụ xác nhận trước khi khóa hành vi tương ứng. Tài liệu này cũng quản lý lifecycle, approval gate, finding phát sinh, thứ tự triển khai và tiến độ.

**Nguyên tắc tồn kho:** `inventory_stock_movements` là lịch sử các biến động đã ghi nhận; `inventory_stocks` là snapshot hiện tại. Không được sửa snapshot độc lập mà không có movement tương ứng hoặc phương án rebuild/reconciliation có kiểm soát.

## 2. Audit Scope and Limitations

- Đối chiếu báo cáo static audit trước với `docs/PROJECT_WORKFLOW_WIKI.md`, `docs/ENVIRONMENT_ARCHITECTURE.md`, `docs/unresolved-security-and-production-issues.md` và source liên quan trong `app/`, `routes/`, `database/migrations/`, `database/seeders/`, `tests/`, `Dockerfile` và Docker Compose.
- Truy vết các luồng auth/tenant, master data, Inventory Opening, Warehouse Document, queue posting, exception response, seed và môi trường deploy.
- Không chạy test, migration, seeder, không kết nối/ghi database. Kế hoạch này không xác minh dữ liệu production đã có, cấu hình hạ tầng thực tế, reverse proxy, secret manager hoặc việc các finding đã được vá ngoài repository.
- Phân loại “Confirmed” nghĩa là hiện tượng được chứng minh trong source; “Needs Re-verification” nghĩa là thiếu thông tin runtime/deployment để kết luận ảnh hưởng thực tế.
- B-01–B-05 là quyết định nghiệp vụ chưa được Wiki quy định đầy đủ; roadmap không tự chọn hành vi thay cho chủ nghiệp vụ.

## 3. Current Backend Risk Overview

| Nhóm rủi ro | Hiện trạng xác minh | Ưu tiên |
|---|---|---|
| Authorization đa Business | Permission có thể dựa trên membership từ JWT trong khi service scope theo `business_id` được chọn; thao tác owner/account có thể vượt phạm vi dự kiến. | Must fix before production |
| Tenant foreign keys | Một số request update không scope FK theo business; không có tenant global scope hoặc composite FK bảo vệ thay thế. | Must fix before production |
| Inventory integrity | Update Inventory Opening ghi movement đầy đủ lần nữa nhưng ghi đè snapshot; lịch sử và snapshot có thể lệch. | Must fix before production |
| Warehouse Document | Không có API confirm/cancel; posting job chỉ claim trạng thái rồi dừng; retry/recovery chưa được thiết kế. | Must fix before production nếu vận hành kho |
| API runtime/information disclosure | Exception handler có thể trả `message`, `file`, `line`; document DELETE dùng base repository chưa khởi tạo; Inventory Opening DELETE trả thành công giả. | Must fix before production |
| Validation/master data | Một số nullable rule xung đột NOT NULL; soft delete unit/category có thể làm relation Product biến mất; lựa chọn master inactive chưa quy định. | Must fix / clarify |
| Seeder/production | Seeder giả định ID và không dọn đầy đủ ledger/snapshot; compose/image có defaults development nhưng production deployment thực tế chưa được xác minh. | Should fix / verify before release |

## 4. Findings Register (F-01 to F-15)

| Finding ID | Tiêu đề | Mức độ | Trạng thái xác minh hiện tại | Phase | Task IDs |
|---|---|---:|---|---|---|
| F-01 | Business context giữa permission và business được chọn không nhất quán | High | Confirmed | 1 | BE-001 |
| F-02 | Manager có thể gán `is_owner=true` | High | Confirmed | 1 | BE-002 |
| F-03 | Manager có thể sửa password/`is_active` toàn cục | High | Confirmed | 1 | BE-003 |
| F-04 | JWT hiện có vẫn được chấp nhận sau khi user bị disable | Medium | Confirmed | 1 | BE-004 |
| F-05 | Update Warehouse Document không tenant-scope các FK | High | Confirmed | 1 | BE-005 |
| F-06 | Inventory Opening update làm lệch movement và stock snapshot | High | Confirmed | 2 | BE-006, BE-007 |
| F-07 | Warehouse Document lifecycle/posting chưa hoàn chỉnh | High | Confirmed | 3 | BE-008, BE-009, BE-010, BE-011 |
| F-08 | Inherited delete dùng repository base chưa khởi tạo | Medium | Confirmed | 3 | BE-012 |
| F-09 | Inventory Opening DELETE trả thành công nhưng không xóa | Medium | Confirmed | 3 | BE-013 |
| F-10 | API exception response lộ chi tiết nội bộ | High | Confirmed | 4 | BE-014 |
| F-11 | Login/register chưa có app-level rate limit | Medium | Confirmed trong routes/app; hạ tầng ngoài repo chưa xác minh | 4 | BE-015 |
| F-12 | Một số rule `nullable` xung đột cột NOT NULL | Medium | Confirmed | 4 | BE-016 |
| F-13 | Soft-delete Unit/Category có thể làm Product mất relation | Medium | Confirmed | 4 | BE-017 |
| F-14 | Demo seed giả định ID và dọn thiếu ledger/snapshot | Medium | Confirmed | 5 | BE-018 |
| F-15 | Defaults Docker/environment không phù hợp production nếu dùng nguyên trạng | Medium | Needs Re-verification: compose được mô tả là dev/test; deployment production ngoài repo chưa thấy | 5 | BE-019 |

### Finding bổ sung đã xác minh

| ID | Tiêu đề | Mức độ | Trạng thái | Phase | Task |
|---|---|---:|---|---|---|
| A-01 | API không đưa `is_price_includes_tax` qua validation | Medium | Confirmed | 4 | BE-025 |

`WarehouseDocumentService::prepareDocumentPayloadAndRows()` có nhánh đọc `is_price_includes_tax`, nhưng `StoreWarehouseDocumentRequest` và `UpdateWarehouseDocumentRequest` không khai báo field này; Controller truyền `$request->validated()`. Vì vậy API hiện không kích hoạt được nhánh tính giá đã gồm thuế. Cần xác nhận API có chủ đích hỗ trợ lựa chọn này không trước khi mở field.

## 5. Business Clarifications Required (B-01 to B-05)

| ID | Câu hỏi cần chốt | Bằng chứng hiện tại | Task bị ảnh hưởng |
|---|---|---|---|
| B-01 | Business module `inactive`/hết hạn có phải chặn API tương ứng, hay chỉ là cấu hình/hiển thị? | `CheckPermission` kiểm tra role permission; không thấy kiểm tra `BusinessModule`. Wiki nói module bật/tắt theo Business nhưng không nói rõ enforcement boundary. | BE-020 |
| B-02 | Cho phép đơn vị khác unit gốc Product không? Nếu có, cần định nghĩa tỷ lệ/quy tắc quy đổi và làm tròn thế nào. | Opening/document nhận `unit_id`; `inventory_stocks` cộng quantity theo product/warehouse nhưng không chứa unit hoặc conversion. | BE-009, BE-021 |
| B-03 | Xuất kho có được làm tồn âm không? Nếu không, thời điểm và cách xử lý đồng thời cần chốt. | Wiki chưa quy định; posting document chưa được triển khai nên hiện chưa có kiểm tra tồn âm ở luồng này. | BE-009, BE-022 |
| B-04 | Costing khi nhập/xuất: dùng giá dòng, giá vốn Product, Weighted Average hay phương pháp khác? FIFO/LIFO/Weighted Average đang là roadmap, chưa phải quy tắc hiện hành. | Wiki nói costing engine là phase sau; movement cần `unit_cost`/`value_delta`, nhưng document posting chưa xác định nguồn giá. | BE-009, BE-023 |
| B-05 | Có cho phép chọn Unit/Category/Product/Warehouse inactive trong chứng từ hoặc cập nhật Product không? | Các kiểm tra ownership không đồng nhất việc kiểm tra active; Wiki chưa nêu điều kiện này. | BE-024 |

## 6. Remediation Roadmap

| Phase | Mục tiêu | Tasks | Điều kiện hoàn tất |
|---|---|---|---|
| 0 – Preparation and Business Clarification | Xác nhận findings, chốt phạm vi vận hành, ghi quyết định nghiệp vụ trước khi khóa behavior. | Chuẩn bị/decision gate cho BE-020–BE-024 và A-01; trạng thái được theo dõi trong task liên quan. | Có owner và quyết định được ghi nhận cho từng B-01–B-05; không code theo giả định. |
| 1 – Security and Multi-tenancy | Đồng nhất business context, quyền, membership, JWT và ownership FK. | BE-001–BE-005 | Permission, validation, service data scope cùng dùng business được resolve; regression test tenant/role pass. |
| 2 – Inventory Data Integrity | Bảo toàn quan hệ movement ledger ↔ stock snapshot, historical data, transaction và concurrency. | BE-006–BE-007 | Update opening không tạo sai số dư; historical discrepancies được đánh giá/reconcile có audit trail. |
| 3 – Warehouse Document Lifecycle | Xác định transition API, posting job, duplicate/retry behavior, delete và cancel. | BE-008–BE-013 | Confirm/posting atomic, idempotent; trạng thái terminal có định nghĩa; không bỏ sót hoặc nhân đôi movement. |
| 4 – API, Validation, and Master Data | An toàn exception, rate limiting, rules/schema, soft-delete và tax API. | BE-014–BE-017, BE-025 | API lỗi đúng status/response; request không nhận dữ liệu DB-invalid; relation lifecycle rõ ràng. |
| 5 – Seeder and Production Readiness | Seeder repeatable, deployment config production được xác minh và tách khỏi dev. | BE-018–BE-019 | Seed demo không tạo dữ liệu chéo tenant/ledger lệch; production config được rà soát trước release. |

## 7. Detailed Implementation Tasks

> Checkbox biểu thị acceptance criteria đã hoàn tất. Implementation Status, Review Status và các trường quản lý được duy trì tại Task Register; không đánh dấu hoàn tất chỉ vì đã phân tích hoặc cập nhật roadmap.

### Phase 0 – Preparation and Business Clarification

#### [ ] BE-020 – Chốt chính sách API khi Business module bị tắt

- **Finding ID:** B-01 · **Priority:** Medium · **Category:** Security · **Current status:** Not Started · **Blocker:** Business Decision Required.
- **Problem description:** Route permissions hiện không kiểm tra module status; chưa rõ module flag có phải quyền truy cập API.
- **Root cause:** `CheckPermission` chỉ gọi role permission; không có policy module entitlement thống nhất theo Business.
- **Expected behavior:** API cho module được phép hoặc bị chặn theo quyết định chính thức; không suy ra hành vi từ UI.
- **Affected files/classes:** `app/Models/BusinessModule.php`, `app/Http/Middleware/CheckPermission.php`, `app/Http/Middleware/JwtMiddleware.php`, `routes/api.php`, `docs/PROJECT_WORKFLOW_WIKI.md`.
- **Suggested steps:** hỏi owner nghiệp vụ; ghi rõ trạng thái/date semantics và module-to-route mapping; nếu cần enforce, thiết kế middleware/service dùng business context đúng; không trộn entitlement với role permission.
- **Dependencies:** Quyết định B-01; BE-001 để middleware dùng đúng business.
- **Required tests:** Business có module active/inactive/không có record/hết hạn; kiểm tra role có quyền vẫn bị chặn khi entitlement off nếu đó là quyết định.
- **Acceptance criteria:** B-01 được ghi nhận; hành vi đã quyết định được enforce nhất quán và có test.
- **Risks/regressions:** Có thể chặn API hiện đang được sử dụng nếu module record thiếu; cần migration/data readiness plan nếu áp enforcement.

#### [ ] BE-021 – Chốt mô hình đơn vị đo và conversion

- **Finding ID:** B-02 · **Priority:** High · **Category:** Inventory · **Current status:** Not Started · **Blocker:** Business Decision Required.
- **Problem description:** Movement lưu unit nhưng stock snapshot tổng hợp quantity theo product mà không có unit; đơn vị dòng có thể không phải unit gốc Product.
- **Root cause:** Chưa có conversion model hoặc quy định chỉ sử dụng đơn vị gốc.
- **Expected behavior:** Mọi quantity đưa vào snapshot phải cùng canonical unit hoặc có conversion rõ ràng và truy vết được.
- **Affected files/classes:** `Product`, `Unit`, `WarehouseDocumentDetail`, `InventoryOpening`, `InventoryStockMovement`, các request inventory/document, migrations tương ứng.
- **Suggested steps:** chốt chỉ-unit-gốc hay conversion; định nghĩa precision/rounding; sau quyết định thiết kế validation và schema tối thiểu; cập nhật Wiki trước implementation.
- **Dependencies:** Quyết định B-02; BE-009 phải chờ mô hình quantity được chốt.
- **Required tests:** Unit khác base unit; conversion boundary/rounding; quantity ledger và snapshot cùng canonical unit.
- **Acceptance criteria:** Quy tắc unit và conversion được tài liệu hóa, schema/API phù hợp, không cộng quantity khác đơn vị trực tiếp.
- **Risks/regressions:** Thay đổi schema hoặc dữ liệu historical; cần kế hoạch backfill trước khi rollout.

#### [ ] BE-022 – Chốt chính sách tồn kho âm và kiểm soát xuất đồng thời

- **Finding ID:** B-03 · **Priority:** High · **Category:** Inventory · **Current status:** Not Started · **Blocker:** Business Decision Required.
- **Problem description:** Chưa có quyết định cho phép hay cấm tồn âm; khi posting được bật, kiểm tra thiếu sẽ cho phép xuất vượt tồn.
- **Root cause:** Wiki chưa định nghĩa negative-stock policy; document posting chưa triển khai.
- **Expected behavior:** Export posting áp dụng chính sách đã chốt một cách transaction-safe, bao gồm hai request cạnh tranh trên cùng stock key.
- **Affected files/classes:** Inventory posting service (chưa có), `InventoryStockRepository`, `InventoryStock`, `ProcessWarehouseDocumentInventory`, Warehouse Document lifecycle.
- **Suggested steps:** chốt allow/deny/override policy; định nghĩa thời điểm kiểm tra; thiết kế row lock/atomic update phù hợp DB engine; xử lý sai lệch snapshot.
- **Dependencies:** Quyết định B-03; BE-006 và BE-009.
- **Required tests:** Xuất đúng tồn, vượt tồn, tồn bằng 0, hai export đồng thời, rollback khi không đủ tồn.
- **Acceptance criteria:** Không thể vượt chính sách dưới concurrent posting; không có snapshot âm ngoài trường hợp được cho phép.
- **Risks/regressions:** Lock contention và thay đổi hành vi hiện tại; cần test trên DB engine production.

#### [ ] BE-023 – Chốt chính sách giá vốn và valuation

- **Finding ID:** B-04 · **Priority:** High · **Category:** Inventory · **Current status:** Not Started · **Blocker:** Business Decision Required.
- **Problem description:** Movement cần `unit_cost`/`value_delta`, nhưng chưa xác định nguồn giá nhập, giá xuất và phương pháp valuation.
- **Root cause:** Wiki để FIFO/LIFO/Weighted Average ở roadmap; current document price/tax không được định nghĩa là inventory cost.
- **Expected behavior:** Posting sử dụng costing policy được phê duyệt; giá trị movement và snapshot khớp quy tắc đó.
- **Affected files/classes:** `InventoryStockMovement`, `InventoryStock`, `WarehouseDocumentDetail`, Product cost fields, posting service/job, movement/stock migrations.
- **Suggested steps:** chốt phương pháp và ngày hiệu lực; xác định import cost, export cost, tax/freight treatment, rounding; ghi vào Wiki; thiết kế ledger/rebuild.
- **Dependencies:** Quyết định B-04; B-02 nếu costing theo canonical unit; BE-009.
- **Required tests:** Nhiều lần nhập với giá khác nhau, xuất một phần, decimal rounding, replay/rebuild theo phương pháp đã chọn.
- **Acceptance criteria:** Mỗi posting có cost source xác định; tổng `value_delta` và valuation snapshot được chứng minh bằng test.
- **Risks/regressions:** Thay đổi historical valuation; cần quyết định backfill không sửa ledger bất biến.

#### [ ] BE-024 – Chốt khả năng chọn master data inactive

- **Finding ID:** B-05 · **Priority:** Medium · **Category:** Data Integrity · **Current status:** Not Started · **Blocker:** Business Decision Required.
- **Problem description:** Một số luồng chỉ kiểm tra business ownership, không kiểm tra trạng thái `is_active`/`status`; hành vi chọn master inactive không thống nhất.
- **Root cause:** Wiki chỉ yêu cầu ownership, chưa quy định lifecycle/selection rule cho inactive records.
- **Expected behavior:** FormRequest/Service nhất quán với quyết định về master inactive; lịch sử chứng từ cũ vẫn đọc được.
- **Affected files/classes:** ProductService; Store/Update Product, Warehouse Document và Inventory Opening requests/services; Warehouse, Product, Unit, Category models.
- **Suggested steps:** chốt entity nào được chọn mới, entity nào chỉ cấm dùng mới; không cấm đọc lịch sử; thêm rule ở lớp nghiệp vụ thống nhất.
- **Dependencies:** Quyết định B-05.
- **Required tests:** Tạo/update transaction với master active/inactive; đọc chứng từ đã lưu khi master chuyển inactive.
- **Acceptance criteria:** Hành vi selection có tài liệu và test; không làm mất khả năng truy vết lịch sử.
- **Risks/regressions:** Có thể chặn workflow đang hợp lệ; tránh dùng `is_active` không tồn tại trên Warehouse nếu schema dùng status khác.

### Phase 1 – Security and Multi-tenancy

#### [ ] BE-001 – Đồng nhất business context giữa authorization và data access

- **Finding ID:** F-01 · **Priority:** High · **Category:** Security · **Current status:** Not Started.
- **Problem description:** Membership từ JWT có thể khác Business mà request chọn; permission và service khi đó không đánh giá cùng tenant.
- **Root cause:** `CheckPermission` gọi `User::hasPermission()` mà không truyền selected business; `BusinessContext` có thể resolve Business khác membership JWT.
- **Expected behavior:** Một business context đã được xác thực được sử dụng xuyên suốt permission, validation, service và repository.
- **Affected files/classes:** `JwtMiddleware`, `BaseBusinessRequest`, `BusinessContext`, `CheckPermission`, `User::resolveScopedMembership()/hasPermission()`, routes và permission tests.
- **Suggested steps:** định nghĩa nguồn selected business; validate membership active; đưa resolved context vào request/container; truyền context đó cho permission check; bảo đảm không fallback sang membership khác ngoài ý muốn.
- **Dependencies:** Nền tảng cho BE-002–BE-005; cân nhắc module gating BE-020.
- **Required tests:** User có owner ở A và staff ở B, token A nhưng chọn B; đổi business hợp lệ; business không thuộc membership; permission và query cùng scope.
- **Acceptance criteria:** Không có thao tác được authorize bằng role Business A nhưng chạy dữ liệu Business B; existing single-business requests tiếp tục hoạt động.
- **Risks/regressions:** Thay đổi JWT/business switching behavior; cần giữ tương thích client đã gửi `business_id`.

#### [ ] BE-002 – Chặn gán quyền owner ngoài quyền hạn

- **Finding ID:** F-02 · **Priority:** High · **Category:** Security · **Current status:** Not Started.
- **Problem description:** Manager được tạo/cập nhật user nhưng request cho phép `is_owner`; `is_owner=true` nhận toàn quyền.
- **Root cause:** Request chỉ validate kiểu/enum; Service ghi membership fields mà không authorize actor.
- **Expected behavior:** Chỉ actor được policy cho phép mới có thể cấp/thu hồi owner; không thể dùng role/is_owner không nhất quán để leo quyền.
- **Affected files/classes:** `StoreUserRequest`, `UpdateUserRequest`, `UserService::create()/update()`, `User::hasPermission()`, `UserController`, permission tests.
- **Suggested steps:** xác định policy owner transfer; kiểm tra actor theo membership của business đã resolve; khóa field nhạy cảm theo actor; audit thay đổi role/owner.
- **Dependencies:** BE-001 để actor authorization dùng đúng business; không phụ thuộc role map mới nếu policy hiện hành được giữ.
- **Required tests:** Manager gửi `is_owner=true`, role owner, chuyển owner; owner thao tác hợp lệ; actor không có quyền bị từ chối và không đổi DB.
- **Acceptance criteria:** Không thể leo lên owner từ manager/staff; owner transfer hợp lệ tuân thủ policy và có audit.
- **Risks/regressions:** Khóa nhầm luồng chuyển giao owner; yêu cầu xác định cách xử lý business không còn owner.

#### [ ] BE-003 – Tách sửa User toàn cục khỏi quyền quản lý membership

- **Finding ID:** F-03 · **Priority:** High · **Category:** Security · **Current status:** Not Started.
- **Problem description:** Manager business có thể sửa password/`is_active` trên bảng `users`, ảnh hưởng tài khoản toàn hệ thống của user nhiều Business.
- **Root cause:** `UserService::update()` cập nhật account attributes và membership cùng một API có quyền business-level.
- **Expected behavior:** Quyền membership theo Business không tự cấp quyền thay đổi thông tin bảo mật toàn cục.
- **Affected files/classes:** `UpdateUserRequest`, `UserService::update()/extractUserAttributes()`, `UserRepository`, `UserController`, `User` model.
- **Suggested steps:** tách field account và membership trong contract; giới hạn password/`is_active` theo chính sách; cân nhắc self-service credential flow; kiểm tra manager không tác động member thuộc Business khác.
- **Dependencies:** BE-001, BE-002 để xác định actor và quyền quản lý.
- **Required tests:** User có nhiều membership; manager sửa membership nhưng không được đổi password/active global; endpoint được cấp quyền xử lý global account nếu có.
- **Acceptance criteria:** Thao tác tenant-level không làm thay đổi credential hoặc active state toàn hệ thống ngoài policy cho phép.
- **Risks/regressions:** Client hiện gửi cả hai nhóm field trong một payload; cần migration API contract có tương thích.

#### [ ] BE-004 – Thu hồi JWT khi user bị disable

- **Finding ID:** F-04 · **Priority:** High · **Category:** Security · **Current status:** Not Started.
- **Problem description:** Middleware không kiểm tra `users.is_active`; token chưa hết hạn/blacklist tiếp tục được chấp nhận.
- **Root cause:** `JwtMiddleware::handle()` chỉ kiểm tra user tồn tại và membership active.
- **Expected behavior:** Disabled/deleted account không vượt qua authenticated middleware; semantics thu hồi token rõ ràng.
- **Affected files/classes:** `JwtMiddleware`, `AuthService`, `UserService`, `JwtHelper`, cache/token revocation tests.
- **Suggested steps:** kiểm tra active state mỗi request; định nghĩa blacklist/version/token invalidation khi disable hoặc membership revoke; giữ lỗi chung.
- **Dependencies:** BE-003 để giới hạn actor có thể disable user; BE-001 cho membership scope.
- **Required tests:** Disable sau khi phát hành token; membership inactive; deleted user; token blacklist/expiry.
- **Acceptance criteria:** Token hợp lệ về chữ ký nhưng user đã disable không truy cập API; token active hợp lệ vẫn dùng được.
- **Risks/regressions:** Query/auth performance; logout blacklist cần cache store dùng chung trong multi-instance deployment.

#### [ ] BE-005 – Tenant-scope các foreign key khi update Warehouse Document

- **Finding ID:** F-05 · **Priority:** High · **Category:** Multi-tenancy · **Current status:** Not Started.
- **Problem description:** Update request chấp nhận ID tồn tại toàn cục cho warehouse/product/unit; schema FK không bảo vệ cùng Business.
- **Root cause:** `Rule::exists()` Update thiếu `where business_id`; Service không có ownership assertion thay thế.
- **Expected behavior:** `warehouse_id`, mỗi detail `product_id`, `unit_id` phải thuộc resolved Business trước khi ghi.
- **Affected files/classes:** `UpdateWarehouseDocumentRequest`, `WarehouseDocumentService::update()/prepareDocumentPayloadAndRows()`, `WarehouseDocumentRepository`, document migrations.
- **Suggested steps:** lấy Business từ context đã resolve; thêm scoped validation; bổ sung service guard tại write boundary; đánh giá composite FK/constraint nếu DB hỗ trợ và quan hệ phù hợp.
- **Dependencies:** BE-001; BE-020 không bắt buộc nếu module gating không liên quan.
- **Required tests:** Cross-business warehouse/product/unit trong Update; valid same-business partial update; client business mismatch; validation chạy thực qua FormRequest.
- **Acceptance criteria:** Không ghi được quan hệ chéo Business qua API hoặc service; Store/Update dùng cùng invariant.
- **Risks/regressions:** Multi-business switching phải dùng business đã chọn, không chỉ JWT mặc định; dữ liệu cũ có thể đã chứa FK chéo cần audit.

### Phase 2 – Inventory Data Integrity

#### [ ] BE-006 – Thiết kế lại Inventory Opening update theo ledger và snapshot

- **Finding ID:** F-06 · **Priority:** High · **Category:** Inventory · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho B-02/B-04 khi ảnh hưởng unit/value và policy edit-after-posting.
- **Problem description:** Update ghi movement dương bằng toàn bộ quantity mới nhưng ghi đè snapshot bằng opening mới; đổi warehouse/product không đảo stock key cũ.
- **Root cause:** Service coi movement update như revision nhưng không ghi delta/reversal; snapshot không được tính từ tổng ledger; không khóa opening/stock.
- **Expected behavior:** Ledger phản ánh đúng biến động lịch sử; `inventory_stocks` khớp ledger sau mọi create/update; chuyển key xử lý cả stock cũ và mới.
- **Affected files/classes:** `InventoryOpeningService::update()/convertDataInventoryStockMovement()/convertDataInventoryStock()`, `InventoryOpeningRepository`, `InventoryStockRepository`, `InventoryStockMovementRepository`, models/migrations.
- **Suggested steps:** quyết định cấm sửa sau posting hay cho phép reversal/delta; nếu cho phép, ghi movement bù trừ theo source line mới; cập nhật snapshot từ kết quả posting trong cùng transaction; lock opening và stock rows; không sửa/xóa movement lịch sử.
- **Dependencies:** BE-021 unit model; BE-023 valuation policy nếu thay đổi quantity/cost; quyết định edit-after-posting cần được ghi vào Wiki.
- **Required tests:** 10→12 quantity, cost-only update, date-only update, đổi warehouse/product, retry/duplicate update, hai update đồng thời, rollback movement/snapshot.
- **Acceptance criteria:** Tổng ledger = snapshot quantity/value theo costing policy; historical movement bất biến; không để stock cũ tồn sai khi đổi key.
- **Risks/regressions:** Cần xử lý dữ liệu đã bị lệch; không tự sửa historical ledger khi chưa có reconciliation policy.

#### [ ] BE-007 – Kiểm kê và lập kế hoạch reconciliation dữ liệu inventory hiện có

- **Finding ID:** F-06 · **Priority:** High · **Category:** Data Integrity · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho ledger/unit/value semantics cần đối chiếu.
- **Problem description:** Các lần update opening trước đây có thể đã khiến movement total khác snapshot; audit tĩnh không xác định được số record bị ảnh hưởng.
- **Root cause:** Không có reconciliation/report giữa ledger và snapshot; không có dữ liệu production để đối chiếu trong audit.
- **Expected behavior:** Trước triển khai sửa logic, xác định độ lệch và có kế hoạch xử lý được phê duyệt, có thể truy vết.
- **Affected files/classes:** `InventoryStockMovement`, `InventoryStock`, `InventoryOpening`, công cụ/report nội bộ chưa có.
- **Suggested steps:** thiết kế read-only discrepancy report; so sánh movement sum với snapshot theo business/warehouse/product; xác minh lineage opening; định nghĩa phê duyệt và audit trail cho điều chỉnh.
- **Dependencies:** BE-006 phải chốt ledger semantics; B-02/B-04 nếu ảnh hưởng unit/value.
- **Required tests:** Fixture ledger/snapshot khớp và lệch; report không ghi dữ liệu; reconciliation plan kiểm chứng được.
- **Acceptance criteria:** Có danh sách sai lệch và phương án được chủ dữ liệu duyệt; không tự động mutate production.
- **Risks/regressions:** Dữ liệu lịch sử thiếu/không đủ trace; tuyệt đối không chạy repair tự động như một phần của task này.

### Phase 3 – Warehouse Document Lifecycle

#### [ ] BE-008 – Định nghĩa và expose Warehouse Document state transitions

- **Finding ID:** F-07 · **Priority:** High · **Category:** Warehouse · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho cancel/reversal transition; draft/confirm analysis có thể chuẩn bị.
- **Problem description:** Route chỉ có CRUD; không có confirm/cancel API. `confirm()` tồn tại nhưng không được gọi; `status` trong update không được lưu và create luôn draft.
- **Root cause:** Lifecycle bị phân tán giữa Request/Service/Job nhưng chưa có transition endpoint/contract.
- **Expected behavior:** Chỉ transition hợp lệ được phép; draft edit, confirm và cancel có endpoint/service rõ; client không thể đổi trạng thái tùy ý qua generic update.
- **Affected files/classes:** `routes/api.php`, `WarehouseDocumentController`, `WarehouseDocumentService`, `StoreWarehouseDocumentRequest`, `UpdateWarehouseDocumentRequest`, `TransitionDocumentStatusRequest`, permissions.
- **Suggested steps:** lập state transition table từ Wiki; thêm action endpoint/controller; bỏ status khỏi generic payload hoặc định nghĩa rõ; kiểm tra approver/audit; không expose cancel behavior trước khi quyết định reversal.
- **Dependencies:** BE-001, BE-005; cancel transition phụ thuộc B-02/B-03/B-04 và chính sách reversal; B-01 nếu module gate được bật.
- **Required tests:** Draft create/update; confirm valid/empty/non-draft; double confirm; invalid direct status update; cancel behavior sau quyết định.
- **Acceptance criteria:** Mỗi trạng thái chỉ đạt qua transition được phép; API response và DB state tương ứng; không có bypass qua generic update.
- **Risks/regressions:** Existing feature tests hiện mong update status; cần cập nhật contract/test theo API transition mới.

#### [ ] BE-009 – Implement inventory posting atomic và idempotent

- **Finding ID:** F-07 · **Priority:** High · **Category:** Inventory · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho B-02, B-03, B-04.
- **Problem description:** Job hiện không tạo movement hoặc stock; Wiki yêu cầu movement trước, snapshot sau, rollback toàn bộ nếu lỗi.
- **Root cause:** `ProcessWarehouseDocumentInventory::handle()` dừng tại TODO; chưa có posting service.
- **Expected behavior:** Với phiếu confirmed, mỗi detail tạo đúng một `inventory_stock_movements` theo dấu import/export; sau đó snapshot `inventory_stocks` được cập nhật trong cùng transaction.
- **Affected files/classes:** `ProcessWarehouseDocumentInventory`, `WarehouseDocumentService`, `WarehouseDocumentRepository`, `InventoryStockMovementRepository`, `InventoryStockRepository`, `InventoryStockMovement`, `InventoryStock`, migrations.
- **Suggested steps:** tạo/reuse posting service; tải document/details scoped; xác định signed quantity; insert movement với source IDs; khóa/upsert stock key; cập nhật snapshot sau movement; cập nhật processing result trong transaction; unique movement key là lớp chống trùng bổ sung.
- **Dependencies:** BE-006; B-02 unit normalization, B-03 negative stock, B-04 costing; B-05 nếu inactive product/warehouse ảnh hưởng posting.
- **Gate:** **Blocked – Business Decision Required** trước khi implement stock-affecting posting, tối thiểu cho B-02, B-03 và B-04.
- **Required tests:** Import/export nhiều sản phẩm; movement field mapping; movement trước snapshot; rollback giữa các bước; tenant ownership; duplicate source line; quantity/cost rounding theo quyết định.
- **Acceptance criteria:** Posting thành công tạo ledger và snapshot tương ứng một lần; lỗi bất kỳ rollback toàn bộ; không ghi movement trùng; document chỉ completed khi transaction hoàn tất.
- **Risks/regressions:** Quy tắc giá vốn, unit và tồn âm chưa chốt; không mở posting production trước khi các dependency nghiệp vụ được giải quyết.

#### [ ] BE-010 – Bảo đảm queue retry, claim và recovery không kẹt

- **Finding ID:** F-07 · **Priority:** High · **Category:** Warehouse · **Implementation Status:** Blocked · **Business Decision Status:** Pending; depends on BE-008/BE-009.
- **Problem description:** Job claim `pending → processing`; nếu lỗi sau claim, job retry có thể không claim lại được và document kẹt. `tries=3` không đủ nếu state không recoverable.
- **Root cause:** Không có failure handler/state transition/lease timeout; claim không có recovery path.
- **Expected behavior:** Duplicate job an toàn; lỗi chuyển trạng thái có thể retry hoặc failed rõ ràng; stale processing có quy trình recovery idempotent.
- **Affected files/classes:** `ProcessWarehouseDocumentInventory`, `WarehouseDocumentRepository::claimInventoryProcessing()`, migration processing fields, queue config.
- **Suggested steps:** thiết kế claim token/lease hoặc transaction lock; xử lý exception và `failed()`; trạng thái `failed` có retry được kiểm soát; không đánh dấu completed trước commit; xác định timeout/retry_after phù hợp.
- **Dependencies:** BE-009; BE-008.
- **Required tests:** Duplicate dispatch; crash/throw sau claim và giữa posting; retry sau rollback; stale processing; terminal failed và retry thủ công.
- **Acceptance criteria:** Mọi job kết thúc thành completed/failed có nguyên nhân; retry không nhân đôi movement; không để processing vô hạn không cảnh báo.
- **Risks/regressions:** Queue driver production chưa xác minh; config queue `sync` hiện có trong compose/dev, behavior cần test theo driver production.

#### [ ] BE-011 – Thiết kế cancel và reversal sau posting

- **Finding ID:** F-07 · **Priority:** High · **Category:** Inventory · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho chính sách cancel/reversal.
- **Problem description:** Chưa có cancel API hoặc reversal; Wiki nói canceled không affect stock, movement đã post không nên xóa/sửa.
- **Root cause:** Phase reversal là roadmap; chưa chốt khi nào được hủy và cách liên kết movement đảo.
- **Expected behavior:** Nếu cho cancel document đã posting, ledger gốc giữ nguyên và có movement reversal truy nguyên được; snapshot cập nhật từ reversal.
- **Affected files/classes:** `WarehouseDocumentService`, controller/routes, posting service/job, `InventoryStockMovement`, unique source constraints.
- **Suggested steps:** chốt cancellation eligibility; thiết kế reversal reference/source IDs và idempotency; cập nhật trạng thái document và stock trong transaction; không hard/soft-delete source đã posting trái policy.
- **Dependencies:** Quyết định cancel trong Wiki; BE-008–BE-010; B-02–B-04.
- **Required tests:** Cancel draft, confirmed pending, completed document; duplicate cancellation; reversal rollback; ledger reconciliation.
- **Acceptance criteria:** Không xóa/sửa movement gốc; mỗi posting bị đảo tối đa một lần; document status và snapshot cùng phản ánh kết quả.
- **Risks/regressions:** Không implement trước khi policy cancel/reversal được xác nhận.

#### [ ] BE-012 – Sửa Warehouse Document DELETE inherited repository wiring

- **Finding ID:** F-08 · **Priority:** Medium · **Category:** Warehouse · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho delete/posted-document policy.
- **Problem description:** `WarehouseDocumentService` inject repository riêng nhưng không khởi tạo `BaseBusinessCrudService::$repository`; inherited `delete()` có thể truy cập typed property chưa khởi tạo.
- **Root cause:** Child constructor không gọi parent constructor để gán repository (parent cũng không gán repository) và không override delete.
- **Expected behavior:** DELETE trả đúng kết quả business-scoped hoặc bị từ chối theo trạng thái; không phát sinh PHP Error.
- **Affected files/classes:** `WarehouseDocumentService::__construct()/delete()`, `BaseBusinessCrudService::$repository/delete()`, `WarehouseDocumentRepository`, Controller.
- **Suggested steps:** implement delete ở WarehouseDocumentService dùng scoped repository riêng; kiểm tra trạng thái/posted inventory; hoặc wire base abstraction đúng nếu phù hợp; tránh generic delete bỏ qua ledger.
- **Dependencies:** BE-008/BE-011 để quyết định delete lifecycle; BE-009 để biết posting state.
- **Required tests:** Draft delete success; confirmed/posted delete policy; document ngoài business 404; regression cho property uninitialized.
- **Acceptance criteria:** Không còn runtime Error; không thể xóa posted source nếu policy yêu cầu giữ ledger.
- **Risks/regressions:** Hiện feature test kỳ vọng soft delete; phải điều chỉnh theo lifecycle đã chốt.

#### [ ] BE-013 – Sửa semantics Inventory Opening DELETE

- **Finding ID:** F-09 · **Priority:** Medium · **Category:** Inventory · **Implementation Status:** Blocked · **Business Decision Status:** Pending cho chính sách xóa/reversal opening đã post.
- **Problem description:** Controller trả `Deleted successfully` nhưng không gọi Service/repository.
- **Root cause:** Endpoint placeholder trong khi Wiki nói delete chưa implement chính thức.
- **Expected behavior:** Hoặc thực hiện delete/reversal đúng policy, hoặc API từ chối/không cung cấp thao tác; không báo thành công giả.
- **Affected files/classes:** `InventoryOpeningController::destroy()`, `InventoryOpeningService`, routes, movement repository, tests.
- **Suggested steps:** xác nhận opening đã post có được xóa không; implement reversal/soft-delete policy nếu được phép; nếu chưa, trả status/error rõ và cập nhật API docs.
- **Dependencies:** BE-006 và quyết định opening deletion/ledger treatment trong Wiki; B-02/B-04 nếu reversal quantity/value bị ảnh hưởng.
- **Required tests:** Delete chưa posting; delete đã posting; non-existing/out-of-business; retry delete; response khớp trạng thái persisted.
- **Acceptance criteria:** Không có response success khi dữ liệu không đổi; ledger/snapshot không bị lệch sau delete.
- **Risks/regressions:** Không hard-delete movement; dữ liệu production cần reconciliation trước khi cho phép.

### Phase 4 – API, Validation, and Master Data

#### [ ] BE-014 – Chuẩn hóa exception response an toàn production

- **Finding ID:** F-10 · **Priority:** High · **Category:** API · **Current status:** Not Started.
- **Problem description:** Bootstrap exception callback trả `message`, `file`, `line` mà không phụ thuộc `APP_DEBUG`.
- **Root cause:** Generic renderer được đăng ký trực tiếp và luôn đưa chi tiết exception vào JSON.
- **Expected behavior:** Production chỉ nhận mã/message chung; exception details nằm trong server log; validation/auth/not-found giữ status và response contract mong muốn.
- **Affected files/classes:** `bootstrap/app.php`, `app/Exceptions/Handler.php`, `ApiResponse`, exception tests.
- **Suggested steps:** phân biệt debug/prod; chuẩn hóa renderer một nơi; không trả filesystem path/stack/SQL; giữ correlation/request ID nếu hệ thống có; log đầy đủ server-side.
- **Dependencies:** Không có.
- **Required tests:** APP_DEBUG true/false; exception SQL/runtime; validation 422; auth 401; model not found 404.
- **Acceptance criteria:** APP_DEBUG=false không bao giờ trả file/line/exception message nội bộ; status/format được test.
- **Risks/regressions:** API clients có thể phụ thuộc message hiện tại; chuẩn hóa error code có thể cần versioning.

#### [ ] BE-015 – Thêm rate limiting cho login/register

- **Finding ID:** F-11 · **Priority:** Medium · **Category:** Security · **Current status:** Not Started.
- **Problem description:** Public auth routes không có app-level `throttle`; reverse-proxy protection ngoài repo chưa xác minh.
- **Root cause:** Không thấy rate limiter trên `POST /api/auth/login`/`register`.
- **Expected behavior:** Giới hạn abuse/brute force theo policy, có response `429`; không khóa nhầm người dùng hợp lệ.
- **Affected files/classes:** `routes/api.php`, rate limiter definitions/provider/bootstrap, auth feature tests, deployment docs.
- **Suggested steps:** thiết kế key/rate window phù hợp (IP/account và privacy); gắn throttle; ghi log/metrics; xác minh thêm gateway limits.
- **Dependencies:** Không có.
- **Required tests:** Ngưỡng dưới/trên limit, reset window, client IP proxy trust, login/register tách rule.
- **Acceptance criteria:** Route thực sự trả 429 khi vượt limit; giới hạn được cấu hình và có tài liệu deploy.
- **Risks/regressions:** NAT/shared IP và proxy configuration có thể gây false positive; không log password/email nhạy cảm.

#### [ ] BE-016 – Đồng bộ nullable rules với schema và partial update semantics

- **Finding ID:** F-12 · **Priority:** Medium · **Category:** Data Integrity · **Current status:** Not Started.
- **Problem description:** Một số request chấp nhận explicit null cho field DB NOT NULL; validation qua nhưng database có thể từ chối.
- **Root cause:** `nullable` được dùng cùng các field như `is_active`, giá và boolean non-null; service chuyển validated payload xuống persistence.
- **Expected behavior:** Omitted field được giữ nguyên trong partial update; explicit null chỉ được nhận nếu schema/nghiệp vụ cho phép.
- **Affected files/classes:** `UpdateProductRequest`, Customer/Supplier/Category/Unit/Warehouse requests, service/base update, related migrations.
- **Suggested steps:** rà soát nullable/required/sometimes theo từng cột; bỏ nullable hoặc normalize có chủ ý; không biến null thành default tùy tiện; thêm contract tests.
- **Dependencies:** Không có; B-05 chỉ ảnh hưởng selection status, không phải nullability.
- **Required tests:** Gửi explicit null từng field; bỏ field; giá trị hợp lệ; store/update consistency.
- **Acceptance criteria:** Payload accepted luôn persist được theo schema; invalid null trả 422 thay vì DB 500.
- **Risks/regressions:** Client có thể dùng null để clear field nullable; giữ hành vi đó ở các cột thực sự nullable.

#### [ ] BE-017 – Định nghĩa soft-delete Unit/Category đang được Product tham chiếu

- **Finding ID:** F-13 · **Priority:** Medium · **Category:** Data Integrity · **Current status:** Not Started.
- **Problem description:** Soft delete không kích hoạt FK; Product relation `belongsTo` mặc định không load soft-deleted Unit/Category, trong khi product vẫn giữ FK.
- **Root cause:** Chưa có guard cho master đang được tham chiếu hoặc policy `withTrashed`/archive nhất quán.
- **Expected behavior:** Không để product sống với relation bị ẩn ngoài ý muốn; hành vi archive/delete và khả năng tái sử dụng code/name rõ ràng.
- **Affected files/classes:** `Unit`, `Category`, `Product` relations, CRUD services/repositories, migrations, master-data tests.
- **Suggested steps:** chọn block deletion, archive semantics hoặc retain relation; áp dụng nhất quán; đảm bảo update product không tham chiếu record đã archive trái policy.
- **Dependencies:** B-05 cho quy tắc chọn master inactive; policy soft-delete cần ghi rõ, không mặc định giống inactive.
- **Required tests:** Delete master đang dùng/không dùng; eager-load Product relation; update Product sang master archived; restore/archive.
- **Acceptance criteria:** Product API/history có quan hệ nhất quán; không phá FK hoặc làm mất ngữ cảnh chứng từ.
- **Risks/regressions:** `withTrashed` có thể expose master đã xóa cho UI/API; cần chỉ áp dụng đúng luồng đọc lịch sử.

#### [ ] BE-025 – Làm rõ và expose `is_price_includes_tax` đúng API contract

- **Finding ID:** A-01 · **Priority:** Medium · **Category:** API · **Implementation Status:** Blocked · **Business Decision Status:** Pending về việc API có hỗ trợ tax-inclusive mode hay không.
- **Problem description:** Service có tính giá inclusive tax nhưng FormRequests không validate field; `validated()` không truyền field tới Service.
- **Root cause:** Calculation option tồn tại ở Service/tests nhưng thiếu request contract.
- **Expected behavior:** API chỉ dùng inclusive/exclusive tax khi mode được định nghĩa, validated và persistable/reproducible.
- **Affected files/classes:** Store/Update Warehouse Document requests, `WarehouseDocumentService::prepareDocumentPayloadAndRows()/calculateDetailAmounts()`, API docs, tests.
- **Suggested steps:** xác nhận field có phải input được hỗ trợ; xác định mode theo document hay từng dòng; thêm boolean rule nếu được duyệt; đảm bảo client-provided totals không thay server calculation.
- **Dependencies:** Business confirmation về tax mode; BE-016 validation consistency.
- **Required tests:** API request inclusive/exclusive; omitted default; invalid mode; rounding và header/detail totals.
- **Acceptance criteria:** API behavior khớp contract; không có nhánh Service không thể gọi hoặc field bị silent discard.
- **Risks/regressions:** Thay đổi tổng tiền lưu trong chứng từ; không sửa dữ liệu lịch sử bằng cách đổi cách tính.

### Phase 5 – Seeder and Production Readiness

#### [ ] BE-018 – Làm seeder demo repeatable và tenant-safe

- **Finding ID:** F-14 · **Priority:** Medium · **Category:** DevOps · **Current status:** Not Started.
- **Problem description:** Seed dùng ID business/user/product/unit cố định; reset xóa openings/docs nhưng không dọn movement/stock liên quan.
- **Root cause:** Seeder pha trộn ID assumptions và cleanup trực tiếp bằng DB query; không có transaction/ledger lifecycle thống nhất cho reset.
- **Expected behavior:** Seed chỉ tác động dataset demo đã resolve; repeatable; FK và ledger/snapshot không để lại dữ liệu mồ côi/lệch.
- **Affected files/classes:** `DatabaseSeeder`, `MvpInventorySeeder`, `WarehouseDocumentSeeder`, inventory/document migrations/models.
- **Suggested steps:** tìm demo business theo stable code; resolve IDs từ unique business-scoped attributes; tránh coi ID toàn cục là tenant; seed trong database demo riêng; nếu cần reset, xóa theo dependency graph/approved ledger policy; guard không cho chạy production.
- **Dependencies:** BE-006 semantics ledger; BE-009/BE-011 nếu seeder bắt đầu tạo posting/reversal; deployment separation BE-019.
- **Required tests:** Seed hai lần; database có IDs lệch; foreign business dùng cùng ID assumptions; integrity check movement/snapshot sau reset.
- **Acceptance criteria:** Lặp seed không tạo FK chéo hoặc trạng thái inventory lệch; production không chạy demo reset.
- **Risks/regressions:** Không dùng seeder như công cụ cleanup production; destructive paths cần xác nhận rõ.

#### [ ] BE-019 – Xác minh và khóa cấu hình production độc lập khỏi dev defaults

- **Finding ID:** F-15 · **Priority:** High · **Category:** DevOps · **Current status:** Not Started · **Verification note:** Production deployment configuration chưa có trong repository được rà soát.
- **Problem description:** `.env.example`/compose có debug, secret/credential mẫu, exposed DB/phpMyAdmin; Dockerfile copy env example nếu thiếu `.env`. Compose docs lại ghi rõ đây là dev/test, nên không thể kết luận production đang dùng các defaults này.
- **Root cause:** Không tìm thấy deployment manifest/CI release config production trong repository scope; image có fallback dev environment.
- **Expected behavior:** Production deploy yêu cầu secrets/config rõ ràng; debug off; DB/admin ports không public; app non-root; queue/cache/logging phù hợp hạ tầng.
- **Affected files/classes:** `Dockerfile`, `.env.example`, `docker-compose.yml`, `docker-compose.compare.yml`, `docs/ENVIRONMENT_ARCHITECTURE.md`, CI/deployment config nếu có ngoài repo.
- **Suggested steps:** xác minh deployment pipeline/Hetzner settings; không dùng defaults làm production; fail-fast nếu thiếu `APP_KEY`/`JWT_SECRET`/DB credentials; pin reproducible dependencies; kiểm tra container user/network/ports và queue worker.
- **Dependencies:** Cần quyền đọc cấu hình deployment thực tế; không cần đổi mô hình dev Aiven/local đã được tài liệu hóa.
- **Required tests:** Static deployment config check; startup fails for missing/placeholder secret; smoke/deploy check với production-like config; xác minh không mở DB/admin service công khai.
- **Acceptance criteria:** Có checklist/config được owner vận hành xác nhận; production không chạy `APP_DEBUG=true`, placeholder secret/credential hoặc dev compose mặc định.
- **Risks/regressions:** Không thay đổi môi trường production đang chạy nếu chưa có rollback/secret rotation plan.

## 8. Task Register

Task Register là nguồn trạng thái quản lý chuẩn cho toàn bộ task. Các giá trị `—` nghĩa là chưa có dữ liệu thực tế; không tự điền người phụ trách, ngày, PR/commit, implementation summary hoặc test result. Cập nhật các trường ở đây sau từng lifecycle event; giữ phần phân tích/acceptance criteria trong task detail.

Implementation Status chỉ nhận: `Not Started`, `In Progress`, `In Review`, `Completed`, `Blocked`, `Cancelled`. Review Status chỉ nhận: `Not Reviewed`, `Pending Review`, `Changes Requested`, `Approved`. Business Decision Status chỉ nhận: `Pending`, `Confirmed`, `Rejected`, `Not Required`. Trạng thái ban đầu không đồng nghĩa quyết định hay implementation đã hoàn thành.

| Task ID | Finding ID | Priority | Assignee | Implementation Status | Business Decision Status | Started Date | Completed Date | PR / Commit Reference | Review Status | Implementation Summary | Test Results | Notes / Blockers |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| BE-001 | F-01 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | — |
| BE-002 | F-02 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Depends on BE-001 |
| BE-003 | F-03 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Depends on BE-001, BE-002 |
| BE-004 | F-04 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Depends on BE-001, BE-003 |
| BE-005 | F-05 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Depends on BE-001 |
| BE-006 | F-06 | High | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Chờ B-02/B-04 nếu ảnh hưởng unit/value và policy edit-after-posting |
| BE-007 | F-06 | High | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Depends on BE-006; chờ ledger/unit/value semantics và phê duyệt reconciliation |
| BE-008 | F-07 | High | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Cancel transition chờ policy; draft/confirm analysis có thể chuẩn bị |
| BE-009 | F-07 | High | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Chờ B-02, B-03, B-04; B-05 nếu policy selection áp dụng |
| BE-010 | F-07 | High | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Depends on BE-008, BE-009 |
| BE-011 | F-07 | High | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Chờ decision cancellation/reversal và BE-008–BE-010 |
| BE-012 | F-08 | Medium | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Chờ lifecycle/posting/delete policy |
| BE-013 | F-09 | Medium | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Chờ decision xóa/reversal Inventory Opening đã post |
| BE-014 | F-10 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | — |
| BE-015 | F-11 | Medium | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Xác minh thêm gateway/proxy limits |
| BE-016 | F-12 | Medium | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | — |
| BE-017 | F-13 | Medium | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Chờ B-05 và quyết định riêng về soft-delete/archive |
| BE-018 | F-14 | Medium | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Không chạy seeder lên DB dùng chung/production |
| BE-019 | F-15 | High | — | Not Started | Not Required | — | — | — | Not Reviewed | — | — | Production deployment cần xác minh; F-15 vẫn Needs Re-verification |
| BE-020 | B-01 | Medium | — | Not Started | Pending | — | — | — | Not Reviewed | — | — | Task thu thập/chốt business decision, không đồng nghĩa implementation |
| BE-021 | B-02 | High | — | Not Started | Pending | — | — | — | Not Reviewed | — | — | Task thu thập/chốt business decision |
| BE-022 | B-03 | High | — | Not Started | Pending | — | — | — | Not Reviewed | — | — | Task thu thập/chốt business decision |
| BE-023 | B-04 | High | — | Not Started | Pending | — | — | — | Not Reviewed | — | — | Task thu thập/chốt business decision |
| BE-024 | B-05 | Medium | — | Not Started | Pending | — | — | — | Not Reviewed | — | — | Task thu thập/chốt business decision |
| BE-025 | A-01 | Medium | — | Blocked | Pending | — | — | — | Not Reviewed | — | — | Quyết định tax-inclusive mode phải tách khỏi implementation |

### Business Decision Register

| Decision ID | Related task(s) | Business Decision Status | Quyết định cần ghi nhận |
|---|---|---|---|
| B-01 | BE-020 | Pending | API behavior khi Business module bị tắt/hết hạn |
| B-02 | BE-021, BE-009 | Pending | Unit gốc, conversion, precision và rounding |
| B-03 | BE-022, BE-009 | Pending | Có cho phép tồn âm và cách xử lý cạnh tranh |
| B-04 | BE-023, BE-009 | Pending | Costing/valuation policy |
| B-05 | BE-024, BE-017, BE-009 nếu áp dụng | Pending | Có cho chọn master data inactive trong giao dịch mới |
| A-01 / Tax-inclusive mode | BE-025 | Pending | API có hỗ trợ `is_price_includes_tax` hay không và contract tương ứng |
| Opening edit/delete policy | BE-006, BE-013 | Pending | Cách xử lý chỉnh sửa/xóa opening đã post; ghi decision trước thay đổi ảnh hưởng ledger |
| Warehouse cancel/reversal policy | BE-008, BE-011 | Pending | Điều kiện hủy và cách đảo movement đã post; không suy diễn từ trạng thái hiện tại |

Quyết định chỉ được ghi `Confirmed` khi có người có thẩm quyền xác nhận và nguồn quyết định được dẫn trong Notes/Change Log. `Rejected` hoặc `Not Required` cũng phải ghi lý do. Decision status không tự động đổi Implementation Status hoặc Review Status.

## 9. Implementation Workflow

Mỗi task phải đi qua các bước dưới đây. Không chuyển sang sửa code nếu Implementation Plan chưa được người dùng review và chấp thuận.

1. **Step 1 – Analyze:** Đọc task, Wiki và source liên quan; xác minh root cause hiện tại; xác định phạm vi ảnh hưởng, call sites và dependency. Nếu bằng chứng đã thay đổi, ghi lại và cập nhật finding theo quy trình quản lý finding mới, không xóa lịch sử.
2. **Step 2 – Implementation Plan:** Đề xuất cách sửa; liệt kê file dự kiến thay đổi, test cases, backward compatibility, data/migration impact nếu có và regression risks. Nêu rõ phần chưa chắc chắn hoặc cần business decision.
3. **Step 3 – Approval:** Chờ người dùng review/chấp thuận plan. Giữ task ở trạng thái phù hợp (`Not Started` hoặc `Blocked`); không tự chuyển qua implementation.
4. **Step 4 – Implementation:** Chỉ thay đổi phạm vi task được giao; không tự mở rộng sang task khác; không áp dụng business rule chưa được xác nhận. Phát hiện scope mới thì tạo finding/task riêng.
5. **Step 5 – Verification:** Chạy test phù hợp trong môi trường an toàn, cô lập; kiểm tra regression và failure/rollback paths. Ghi chính xác pass/fail, command/suite và giới hạn còn lại trong Test Results; không chạy thao tác có thể ảnh hưởng DB dùng chung.
6. **Step 6 – Documentation Update:** Cập nhật Task Register với status, implementation summary, test results, PR/commit nếu có, ngày thực tế và notes/blockers. Chỉ chuyển `Completed` khi acceptance criteria đạt, verification có kết quả và Review Status là `Approved`; nếu review chưa chấp thuận thì giữ `In Review` hoặc `Changes Requested`. Không tự ghi ngày/assignee/reference.

## 10. Implementation Priority

Thứ tự dưới đây dựa trên rủi ro và dependency, không theo số Task ID. Các task được đánh dấu song song chỉ khi không ghi chung state hoặc chờ cùng một gate.

| Thứ tự / nhóm | Task(s) | Phân loại | Lý do và dependency |
|---|---|---|---|
| 1 | BE-001 | Có thể triển khai ngay | Nền tảng để authorization, validation và data scope cùng dùng một Business; prerequisite của BE-002–BE-005. |
| 2 | BE-014, BE-015 | Có thể triển khai song song | Giảm rủi ro lộ lỗi nội bộ và abuse auth; độc lập với tenant authorization. Xác minh proxy/gateway riêng cho BE-015. |
| 3 | BE-002, BE-005 | Chờ BE-001 | Chặn privilege escalation và cross-business FK; có thể làm song song sau khi resolved context dùng thống nhất. |
| 4 | BE-003, BE-004 | Chờ BE-001; BE-004 cần policy disable rõ | Tách account-global khỏi membership và vô hiệu hóa token sau disable; BE-003 phụ thuộc ranh giới quyền của BE-002. |
| 5 | BE-016, BE-018, BE-019 | Có thể triển khai song song | Validation/schema, seeder safety và deployment verification ít phụ thuộc nhau; BE-019 phải xác minh deployment thật, không kết luận F-15 từ dev defaults. |
| 6 | BE-006 | Phân tích/thiết kế có thể bắt đầu; behavior cần decision gate | Trước posting cần thiết lập ledger/snapshot semantics; cần quyết định opening edit-after-posting và không mutate lịch sử theo giả định. |
| 7 | BE-007 | Chờ BE-006 semantics | Reconciliation cần định nghĩa semantics; có thể chuẩn bị read-only report song song nếu tổng hợp đã được thống nhất. Không tự sửa dữ liệu. |
| 8 | BE-017, BE-024 | BE-024 decision trước policy phụ thuộc | BE-024 chốt lựa chọn master inactive; phân tích ảnh hưởng soft-delete BE-017 có thể chạy song song. |
| 9 | BE-020–BE-023 | Phải chờ business decision | Thu thập/chốt B-01–B-04; có thể tiến hành song song với task kỹ thuật độc lập. Quyết định không tự hoàn tất task implementation phụ thuộc. |
| 10 | BE-008 | Phân tích transition có thể bắt đầu; cancellation chờ decision | Định nghĩa draft/confirm theo Wiki; không đưa cancellation chưa được duyệt vào contract. BE-001 và BE-005 là prerequisite cho auth/FK. |
| 11 | BE-009 | Phải chờ BE-006 và quyết định B-02/B-03/B-04 | Posting ghi đồng thời movement ledger và snapshot; không bật stock-affecting implementation trước khi unit, negative-stock và costing policy phù hợp được xác nhận. |
| 12 | BE-010 | Chờ BE-008 và BE-009 | Retry/claim/recovery phải bảo đảm posting idempotent. |
| 13 | BE-011 | Phải chờ business decision và BE-008–BE-010 | Cancellation/reversal cần decision và posting/retry semantics trước khi triển khai. |
| 14 | BE-012 | Chờ lifecycle/posting policy | Có thể xác minh wiring, nhưng delete behavior phải theo trạng thái document và không phá ledger. |
| 15 | BE-013 | Phải chờ decision opening đã post và BE-006 | Không tự chọn semantics delete/reversal; response không được báo success giả. |
| 16 | BE-025 | Phải chờ business decision A-01 | Không expose tax-inclusive option cho tới khi API contract và behavior được xác nhận. |

**Có thể triển khai song song:** BE-014/BE-015; BE-016/BE-018/BE-019; BE-002 với BE-005 sau BE-001; BE-020–BE-024 (thu thập quyết định); phân tích soft-delete BE-017 và reconciliation BE-007 có thể chuẩn bị song song nhưng implementation vẫn theo dependency tương ứng.

## 11. Finding Lifecycle and Scope Control

- Khi phát hiện bug/risk mới trong implementation, không âm thầm mở rộng task hiện tại. Tạo Finding ID mới (tiếp nối dãy finding, không tái sử dụng ID), ghi bằng chứng/source, thời điểm và task phát hiện; tạo Task ID mới; đánh giá severity/priority, dependency, regression và test; cập nhật Findings Register, Task Register, dependency map, test strategy và Change Log.
- Nếu issue mới là business ambiguity thay vì bug, ghi vào Business Decision Register, không gán kết luận kỹ thuật như quy tắc nghiệp vụ.
- Nếu finding cũ không còn đúng, giữ nguyên lịch sử; cập nhật status thành `Already Fixed` hoặc `Needs Re-verification` chỉ khi có bằng chứng hiện tại cụ thể, gồm file/class/method, commit/PR hoặc deployment evidence phù hợp. Ghi ngày, lý do và người xác minh nếu đã biết; không xóa finding hoặc task liên quan.
- Không chuyển task khác sang Completed khi chỉ xác minh finding; cập nhật Implementation Status và Review Status riêng theo bằng chứng. Không sửa F-15 thành `Confirmed` nếu chưa xác minh production deployment.

## 12. Task Dependency Map

```text
Phase 0 decisions
  BE-020 (B-01) ───────────────> optional API module entitlement implementation
  BE-021 (B-02) ─┐
  BE-022 (B-03) ─┼─> BE-009 posting ─> BE-010 retry/recovery
  BE-023 (B-04) ─┤                   └> BE-011 cancellation/reversal
  BE-024 (B-05) ─┘

BE-001 business context
  ├─> BE-002 owner privilege boundary
  ├─> BE-003 global account vs membership
  ├─> BE-004 JWT account revocation
  └─> BE-005 tenant-scoped document FK

BE-006 opening ledger/snapshot semantics
  ├─> BE-007 historical discrepancy assessment
  ├─> BE-009 document posting integration
  └─> BE-013 opening delete/reversal behavior

BE-008 document transitions
  ├─> BE-009 posting
  ├─> BE-010 retry/recovery
  ├─> BE-011 cancellation/reversal (business decision required)
  └─> BE-012 safe document delete policy

BE-014 exception safety    BE-015 rate limits
BE-016 null/schema rules   BE-017 soft-delete policy
BE-025 tax API contract    BE-018 safe repeatable seeding
BE-019 production config verification
```

### Dependency notes

- BE-001 phải đi trước khi tin cậy permission được đánh giá theo selected Business.
- BE-005 cần resolved tenant context; validation ở request và guard ở write boundary cùng phải dùng một Business.
- BE-006 chốt semantics ledger/snapshot trước khi Warehouse Document posting dùng cùng Inventory Engine.
- BE-009 không được bật production khi B-02, B-03, B-04 chưa được quyết định; B-05 phụ thuộc phạm vi master data nào bị chặn.
- BE-011 và BE-013 không được tự chọn cách hủy/xóa posted source. Nếu Wiki chưa đủ, cập nhật nghiệp vụ trước.
- BE-019 phải xác minh deployment thực tế trước khi tuyên bố F-15 là lỗi đang tồn tại hoặc đã được xử lý.

## 13. Testing Strategy

Không chạy test trong task lập roadmap. Khi triển khai, dùng test database cô lập; không chạy suite lên Aiven hoặc production.

| Nhóm test | Expected outcome | Task IDs |
|---|---|---|
| Authentication & Authorization | Auth hợp lệ; selected business và permission dùng cùng membership; manager không thể cấp owner hoặc thay global credentials ngoài policy; disabled user/token bị từ chối; throttle trả 429. | BE-001–BE-004, BE-015 |
| Multi-tenancy | Cross-business show/update/delete bị 404/403; mọi business-owned FK bị reject; list/filter không trả record tenant khác; JWT role không authorize sai tenant. | BE-001, BE-005, BE-020 |
| Inventory Opening | Create/update/delete theo policy; ledger movement là lịch sử, snapshot phản ánh tổng posting; chuyển product/warehouse không để số dư cũ; concurrent update và rollback không làm lệch. | BE-006, BE-007, BE-013, BE-021–BE-024 |
| Warehouse Document | Draft create/update; transition hợp lệ; confirm post từng line; import/export dấu đúng; duplicate job không nhân movement; retry/recovery không kẹt; cancel/reversal chỉ theo rule đã duyệt. | BE-005, BE-008–BE-012, BE-021–BE-024 |
| Transaction/concurrency | Exception giữa movement và snapshot rollback cả hai; duplicate source line idempotent; competing export/update được serialize hoặc reject theo policy. | BE-006, BE-009–BE-011, BE-022 |
| API/data validation | Explicit null trên cột NOT NULL trả validation error; omitted partial field giữ nguyên; response exception không lộ file/line; inclusive tax mode đúng contract. | BE-014, BE-016, BE-025 |
| Soft-delete relationships | Không mất quan hệ Product ngoài chính sách; archive/inactive selection đúng; historical document vẫn truy vết được. | BE-017, BE-024 |
| Seeder/deployment | Seeder chạy lặp trên DB IDs khác nhau không tạo liên kết chéo/lệch ledger; production config không có debug/placeholder secrets/exposed dev services. | BE-018, BE-019 |

## 14. Acceptance Criteria

Remediation được xem xét hoàn tất khi các điều kiện sau được chứng minh bằng code review, automated tests và kiểm tra vận hành phù hợp:

1. **Tenant/auth:** selected Business là nguồn thống nhất của role authorization, validation và query/write scope; test multi-membership chứng minh không dùng nhầm JWT business.
2. **Foreign keys:** mỗi business-owned FK được validate và kiểm tra lại tại write boundary; không thể liên kết chéo tenant qua request hoặc service.
3. **User security:** không thể nâng `is_owner` trái policy; quyền sửa account toàn cục tách khỏi quyền membership; disabled account không dùng token cũ.
4. **Inventory:** movement ledger ghi từng biến động bất biến; stock snapshot khớp tổng ledger/costing rule; update/delete không ghi đè snapshot tách khỏi movement.
5. **Warehouse posting:** transition hợp lệ, posting atomic và idempotent; duplicate/retry không tạo movement trùng; failure/recovery có trạng thái rõ; cancellation tuân thủ quyết định nghiệp vụ.
6. **API integrity:** exception production không lộ nội bộ; nullable rules khớp schema; thao tác không được thực hiện không được trả success giả.
7. **Operations:** seed demo repeatable trong môi trường cô lập; production config được xác minh, secrets không dùng defaults, debug tắt và dịch vụ dev không public.
8. **Business decisions:** B-01–B-05 và tax mode được ghi nhận trước khi implement behavior phụ thuộc; không có acceptance criterion dựa vào giả định chưa duyệt.

## 15. Production Readiness Checklist

- [ ] BE-001–BE-005 hoàn tất và test cross-business/role boundary pass.
- [ ] User disable/token revocation có behavior và test được duyệt.
- [ ] BE-006 hoàn tất; inventory discrepancy report và kế hoạch historical reconciliation được phê duyệt.
- [ ] B-02/B-03/B-04/B-05 được quyết định trước khi bật posting tồn thực tế.
- [ ] Warehouse Document confirm/post/retry có transaction, idempotency và recovery được kiểm thử.
- [ ] Cancel/delete policy không xóa hoặc sửa movement đã post; reversal chỉ triển khai theo rule được duyệt.
- [ ] F-08/F-09 không còn đường lỗi hoặc success giả.
- [ ] Exception response production an toàn; auth routes có rate limit.
- [ ] Nullable/schema, soft-delete và tax API contract có test regression.
- [ ] Seeder demo không chạy trong production; repeatability và FK integrity được xác minh trên DB thử nghiệm.
- [ ] Production deployment settings thực tế được xem xét: APP_DEBUG, APP_KEY, JWT_SECRET, DB credentials, cache/queue, port exposure, container user, logging và backup.
- [ ] Chỉ chạy migration/test/deploy sau khi chọn đúng database cô lập và có kế hoạch rollback; task roadmap hiện không thực hiện các thao tác đó.

## 16. Task Dashboard and Progress Tracking

Implementation Status hiện tại được tổng hợp từ Task Register. Các task `Blocked` chưa có quyết định nghiệp vụ phù hợp và không được tính là hoàn thành.

| Chỉ số | Giá trị |
|---|---:|
| Total tasks | 25 |
| Not Started | 15 |
| Tasks in progress | 0 |
| In Review | 0 |
| Tasks completed | 0 |
| Blocked | 10 |
| Cancelled | 0 |
| Overall Progress (Completed / Total Tasks) | 0% |

**Blocked tasks:** BE-006, BE-007, BE-008, BE-009, BE-010, BE-011, BE-012, BE-013, BE-017 và BE-025. Các task này không được tính vào Completed. BE-020–BE-024 có Implementation Status `Not Started`, Business Decision Status `Pending`; hoàn tất quyết định không tự động hoàn tất implementation của task phụ thuộc.

## 17. Change Log

Mỗi lần sửa roadmap phải thêm một dòng mới, không ghi đè lịch sử. Chỉ ghi implementation hoàn thành nếu source/code change và review thật sự đã diễn ra; cập nhật tài liệu alene không phải implementation.

| Date | Updated sections | Task IDs affected | Reason |
|---|---|---|---|
| 2026-11-04 | Initial roadmap: Sections 1–13 (prior structure) | BE-001–BE-025 | Tạo roadmap remediation, xác minh F-01–F-15, thêm A-01, xác định dependencies, business decisions và test strategy. Documentation only; không sửa source, không chạy test/seeder/migration. |
| 2026-11-04 | Sections 1, 7–17; Task Register, Implementation Workflow, Implementation Priority, Finding Lifecycle, Task Dashboard | BE-001–BE-025; F-01–F-15, A-01; B-01–B-05 | Bổ sung lifecycle, approval gate, business-decision tracking, thứ tự triển khai và dashboard; đánh dấu task phụ thuộc decision/dependency là Blocked. Không có implementation hoặc task nào được đánh dấu Completed. |
