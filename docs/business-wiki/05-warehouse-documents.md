# 05. Chứng từ kho

## Khái niệm

Warehouse Document là phiếu nghiệp vụ tổng, gồm loại nhập hoặc xuất và các dòng sản phẩm. Document lưu thông tin kho, ngày, tổng tiền, người tạo/người duyệt và trạng thái xử lý tồn.

## Loại chứng từ

- `import`: nhập kho, quantity delta dương.
- `export`: xuất kho, quantity delta âm.

## Trạng thái business

| Trạng thái | Ý nghĩa | Thao tác chính |
|---|---|---|
| `draft` | Đang soạn, chưa ghi nhận tồn | Sửa, thêm dòng, xác nhận |
| `confirmed` | Đã xác nhận, chờ/đang/đã xử lý tồn | Không coi là đã hoàn tất cho đến khi processing completed |
| `cancelled` | Đã hủy | Không sửa như draft; nếu đã post thì có reversal |

## Trạng thái processing tồn

| Giá trị | Ý nghĩa |
|---|---|
| `pending` | Chờ job xử lý sau khi confirm |
| `processing` | Worker đang giữ quyền xử lý |
| `completed` | Movement và snapshot đã cập nhật thành công |
| `failed` | Lần xử lý gần nhất thất bại; có thông tin lỗi để retry/điều tra |

Processing token dùng để ngăn worker cũ ghi đè kết quả của worker mới. Đây là cơ chế kỹ thuật hỗ trợ invariant nghiệp vụ “một chứng từ không được ghi tồn trùng”.

## Tạo và sửa

- Tạo mới mặc định là draft; client không được tự đặt status/approved fields qua request tạo.
- Chi tiết có product, unit, quantity, unit price và thuế.
- Khi chi tiết được gửi, subtotal/tax/total được tính lại từ chi tiết.
- Chỉ draft mới nên được chỉnh sửa theo service hiện tại; việc expose các transition khác phải theo business decision.
- Foreign key của warehouse/product/unit phải thuộc business hiện tại.

## Xác nhận

Điều kiện:

- Document đang draft.
- Có ít nhất một detail.
- User có permission `warehouse_documents.confirm`.

Kết quả:

- Status chuyển confirmed.
- Ghi approver và thời điểm duyệt.
- Đặt inventory status pending.
- Dispatch job sau commit.

Confirm không trực tiếp đồng nghĩa stock đã cập nhật.

## Hủy

Điều kiện:

- Document đang confirmed.
- Không ở inventory processing.

Nếu đã completed, hệ thống tạo reversal cho từng movement gốc rồi tổng hợp snapshot. Nếu chưa có movement, không tạo reversal giả. Việc hủy không xóa movement gốc.

## Giá và thuế

`unit_price` đang được lưu trên dòng và được dùng làm `unit_cost` khi processing movement theo implementation hiện tại. Đây là behavior đã thấy trong code nhưng ý nghĩa “giá chứng từ = giá vốn” chưa được business xác nhận độc lập. `is_price_includes_tax` có nhánh tính toán trong service nhưng chưa được request validation mở chính thức; xem Q-006.

**Evidence:** `app/Services/WarehouseDocumentService.php`, `app/Jobs/ProcessWarehouseDocumentInventory.php`, `app/Http/Requests/StoreWarehouseDocumentRequest.php`, `database/migrations/2026_04_13_000200_create_warehouse_documents_table.php`, `database/migrations/2026_04_13_000300_create_warehouse_document_details_table.php`.
