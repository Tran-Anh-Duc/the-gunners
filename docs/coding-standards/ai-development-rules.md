# Quy tắc phát triển cho AI coding agents

## Workflow bắt buộc

1. Đọc `AGENTS.md`, `.github/copilot-instructions.md` và instruction file scoped nếu có.
2. Đọc `docs/coding-standards/README.md` và tài liệu áp dụng.
3. Nếu task liên quan business behavior, đọc `docs/business-wiki/README.md`, tài liệu module liên quan, `09-business-rules-catalog.md`, `10-scenarios-and-edge-cases.md` và `11-open-questions-and-decisions.md`.
4. Inspect module đích và implementation lân cận.
5. Tìm pattern, helper, component, service, repository và test có thể tái sử dụng.
6. Xác định dependency, API/database impact, tenant/security impact và phạm vi.
7. Nêu plan trước thay đổi lớn.
8. Implement thay đổi nhỏ nhất phù hợp.
9. Không rewrite unrelated files hoặc format lan.
10. Không thêm kiến trúc/layer mới nếu chưa có justification.
11. Không duplicate utility/component đã tồn tại.
12. Giữ API contract và business rules trừ khi task yêu cầu rõ.
13. Giữ tenant isolation, authorization và inventory invariants.
14. Thêm regression test cho behavior mới/sửa.
15. Chạy test, Pint/syntax/build phù hợp.
16. Review complete diff và `git diff --check`.
17. Báo cáo files, tests, assumptions và risks.

Với business change, phải xác định các Business Rule ID và scenario bị ảnh hưởng. Nếu yêu cầu mâu thuẫn với rule hiện có hoặc đụng open question, dừng để hỏi clarification; sau khi behavior được phê duyệt, cập nhật Business Wiki và `CHANGELOG.md`.

## Quy tắc phân biệt pattern

- **Preferred pattern:** ưu tiên cho module mới.
- **Legacy pattern:** chỉ bảo trì hoặc migrate có chủ đích; không copy mặc định.
- **Approved exception:** chỉ dùng trong phạm vi đã ghi rõ.

Không phải code cũ nào cũng đúng, và không phải style mới nào cũng được phép thay kiến trúc. Nếu bằng chứng không đủ, ghi `TODO – Requires team confirmation` và hỏi thay vì suy đoán.

## Cấm

- Invent function, model, field, endpoint, service hoặc package.
- Assume package/infrastructure đã tồn tại mà chưa kiểm tra.
- Copy `BaseRepository` global lookup vào tenant API.
- Bỏ qua authorization vì route đã authenticated.
- Sửa tenant scope, ledger, snapshot, lock hoặc costing policy mà không test/review domain.
- Xóa test, giảm assertion hoặc skip test để làm suite pass.
- Đổi schema không có migration.
- Sửa secret, `.env`, production data hoặc Docker/dependency ngoài scope.
- Commit/push khi chưa được yêu cầu.

## Source inspection tối thiểu

Backend task phải xem route, middleware, request, controller, service, repository, model và test liên quan. Inventory task phải xem cả movement repository, stock repository, opening/document service và regression tests. Frontend task phải kiểm tra implementation thực tế trong `frontend/` và giữ riêng với Blade/Laravel Vite assets trong `resources/`.

## Báo cáo cuối task

```text
Task summary:
Files changed:
Patterns/architecture followed:
Tests and validation:
API/database impact:
Security and tenant impact:
Assumptions:
Remaining risks:
Items requiring human decision:
```

Không kết luận “safe” chỉ vì test tuần tự pass; phân biệt confirmed, unverified và residual risk.
