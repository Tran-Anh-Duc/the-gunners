# 03. Quy trình nghiệp vụ

## 3.1 Đăng ký business mới

**Mục đích:** tạo tài khoản và business ban đầu để người dùng bắt đầu vận hành.

1. Người dùng gửi thông tin đăng ký.
2. Hệ thống tạo `User`.
3. Hệ thống tạo `Business`.
4. Hệ thống tạo membership owner.
5. Hệ thống bật các module core theo implementation hiện tại.
6. Hệ thống trả JWT access token.

**Kết quả:** người dùng là owner của business mới.
**Lỗi cần kiểm thử:** dữ liệu đăng ký không hợp lệ, email trùng, transaction tạo dở dang.
**Rule:** BR-001 đến BR-004.

## 3.2 Đăng nhập và chọn business

1. User gửi email/password.
2. Hệ thống kiểm tra tài khoản active và password.
3. Hệ thống yêu cầu có ít nhất một membership active.
4. JWT được tạo với business context.
5. Các API nghiệp vụ kiểm tra membership/permission trước khi đọc hoặc ghi dữ liệu.

Khi user có nhiều business, việc chuyển business phải dùng membership của business đích; không được dùng quyền của business A cho dữ liệu business B.

## 3.3 Thiết lập dữ liệu nền

Thứ tự vận hành thông thường:

1. Tạo đơn vị.
2. Tạo kho.
3. Tạo category.
4. Tạo product.
5. Tạo customer/supplier nếu cần.
6. Phân quyền hoặc thêm thành viên.

Master data là đầu vào cho chứng từ và Inventory Opening. Việc chọn record inactive hiện cần quyết định riêng, xem [Q-004](11-open-questions-and-decisions.md).

## 3.4 Ghi nhận tồn đầu kỳ

1. Người có quyền inventory gửi warehouse, product, unit, ngày, quantity và unit cost.
2. Hệ thống kiểm tra tổ hợp business/warehouse/product chưa có opening trùng.
3. Hệ thống kiểm tra chưa có operational movement liên quan.
4. Hệ thống tạo opening và movement opening trong cùng transaction.
5. Snapshot được tổng hợp lại từ ledger.

Sau khi có movement liên quan, opening không được chỉnh sửa, kể cả movement đó đến từ chứng từ sau này bị hủy. Xem BR-014.

## 3.5 Tạo và xử lý chứng từ kho

1. User tạo chứng từ loại `import` hoặc `export`, mặc định ở trạng thái `draft`.
2. User thêm các dòng product/unit/quantity/unit price.
3. Hệ thống tính lại subtotal, tax và total từ chi tiết khi chi tiết được gửi.
4. User xác nhận chứng từ draft có ít nhất một dòng.
5. Chứng từ chuyển `confirmed`, `inventory_status=pending`, rồi job xử lý tồn.
6. Processing tạo movement tương ứng và cập nhật snapshot.
7. Thành công chuyển `inventory_status=completed`; lỗi chuyển `failed` và có thể retry.

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> confirmed: confirm + có chi tiết
    confirmed --> cancelled: cancel
    confirmed --> [*]: processing pending
    confirmed --> cancelled: completed + reversal
    draft --> [*]: delete nếu policy hiện tại cho phép
```

Trạng thái business của chứng từ và trạng thái xử lý tồn là hai khái niệm khác nhau. `confirmed` không đồng nghĩa job đã hoàn tất; cần xem thêm [05](05-warehouse-documents.md).

## 3.6 Hủy chứng từ

- Chỉ chứng từ `confirmed` được hủy.
- Không được hủy khi inventory đang `processing`.
- Nếu inventory đã `completed`, hệ thống tạo reversal movement và tổng hợp lại snapshot.
- Movement cũ được giữ lại để truy vết; không sửa/xóa lịch sử.
- Nếu processing chưa tạo movement, hủy không có reversal movement.

**Conflict cần review:** tài liệu cũ mô tả cancelled “không ảnh hưởng tồn kho”; implementation hiện tại cho phép hủy chứng từ đã post bằng reversal. Cách hiểu đúng cần được owner xác nhận trong [11](11-open-questions-and-decisions.md).
