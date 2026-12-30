# Copilot instructions for The Gunners

- Bắt đầu bằng `AGENTS.md` và `docs/coding-standards/README.md`; đọc tài liệu backend/frontend/database/security/testing phù hợp.
- Với business ticket, bắt buộc đọc `docs/business-wiki/README.md`, module doc liên quan, `09-business-rules-catalog.md`, `10-scenarios-and-edge-cases.md` và `11-open-questions-and-decisions.md`; xác định rule/workflow bị ảnh hưởng trước khi code.
- Với task ảnh hưởng đồng thời business, architecture và deployment, đọc `docs/documentation-audit/README.md` cùng findings/traceability liên quan.
- Inspect source và tests lân cận trước khi implementation. Không invent function, model, field, endpoint, package hoặc infrastructure.
- Dùng pattern hiện tại: API route/middleware → Form Request → Service → Repository → Model → Transformer/ApiResponse khi module cần các tầng đó; không tạo tầng thừa.
- Frontend Vue/TypeScript/Pinia nằm trong `frontend/`; Blade/Laravel Vite assets cũ vẫn nằm trong `resources/`.
- Mọi business-scoped read/write phải qua `BusinessContext`, tenant-scoped query và authorization; không tin `business_id` client hoặc frontend permission.
- Inventory phải giữ append-only movement, snapshot/ledger invariant, transaction, lock protocol, idempotency và fencing behavior.
- Giữ API contract, business rules và file scope; không rewrite unrelated code, secrets, migrations, Docker hoặc dependencies ngoài yêu cầu.
- Phân biệt preferred pattern, legacy pattern và approved exception trước khi copy hoặc refactor.
- Thêm regression tests, chạy validation phù hợp, review toàn bộ diff và báo cáo assumptions/residual risks.
- Nếu thay đổi business behavior, cập nhật Business Wiki, Business Rule ID, scenario và changelog; hỏi clarification khi intent còn open hoặc mâu thuẫn.
- Không commit/push trừ khi người dùng yêu cầu rõ ràng.
