# 01. Tổng quan sản phẩm

## Sản phẩm là gì?

`the-gunners` là hệ thống SaaS quản lý dữ liệu kinh doanh và tồn kho cho nhiều business độc lập. Mỗi business có dữ liệu, thành viên, quyền và master data riêng. Hệ thống hiện tập trung vào quản lý kho mini qua API.

## Vấn đề sản phẩm giải quyết

- Quản lý nhiều business trong cùng một tài khoản hệ thống.
- Chuẩn hóa người dùng, vai trò và quyền thao tác theo từng business.
- Quản lý danh mục sản phẩm, đơn vị, kho, khách hàng và nhà cung cấp.
- Ghi nhận tồn đầu kỳ và các biến động nhập/xuất.
- Có lịch sử movement để truy vết và snapshot để đọc tồn hiện tại nhanh.

## Người dùng chính

- **Owner:** chủ business, có quyền cao nhất trong business.
- **Manager:** quản lý vận hành được cấp các quyền quản lý đã định nghĩa.
- **Staff:** nhân viên thao tác các chức năng cơ bản được cấp.
- **PM/PA/QA:** nhóm nội bộ sử dụng wiki để xác định phạm vi và expected behavior.

## Năng lực hiện có

1. Đăng ký tài khoản và tạo business ban đầu.
2. Đăng nhập, logout, xem thông tin tài khoản bằng JWT.
3. Quản lý membership và role theo business.
4. CRUD master data: đơn vị, kho, category, product, customer, supplier.
5. Tạo, sửa, xem, xác nhận và hủy chứng từ nhập/xuất kho.
6. Tạo và sửa Inventory Opening khi chưa có movement liên quan.
7. Ghi nhận movement và cập nhật snapshot tồn kho trong transaction xử lý.
8. Hỗ trợ retry/idempotency ở processing chứng từ.

## Phạm vi chưa được coi là hoàn chỉnh

- Chưa có bằng chứng về các luồng transfer, stock adjustment, kiểm kê, bán hàng hoặc mua hàng hoàn chỉnh.
- Chưa có quyết định business cuối cùng về unit conversion, tồn âm, costing policy và master inactive.
- Không mô tả hệ thống là FIFO, Moving Average hay một phương pháp valuation chính thức.
- Frontend Vue/TypeScript/Pinia nằm trong `frontend/`; wiki này chỉ mô tả business scope, không giả định mọi màn hình Vue đã hoàn chỉnh.

## Quan hệ giữa các module

```mermaid
flowchart LR
    A[User / JWT] --> B[Business membership]
    B --> C[Permission context]
    C --> D[Master data]
    D --> E[Warehouse document]
    D --> F[Inventory Opening]
    E --> G[Stock Movement ledger]
    F --> G
    G --> H[Inventory Stock snapshot]
```

**Evidence:** `routes/api.php`, `app/Support/BusinessContext.php`, `app/Models/User.php`, `app/Services/WarehouseDocumentService.php`, `app/Services/InventoryOpeningService.php`, `app/Jobs/ProcessWarehouseDocumentInventory.php`.
