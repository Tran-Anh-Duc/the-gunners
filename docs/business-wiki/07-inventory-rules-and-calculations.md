# 07. Quy tắc và tính toán tồn kho

## Quantity

Quantity được biểu diễn bằng delta:

- Import/opening: dương.
- Export: âm.
- Reversal: ngược dấu movement gốc.

Số tồn hiện tại là tổng delta của toàn bộ movement trong cùng business, warehouse và product. Snapshot không tự quyết định số tồn nếu lệch ledger; cần reconcile theo ledger.

## Inventory value

Mỗi movement có `value_delta`. Processing hiện tại tính:

`value_delta = quantity_delta × unit_cost`

Với warehouse document, `unit_cost` hiện lấy từ `detail.unit_price` theo code. Với opening, `unit_cost` lấy từ `opening.unit_cost`.

Tổng giá trị tồn:

`inventory_value = SUM(value_delta)`

## Average unit cost

Snapshot lưu:

`avg_unit_cost = inventory_value / quantity_on_hand` khi quantity dương; nếu không thì bằng 0.

Đây là giá trị dẫn xuất để hiển thị/sử dụng nhanh, **không đủ bằng chứng để gọi là Moving Average costing policy**. Repository chưa xác nhận FIFO, LIFO hay Moving Average là chính sách valuation chính thức.

## Thuế và giá trị chứng từ

Subtotal, tax và total của chứng từ được tính từ quantity, unit price và tax rate ở detail. Đây là tính toán tổng tiền chứng từ, chưa được business xác nhận là costing policy cho tồn kho. Việc giá đã gồm thuế hay chưa cần decision riêng.

## Unit

Movement và detail có `unit_id`, nhưng stock key chỉ gồm warehouse/product và snapshot không chứa conversion factor. Vì vậy:

- không được tự cộng quantity của các unit khác nhau;
- chưa được tuyên bố có unit conversion;
- cần chốt canonical unit, tỷ lệ, precision và rounding trước khi mở rộng.

## Tồn âm

Processing hiện từ chối khi aggregate quantity âm trong transaction export. Chính sách business về override/tồn âm chưa được owner xác nhận; behavior hiện tại được đánh dấu IMPLEMENTED — BUSINESS CONFIRMATION REQUIRED.

**Evidence:** `ProcessWarehouseDocumentInventory.php`, `InventoryOpeningService.php`, `InventoryStockMovementRepository.php`, migration inventory movement/stock, roadmap B-02–B-04.
