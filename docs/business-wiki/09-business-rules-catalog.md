# 09. Danh mục business rules

| ID | Name | Module | Rule | Status | Evidence |
|---|---|---|---|---|---|
| BR-001 | Tenant độc lập | Platform | Mỗi business có dữ liệu và membership riêng. | CONFIRMED | `Business`, `BusinessUser`, business migrations |
| BR-002 | Membership active | Auth | API nghiệp vụ cần membership active trong business context. | CONFIRMED | `User::activeBusinessMemberships`, `BusinessContext`, `JwtMiddleware` |
| BR-003 | Permission theo business | Authorization | Permission phải đánh giá theo membership của business đang thao tác. | CONFIRMED | `CheckPermission`, `User::hasPermission`, security regression tests |
| BR-004 | Owner mặc định | Auth | User đăng ký business mới trở thành owner của business đó. | CONFIRMED | `app/Services/AuthService.php`, `tests/Feature/AuthFlowTest.php::test_register_creates_owner_business_membership_and_default_modules` |
| BR-005 | Ownership protected | Users | Chỉ owner được grant ownership; owner không tự revoke chính mình. | CONFIRMED | `BusinessUserPolicy`, `HighSeveritySecurityRegressionTest` |
| BR-006 | Foreign key cùng tenant | Master data | Warehouse/product/unit/category tham chiếu trong cùng business. | CONFIRMED | Form Requests, services, security regression tests |
| BR-007 | Product có unit | Product | Product phải có unit thuộc business; category có thể null. | CONFIRMED | Product request/service, product migration |
| BR-008 | Document type | Warehouse | Chứng từ chỉ có import hoặc export. | CONFIRMED | `WarehouseDocument`, migration, request |
| BR-009 | Draft không ghi tồn | Warehouse | Draft chưa tạo movement tồn. | CONFIRMED | `WarehouseDocumentService::confirm`, processing job |
| BR-010 | Confirm cần detail | Warehouse | Không được confirm draft không có dòng chi tiết. | CONFIRMED | `WarehouseDocumentService::confirm` |
| BR-011 | Confirm khởi động processing | Warehouse | Confirm chuyển document sang confirmed/pending và dispatch processing sau commit. | CONFIRMED | `WarehouseDocumentService::confirm`, controller |
| BR-012 | Import/export dấu quantity | Inventory | Import/opening dương; export âm. | CONFIRMED | `ProcessWarehouseDocumentInventory`, opening service |
| BR-013 | Opening duy nhất | Inventory Opening | Không có quá một opening cho business/warehouse/product. | CONFIRMED | Opening migration, request/service, tests |
| BR-014 | Opening khóa sau movement | Inventory Opening | Không được sửa opening sau operational movement liên quan, kể cả movement đã bị reversal khi hủy document. | CONFIRMED | `hasOperationalMovementForStockKeys`, `InventoryOpeningModuleTest` |
| BR-015 | Opening transaction | Inventory Opening | Tạo/sửa opening, movement và snapshot phải cùng transaction. | CONFIRMED | `InventoryOpeningService` |
| BR-016 | Ledger append-only | Inventory | Không sửa/xóa movement lịch sử; correction dùng reversal. | CONFIRMED | movement model/service, cancellation implementation |
| BR-017 | Snapshot từ ledger | Inventory | Snapshot quantity/value phải khớp tổng movement cùng stock key. | CONFIRMED | aggregate repositories, processing/opening services |
| BR-018 | Source-line idempotency | Inventory | Một source line không tạo movement warehouse document trùng. | CONFIRMED | movement unique index, processing job |
| BR-019 | Cancellation reversal | Warehouse/Inventory | Hủy document completed tạo movement ngược dấu và cập nhật snapshot. | CONFIRMED | `WarehouseDocumentService::cancel`, reversal code |
| BR-020 | Không hủy khi processing | Warehouse | Không hủy document khi inventory status đang processing. | CONFIRMED | `WarehouseDocumentService::cancel` |
| BR-021 | Không để export âm | Inventory | Processing export từ chối nếu aggregate quantity sau posting âm. | IMPLEMENTED — BUSINESS CONFIRMATION REQUIRED | processing job |
| BR-022 | Unit cost của opening | Valuation | Opening movement dùng opening unit cost. | CONFIRMED | `InventoryOpeningService` |
| BR-023 | Unit cost của document | Valuation | Warehouse movement hiện dùng detail unit price làm unit cost. | IMPLEMENTED — BUSINESS CONFIRMATION REQUIRED | processing job |
| BR-024 | Inventory value | Valuation | `inventory_value` là tổng value delta của ledger. | CONFIRMED | movement repository, snapshot update |
| BR-025 | Snapshot average | Valuation | `avg_unit_cost` được dẫn xuất bằng value/quantity dương; không phải bằng chứng của Moving Average policy. | CONFIRMED | processing/opening services |
| BR-026 | Không tuyên bố costing chưa có | Valuation | FIFO/Moving Average/LIFO không được mô tả là đã hỗ trợ khi chưa có implementation/decision. | CONFIRMED | source review, roadmap B-04 |
| BR-027 | Processing failure | Inventory | Lỗi processing phải rollback thay đổi và ghi failed/error theo processing token. | CONFIRMED | processing job, warehouse migration |
| BR-028 | Business scope của stock | Inventory | Stock/movement chỉ được đọc/ghi trong business context hiện tại. | CONFIRMED | repositories, services, security tests |

Rule mới phải dùng ID tiếp theo và cập nhật scenario/evidence liên quan. Các rule có status confirmation required chưa phải quyết định business cuối cùng.
