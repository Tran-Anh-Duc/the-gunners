# Git và code review

## Branch và release

Repository hiện có `dev` và `master`; tài liệu chưa xác nhận branch protection, tag format hoặc CI provider. Không tự coi đây là branching policy đầy đủ. Feature branch/merge flow hiện được mô tả trong `docs/deployment/environment-management.md` và cần team xác nhận chính thức nếu thay đổi.

## Commit và pull request

Repository chưa có commit-message convention bắt buộc được xác nhận. Khi tạo commit/PR, dùng message ngắn, mô tả behavior và scope; không gộp refactor không liên quan vào feature/security fix.

PR phải nêu:

- mục tiêu và acceptance criteria;
- files/architectural layers thay đổi;
- migration/API/security/tenant impact;
- tests và command results;
- deployment/rollback concern;
- remaining risks và TODO cần quyết định.

## Review checklist

- Pattern dùng là preferred, legacy hay approved exception?
- Controller/request/service/repository responsibility đúng chưa?
- Tenant scope và authorization có ở mọi read/write không?
- Input/foreign keys/mass assignment đã được bảo vệ chưa?
- Transaction/lock/idempotency có đúng domain không?
- API contract có bị đổi không?
- Migration backward-compatible và có index/constraint cần thiết không?
- Test có chứng minh behavior và tenant isolation không?
- SQLite limitation có cần MySQL/concurrency test không?
- Diff có file thừa, secret, debug route/log hoặc format lan không?

## Migration review

Kiểm tra naming, dependency order, nullable/default, FK action, unique/index, data loss, lock duration, expand-and-contract và rollback limitation. Không sửa schema bằng SQL tay trên shared environment.

## Evidence

Review phải tham chiếu source/test thực tế, không kết luận an toàn vì test pass đơn thuần. Với inventory, yêu cầu ledger/snapshot invariant và concurrency evidence phù hợp.
