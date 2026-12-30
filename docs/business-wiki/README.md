# Business Wiki – The Gunners

**Mục đích:** Đây là nguồn tài liệu nghiệp vụ trung tâm của project `the-gunners`. Wiki giải thích hệ thống dưới góc nhìn người dùng, QA, PM/PA và developer; không thay thế tài liệu coding standards hoặc deployment.

**Phạm vi hiện tại:** API-first SaaS quản lý kho mini theo mô hình multi-tenant. Các module đã thấy trong repository gồm xác thực, business/membership, phân quyền, master data, chứng từ kho, Inventory Opening và Inventory Engine.

## Đối tượng sử dụng

- **End User:** hiểu hệ thống cho phép làm gì và kết quả của từng thao tác.
- **QA/Tester:** lấy business rule và scenario làm cơ sở kiểm thử.
- **PM/PA:** theo dõi phạm vi, quy trình, điểm phụ thuộc và quyết định còn thiếu.
- **Developer/AI:** hiểu nghiệp vụ và invariant trước khi thay đổi code.

## Trạng thái bằng chứng

- **CONFIRMED:** được đối chiếu từ source, schema, test hoặc đặc tả đáng tin cậy.
- **IMPLEMENTED — BUSINESS CONFIRMATION REQUIRED:** code đã có hành vi nhưng ý định nghiệp vụ chưa được owner xác nhận độc lập.
- **UNCONFIRMED:** bằng chứng thiếu hoặc mâu thuẫn.
- **PLANNED:** được nêu như kế hoạch nhưng chưa phải behavior hiện hành.
- **LEGACY:** còn tồn tại để bảo trì; không mặc định nhân rộng.
- **DEPRECATED:** không còn là cách vận hành hiện tại.

Không coi một field database hoặc một method là business requirement nếu chưa có đủ bằng chứng.

## Điều hướng

| Tài liệu | Nội dung |
|---|---|
| [01. Tổng quan sản phẩm](01-product-overview.md) | Sản phẩm, phạm vi, người dùng và module |
| [02. Người dùng và quyền](02-users-and-permissions.md) | Business, membership, role và ranh giới dữ liệu |
| [03. Quy trình nghiệp vụ](03-business-processes.md) | Các luồng end-to-end chính |
| [04. Quản lý kho](04-warehouse-management.md) | Kho, đơn vị, sản phẩm và master data liên quan |
| [05. Chứng từ kho](05-warehouse-documents.md) | Nhập/xuất, chi tiết, trạng thái và hủy |
| [06. Quản lý tồn kho](06-inventory-management.md) | Opening, ledger, snapshot và xử lý tồn |
| [07. Quy tắc và tính toán tồn](07-inventory-rules-and-calculations.md) | Quantity, value, cost và giới hạn hiện tại |
| [08. Từ điển nghiệp vụ](08-data-and-domain-glossary.md) | Thuật ngữ Việt/Anh dùng thống nhất |
| [09. Danh mục business rules](09-business-rules-catalog.md) | Rule ID ổn định, có evidence |
| [10. Scenarios và edge cases](10-scenarios-and-edge-cases.md) | Kịch bản cho QA/PM/BA |
| [11. Câu hỏi mở và quyết định](11-open-questions-and-decisions.md) | Nội dung cần PM/PA xác nhận |
| [12. Traceability business rules](12-business-rule-traceability.md) | Lần theo nghiệp vụ → code → test |
| [Changelog](CHANGELOG.md) | Lịch sử cập nhật wiki |

## Cách cập nhật

1. Xác định thay đổi là business behavior hay chỉ là implementation.
2. Đối chiếu code, migration, test và tài liệu hiện có.
3. Cập nhật rule ID liên quan; không tạo rule trùng nghĩa.
4. Thêm hoặc sửa scenario kiểm chứng được.
5. Nếu chưa có quyết định nghiệp vụ, cập nhật `11-open-questions-and-decisions.md`, không suy đoán.
6. Ghi lại thay đổi trong `CHANGELOG.md` cùng ngày và nguồn evidence.

**Last reviewed:** 2026-12-25
**Trạng thái:** **READY FOR BUSINESS REVIEW**. Các rule được đánh dấu confirmation required hoặc open question chưa được coi là quyết định cuối cùng của business.
