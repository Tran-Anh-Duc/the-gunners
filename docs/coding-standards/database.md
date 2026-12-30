# Chuẩn database

## Migration

Mọi schema change phải là Laravel migration được commit. Naming hiện tại dùng timestamp và mô tả, ví dụ:

- `2026_03_17_160000_create_business_core_tables.php`
- `2026_06_04_000100_create_inventory_stock_movements_table.php`
- `2026_12_25_000100_add_inventory_processing_token_to_warehouse_documents_table.php`

Không sửa tay shared schema, không dùng `migrate:fresh`, `db:wipe` hoặc destructive reset trên Dev/Production. Xem thêm `docs/deployment/database-migration-strategy.md`.

## Tenant schema

`businesses` là tenant gốc. User không chứa role tenant trực tiếp; `business_users` giữ membership, role, status và ownership. Bảng tenant-owned phải có `business_id` và query/index/unique constraint phải xét business.

Foreign key tới resource tenant khác phải được kiểm tra cùng business ở request/service. Application validation không thay thế database FK/unique constraint.

## Keys, constraints và indexes

- Dùng `id`/`foreignId` theo convention hiện tại.
- Dùng FK với hành vi delete rõ ràng: `cascadeOnDelete`, `restrictOnDelete` hoặc `nullOnDelete`.
- Dùng unique constraint cho invariant không được phép trùng, ví dụ `business_id + user_id`, `business_id + warehouse_id + product_id`.
- Tạo index theo query thực tế và tenant prefix.
- Nullable/default phải phản ánh lifecycle; không thêm default để che dữ liệu thiếu.

Ví dụ `inventory_stocks` có unique `uq_is_business_warehouse_product`; `inventory_stock_movements` có unique source-line-stock để hỗ trợ idempotency.

## Decimal và thời gian

Số lượng/giá trị dùng decimal trong schema; không đổi sang float trong database. Model cast decimal hiện tại là evidence cho precision. `movement_date` là date, `posted_at`/timestamps là datetime/timestamp.

Application config mặc định timezone là UTC, trong khi Business có timezone riêng. Không tự format theo `Asia/Ho_Chi_Minh`; dùng field/config đã được quyết định. Transformer hiện format một số API date thành `d/m/Y H:i`, Inventory Opening grouping dùng `Y-m-d`; giữ contract endpoint hiện tại.

## Ledger và snapshot

`inventory_stock_movements` là append-only ledger, gồm opening, opening reversal, warehouse document, warehouse reversal và các source type được định nghĩa. `inventory_stocks` là snapshot/cache.

Invariant bắt buộc:

```text
quantity_on_hand = SUM(quantity_delta)
inventory_value  = SUM(value_delta)
```

Mọi movement creation, reversal, aggregate và snapshot save phải nằm trong cùng transaction use case. Snapshot phải aggregate theo `business_id`, `warehouse_id`, `product_id` và bao gồm reversal. Không update/delete movement lịch sử để “sửa số”.

## Locking và concurrency

MySQL/ InnoDB là engine đã xác nhận cho inventory tables. Lock rows theo protocol đã được triển khai, sort keys ổn định và không lock row opening riêng trước stock. `lockForUpdate()` không bảo vệ row chưa tồn tại; missing stock phải được serialize bằng unique key/upsert rồi lock row.

SQLite PHPUnit không chứng minh MySQL locking/deadlock/isolation/concurrent upsert. Thay đổi liên quan phải có MySQL integration/concurrency evidence.

## Data migration

Data backfill lớn phải có checkpoint, idempotency, audit và kế hoạch rollback/forward-fix. Không gộp operation dài vào request transaction nếu có lock/timeout risk. Không restore backup cũ đè dữ liệu mới mà không có cut-off/replay plan.
