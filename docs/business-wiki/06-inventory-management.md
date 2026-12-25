# 06. Quản lý tồn kho

## Hai lớp dữ liệu

### Movement ledger

`inventory_stock_movements` là lịch sử các biến động đã ghi nhận. Mỗi movement gắn business, warehouse, product, unit, nguồn nghiệp vụ, quantity delta, unit cost và value delta.

Ledger là source of truth để:

- truy vết biến động;
- tính tổng quantity/value;
- dựng lại snapshot;
- kiểm tra processing có bị ghi trùng không.

Movement không được chỉnh sửa hoặc xóa như một record CRUD thông thường. Correction/cancellation dùng movement ngược chiều.

### Inventory snapshot

`inventory_stocks` là số dư hiện tại theo business + warehouse + product. Snapshot có quantity, inventory value, average unit cost dẫn xuất và movement cuối cùng.

Snapshot là read model/cache nghiệp vụ; không được cập nhật độc lập mà không có movement tương ứng hoặc quy trình reconcile được phê duyệt.

## Inventory Opening

Opening đại diện số lượng và giá trị tồn ban đầu của một business tại một warehouse/product/unit và ngày opening.

Khi tạo:

1. Kiểm tra không có operational movement ở stock key.
2. Tạo opening.
3. Tạo opening movement.
4. Đồng bộ snapshot trong cùng transaction.

Khi sửa:

- Chỉ được sửa khi chưa có movement liên quan.
- Nếu dữ liệu opening thay đổi trước khi có operational movement, hệ thống dùng reversal movement cho movement opening cũ và tạo movement mới.
- Không được sửa sau khi đã phát sinh movement liên quan, **kể cả movement của chứng từ đã từng post rồi bị hủy**. Reversal không xóa lịch sử đã phát sinh.

## Stock Movement

Movement được tạo từ:

- Inventory Opening.
- Warehouse Document import/export.
- Reversal của opening hoặc warehouse document.

Các source type adjustment/transfer có constant trong model nhưng chưa có workflow API hoàn chỉnh được xác nhận; không coi chúng là module đang vận hành.

## Processing và retry

Confirm dispatch job sau commit. Worker claim document bằng token, khóa các stock key theo thứ tự ổn định, tạo movement nếu chưa có movement cùng source line, aggregate ledger, rồi cập nhật snapshot và đánh dấu completed.

Nếu lỗi:

- transaction ghi movement/snapshot bị rollback;
- document được đánh dấu failed theo token;
- job có thể retry;
- kiểm tra source uniqueness/idempotency ngăn tạo duplicate movement.

## Hủy và lịch sử

Hủy chứng từ đã completed tạo movement reversal, giữ movement gốc và cập nhật snapshot theo tổng ledger. Vì vậy lịch sử vẫn thể hiện cả nghiệp vụ ban đầu và việc hoàn tác.

## Invariant nghiệp vụ

- `quantity_on_hand = SUM(quantity_delta)` theo business/warehouse/product.
- `inventory_value = SUM(value_delta)` cùng scope.
- Snapshot và movement phải được cập nhật nhất quán trong transaction.
- Một source line không được tạo movement trùng.
- Business khác không được nhìn thấy hoặc làm thay đổi movement/stock.

**Evidence:** `InventoryOpeningService`, `WarehouseDocumentService`, `ProcessWarehouseDocumentInventory`, `InventoryStockMovementRepository`, `InventoryStockRepository`, `InventoryOpeningModuleTest`.
