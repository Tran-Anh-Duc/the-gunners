# Quy chuẩn phát triển The Gunners

Đây là bộ quy chuẩn chính thức cho việc thiết kế, viết, kiểm thử và review code của The Gunners. `docs/deployment/` quy định cách triển khai và vận hành; `docs/coding-standards/` quy định cách thay đổi code để không phá vỡ kiến trúc, bảo mật, tenant isolation và invariant nghiệp vụ.

## Cách sử dụng

| Loại thay đổi | Tài liệu bắt buộc |
|---|---|
| Backend/API | `architecture.md`, `backend-laravel.md`, `api-design.md`, `security-and-multitenancy.md`, `testing.md` |
| Inventory/warehouse/database | Thêm `database.md` và phần domain trong `architecture.md` |
| Frontend hiện tại hoặc frontend tương lai | `frontend-vue.md` và `api-design.md` |
| Migration/constraint/index | `database.md`, `testing.md`, `docs/deployment/database-migration-strategy.md` |
| AI coding task | Tất cả tài liệu liên quan và `ai-development-rules.md` |

Các mục **Bắt buộc** là điều kiện để merge. Các mục **Ưu tiên** là pattern nên dùng khi tạo code mới. Nếu code cũ khác quy chuẩn, không tự ý rewrite toàn module; phân loại nó là legacy, exception đã được duyệt, hoặc vấn đề cần task riêng.

## Quy tắc phân loại pattern

1. **Preferred pattern:** pattern hiện đang được dùng nhất quán và được ưu tiên cho module mới.
2. **Legacy pattern:** code cần hiểu để bảo trì nhưng không tự động nhân rộng.
3. **Approved exception:** ngoại lệ chỉ áp dụng trong phạm vi đã xác định, ví dụ Inventory ledger hoặc Auth.

Không phải mọi module đều phải tạo đủ Controller → Request → Service → Repository nếu module nhỏ không cần từng tầng. Ngược lại, không được bỏ qua transaction, tenant scope hoặc authorization chỉ vì một module “đơn giản”.

## Workflow bắt buộc

1. Đọc yêu cầu và acceptance criteria.
2. Khảo sát module hiện tại và implementation lân cận.
3. Đọc các chuẩn áp dụng.
4. Tìm component, helper, service, repository và test có thể tái sử dụng.
5. Xác định impact và invariants cần giữ.
6. Thiết kế thay đổi nhỏ nhất phù hợp pattern hiện tại.
7. Viết code và regression tests.
8. Chạy validation phù hợp.
9. Review toàn bộ diff.
10. Báo cáo thay đổi, test, giả định và residual risk.

## Khi tài liệu và code hiện tại khác nhau

Không tự động coi code cũ là chuẩn và cũng không tự động thay kiến trúc bằng style cá nhân. Ghi nhận bằng chứng, xác định phạm vi pattern, hỏi team khi business rule hoặc architectural decision chưa rõ, rồi cập nhật tài liệu sau khi quyết định được duyệt.

## Các tài liệu

- [Kiến trúc](architecture.md)
- [Backend Laravel](backend-laravel.md)
- [Frontend](frontend-vue.md)
- [Database](database.md)
- [API](api-design.md)
- [Security và multi-tenancy](security-and-multitenancy.md)
- [Testing](testing.md)
- [Git và code review](git-and-code-review.md)
- [AI development rules](ai-development-rules.md)

## Cập nhật quy chuẩn

Mọi thay đổi quy chuẩn phải nêu rõ bằng chứng từ code/test, phạm vi ảnh hưởng và migration/API impact nếu có. Không dùng tài liệu để hợp thức hóa behavior chưa được triển khai.
