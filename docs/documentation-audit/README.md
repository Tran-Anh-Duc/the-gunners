# Audit liên tài liệu

## Mục tiêu

Audit này kiểm tra consistency giữa:

- `docs/business-wiki/`
- `docs/coding-standards/`
- `docs/deployment/`
- `AGENTS.md`
- `.github/copilot-instructions.md`

Audit đối chiếu tài liệu với source, migration, tests, runtime configuration và Git history khi cần. Đây là audit documentation; không thay đổi application behavior.

## Kết quả hiện tại

**PASS WITH OPEN QUESTIONS — DOCUMENTATION CONSISTENT, SOME BUSINESS/INFRASTRUCTURE DECISIONS PENDING**

Hai correction tài liệu đã áp dụng:

1. Q-007 được giải quyết theo source/tests: cancellation sau posting dùng reversal, giữ movement gốc và không mở lại Opening.
2. AI entry points bắt buộc đọc Business Wiki cho business ticket và cập nhật rule/scenario/changelog khi business behavior thay đổi.

Các quyết định còn mở không được tự suy đoán. Xem [findings](cross-documentation-findings.md) và [Business Wiki open questions](../business-wiki/11-open-questions-and-decisions.md).

## Traceability canonical

Ma trận duy nhất cho Business Rule → code → test nằm tại:

[`docs/business-wiki/12-business-rule-traceability.md`](../business-wiki/12-business-rule-traceability.md)

File [`business-rule-traceability.md`](business-rule-traceability.md) trong folder này chỉ là entry point, không tạo bảng duplicate.

Các audit lịch sử và checklist security chưa được thay thế hoàn toàn được giữ trong folder này dưới dạng historical/operational reference.

- [Security review history](security-review-history.md)
- [Unresolved security and production issues](unresolved-security-and-production-issues.md)
