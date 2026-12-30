# The Gunners coding guidance

Đây là entry point bắt buộc cho mọi coding agent trong repository.

- Đọc `docs/coding-standards/README.md` trước khi lập kế hoạch hoặc sửa code.
- Đọc `docs/coding-standards/ai-development-rules.md` cho mọi AI task.
- Với ticket hoặc thay đổi nghiệp vụ: bắt buộc đọc `docs/business-wiki/README.md`, tài liệu module liên quan, Business Rule ID, scenario liên quan và `11-open-questions-and-decisions.md` trước khi lập kế hoạch.
- Backend/API: đọc `architecture.md`, `backend-laravel.md`, `api-design.md`, `security-and-multitenancy.md`, `testing.md`.
- Database/inventory: đọc thêm `database.md` và `docs/deployment/database-migration-strategy.md`.
- Cross-cutting business/architecture/deployment task: đọc thêm `docs/documentation-audit/README.md` và findings/traceability liên quan nếu đã có.
- Frontend: đọc `frontend-vue.md`; source Vue/TypeScript/Pinia nằm trong `frontend/`, còn Blade/Vite assets cũ vẫn nằm trong `resources/`.
- Luôn inspect module lân cận, route, middleware, request, service, repository, model và tests trước khi coding.
- Phân biệt preferred, legacy và approved exception; không copy code cũ mù quáng và không tự thay kiến trúc.
- Giữ tenant isolation, authorization, API contracts, inventory ledger/snapshot invariants và transaction boundaries.
- Thêm test, chạy validation, review complete diff và báo cáo risks trước khi hoàn thành.
- Khi thay đổi business rule/workflow, phải cập nhật Business Wiki, rule/scenario liên quan và changelog; nếu business intent chưa rõ thì hỏi, không tự quyết định.
- Không invent convention/package/infrastructure; không sửa secrets, production data, migration ngoài scope, commit hoặc push nếu chưa được yêu cầu.
