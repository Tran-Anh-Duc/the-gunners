# Changelog Business Wiki

## 2026-12-25

**Tài liệu:** tạo toàn bộ `docs/business-wiki/` gồm README, tổng quan sản phẩm, quyền, quy trình, warehouse, warehouse documents, inventory, calculation rules, glossary, business rules, scenarios và open questions.

**Nội dung nghiệp vụ chính:**

- Ghi nhận mô hình multi-tenant theo `Business` và membership.
- Ghi nhận role owner/manager/staff và giới hạn permission hiện tại.
- Ghi nhận lifecycle draft → confirmed → processing → completed/failed và cancellation.
- Chuẩn hóa rule Inventory Opening: không sửa sau khi có movement liên quan, kể cả movement từ document đã bị hủy.
- Phân biệt append-only movement ledger với inventory snapshot.
- Ghi nhận quantity/value consistency và cách tính average dẫn xuất.
- Không tuyên bố FIFO/Moving Average khi chưa có implementation và business decision.
- Tạo danh mục BR-001 đến BR-028 và scenario SC-001 đến SC-020.
- Ghi lại các câu hỏi mở Q-001 đến Q-010 để PM/PA review.

**Evidence chính:** source hiện tại trong `app/`, `routes/api.php`, migrations inventory/warehouse, `tests/Feature/InventoryOpeningModuleTest.php`, `tests/Feature/HighSeveritySecurityRegressionTest.php`, `docs/business-wiki/` và `docs/documentation-audit/`.

**Ảnh hưởng:** đây là tài liệu nghiệp vụ mới; không thay đổi application code, database, dependency hoặc deployment configuration.

## 2026-12-25 — Cross-documentation audit

**Tài liệu:** cập nhật `11-open-questions-and-decisions.md`.

**Thay đổi:** giải quyết Q-007 theo implementation và regression tests: cancellation sau posting dùng reversal, giữ movement gốc và không mở lại khả năng sửa Inventory Opening. Đồng thời ghi rõ giới hạn của diễn đạt cũ về cancelled document.

## 2026-12-28 — Phase 2 inventory safety completion

- Bổ sung regression evidence cho draft không tạo movement, confirm thiếu detail và cancel khi đang processing.
- Thêm báo cáo reconciliation chỉ-đọc, bounded và tenant-scoped tại `GET /api/inventory/reconciliation`.
- Báo cáo chỉ so sánh ledger với stock snapshot và không có cơ chế repair tự động.
- Cập nhật traceability BR-009, BR-010 và BR-020 sang VERIFIED.
