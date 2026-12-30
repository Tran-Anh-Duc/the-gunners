# 04. Quản lý kho và master data

## Mục đích

Module cung cấp dữ liệu nền để tạo chứng từ và theo dõi tồn. Mọi record thuộc một business cụ thể.

## Các đối tượng

| Đối tượng | Vai trò nghiệp vụ |
|---|---|
| Unit | Đơn vị tính của product/opening/document line |
| Warehouse | Nơi lưu trữ tồn |
| Category | Nhóm phân loại product |
| Product | Catalog hàng hóa được theo dõi tồn |
| Customer | Danh bạ khách hàng |
| Supplier | Danh bạ nhà cung cấp |

## Product

- Bắt buộc có unit thuộc cùng business.
- Category có thể bỏ trống.
- Nếu không gửi SKU, hệ thống sinh SKU theo business.
- Mặc định hiện có: `simple`, `track_inventory=true`, cost/sale price bằng 0, active.
- Update không cho sửa SKU theo request hiện tại.

## Warehouse và Unit

Warehouse và unit có CRUD theo business. Schema dùng foreign key `restrictOnDelete` ở các bảng inventory, vì vậy xóa record đang được tham chiếu có thể bị từ chối. Chính sách chuyển inactive hoặc cho phép chọn inactive trong chứng từ chưa được business chốt.

## Validation và quyền

- Danh sách và chi tiết phải lọc theo business.
- Tạo/sửa/xóa cần permission tương ứng.
- Foreign key không chỉ cần tồn tại; phải thuộc đúng business.
- Không tự suy ra unit conversion. Hiện quantity được cộng theo product/warehouse, trong khi snapshot không lưu conversion factor.

## Quan hệ với Inventory

Product, unit và warehouse là dữ liệu đầu vào của:

- Inventory Opening.
- Warehouse Document detail.
- Inventory Stock Movement.
- Inventory Stock snapshot.

Thay đổi master data không được làm mất khả năng đọc lịch sử đã ghi nhận. Quy tắc inactive và lịch sử là câu hỏi mở, xem Q-004.

**Evidence:** `routes/api.php`, các controller/service master data trong `app/Http/Controllers/Api/` và `app/Services/`, migration `2026_03_17_160000_create_business_core_tables.php`, `2026_04_03_000100_refactor_warehouses_and_add_categories.php`.
