# 11. Câu hỏi mở và quyết định

Các mục dưới đây không được tự động biến thành business rule. PM/PA/Business Owner cần xác nhận, sau đó cập nhật status, decision date, rationale và rule/scenario liên quan.

| ID | Topic | Câu hỏi | Evidence hiện tại | Impact | Status |
|---|---|---|---|---|---|
| Q-001 | Module entitlement | Business module inactive có chặn API tương ứng hay chỉ dùng cho cấu hình/UI? | `BusinessModule` tồn tại; middleware permission chưa chứng minh enforcement module. | Quyền truy cập, route behavior | Open |
| Q-002 | Unit conversion | Có cho phép document/opening dùng unit khác unit gốc product không? Tỷ lệ, rounding và canonical unit là gì? | Stock key không lưu conversion factor. | Quantity, ledger, historical data | Open |
| Q-003 | Negative stock | Có cho phép tồn âm hoặc override xuất kho không? | Processing hiện reject aggregate âm. | Export, concurrency, UX | Open |
| Q-004 | Master inactive | Có được chọn product/unit/warehouse/category inactive cho nghiệp vụ mới không? Lịch sử phải đọc được đến mức nào? | Active checks chưa thống nhất; FK vẫn giữ lịch sử. | Validation và lifecycle master | Open |
| Q-005 | Costing policy | `detail.unit_price` có phải cost source chính thức không? Thuế/freight xử lý thế nào? Có cần FIFO/Moving Average không? | Code dùng unit price làm unit cost; chưa có costing engine policy. | Inventory value, reports | Open |
| Q-006 | Tax-inclusive price | API có chính thức hỗ trợ giá đã gồm thuế không? | Service có nhánh `is_price_includes_tax`, request chưa validate field. | Totals và cost interpretation | Open |
| Q-007 | Cancellation meaning | Cancelled document đã post có phải tạo reversal và vẫn khóa Opening không? | Service hiện tạo reversal; test xác nhận movement đã từng tồn tại vẫn khóa Opening; tài liệu cũ dùng cách diễn đạt chưa đầy đủ. | Historical rules, opening edit | **Resolved — 2026-12-25** |
| Q-008 | Delete lifecycle | Khi nào được xóa draft/document/opening? Có cho phép soft delete sau posting không? | Opening controller hiện trả success nhưng không thực hiện delete; document delete policy chưa chốt. | Audit/history, UX | Open |
| Q-009 | Document edit after confirm | Có cho phép sửa confirmed chưa completed không? Nếu có, cần reset/reprocess thế nào? | Service business logic chủ yếu bảo vệ draft; transition policy chưa đầy đủ. | Duplicate/mismatch stock | Open |
| Q-010 | Module scope | Inventory Opening, stock read API và adjustment/transfer có thuộc MVP hiện tại không? | Constants/models có phần mở rộng nhưng route/workflow chưa đầy đủ. | Product scope | Open |

## Quy trình chốt quyết định

1. PM/PA ghi người quyết định và ngày họp.
2. Ghi **Final decision** và rationale, không xóa câu hỏi lịch sử.
3. Cập nhật rule ID hoặc tạo rule mới.
4. Cập nhật scenario, acceptance criteria và test reference.
5. Ghi entry trong `CHANGELOG.md`.

## Quyết định đã được xác nhận trong phạm vi wiki này

- Inventory Opening không được chỉnh sửa sau khi có movement liên quan, kể cả movement của chứng từ đã bị hủy: **BR-014**.
- Movement lịch sử được giữ lại; hủy dùng reversal khi đã post: **BR-016, BR-019**.
- Không mô tả FIFO hoặc Moving Average là tính năng hiện hành: **BR-025, BR-026**.

### Q-007 — Quyết định

Chứng từ đã `completed` khi hủy phải tạo reversal movement để hoàn tác tác động tồn hiện tại, nhưng vẫn giữ movement gốc trong ledger. Việc hủy không làm mất lịch sử và không mở lại quyền sửa Inventory Opening, vì stock key đã từng có movement liên quan. Chứng từ bị hủy trước khi tạo movement không tạo reversal movement.

**Rationale:** phù hợp với `WarehouseDocumentService::cancel()`, `InventoryStockMovementRepository::hasOperationalMovementForStockKeys()` và các regression tests về cancellation/opening lock. Cách diễn đạt cũ “cancelled không ảnh hưởng tồn kho” chỉ đúng với trạng thái cuối cùng sau reversal, không đủ để mô tả lịch sử và điều kiện khóa Opening.

**Decision date:** 2026-12-25
**Decision source:** Business requirement supplied for this wiki audit. Product owner identity remains to be recorded if the team requires formal sign-off.
