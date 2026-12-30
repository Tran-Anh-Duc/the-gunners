# Chiến lược database migration

## Nguyên tắc

- Mọi schema change phải là Laravel migration trong Git.
- Không sửa tay schema Dev/Production nếu không có migration và kế hoạch reconciliation được duyệt.
- Không chạy `migrate:fresh`, `migrate:refresh`, `migrate:reset` hoặc `db:wipe` trên shared Dev/Production.
- Không dùng `migrate:rollback` như cơ chế phục hồi dữ liệu mặc định.
- Migration phải review foreign key, index, unique constraint, datatype, nullability, default và thứ tự phụ thuộc.

## Phân loại migration

### Safe/expand

Ví dụ:

- thêm nullable column;
- thêm bảng mới;
- thêm index sau khi đánh giá lock;
- thêm code đọc column mới sau khi column đã tồn tại.

### Risky/destructive

- drop/rename column;
- đổi datatype hoặc nullability;
- drop index/foreign key đang được dùng;
- backfill lớn trong transaction;
- thay đổi enum;
- xóa hoặc thay đổi ý nghĩa dữ liệu.

Risky migration phải có backup, thời gian lock dự kiến, monitoring, rollback/forward-fix plan và rehearsal trên Dev.

## Expand-and-contract

Với thay đổi cần nhiều release:

1. **Expand:** thêm column/table/index mới, nullable hoặc có default an toàn.
2. Deploy code tương thích cả schema cũ và mới.
3. Backfill theo batch nhỏ, có checkpoint và retry.
4. Chuyển code đọc/ghi sang schema mới.
5. Verify số liệu và traffic.
6. **Contract:** xóa schema cũ ở release sau, khi không còn worker/code cũ.

Không deploy code mới yêu cầu column mới trước migration. Không xóa column khi worker cũ còn có thể chạy.

## Schema migration và data migration

- Schema migration tạo cấu trúc.
- Data migration/backfill thay đổi dữ liệu.
- Không gộp backfill lớn vào migration request/transaction nếu có nguy cơ timeout hoặc lock dài.
- Với dữ liệu quan trọng, ưu tiên command/job có progress, idempotency và audit log.
- Forward-fix thường an toàn hơn rollback sau khi dữ liệu mới đã được ghi.

## Large table và lock

Trước migration lớn:

- đo kích thước bảng và index;
- kiểm tra execution plan;
- xác định lock/metadata lock;
- chạy trên Dev với dữ liệu gần production;
- đặt maintenance hoặc online migration strategy phù hợp;
- theo dõi connection, lock wait, deadlock và latency.

MySQL hiện tại là 8.0 trong Docker. Production phải xác nhận engine/version tương thích trước release.

### Giới hạn kiểm thử SQLite và yêu cầu MySQL

PHPUnit hiện ép `DB_CONNECTION=sqlite` và `DB_DATABASE=:memory:`. Test SQLite pass không chứng minh row locking, deadlock, concurrent upsert, transaction isolation, MySQL-specific DDL/index behavior hoặc correctness khi queue workers chạy đồng thời.

Phân biệt các mức kiểm thử:

- SQLite unit/regression test: kiểm tra logic ứng dụng và regression cơ bản.
- MySQL integration test: kiểm tra migration, constraint, transaction và SQL trên MySQL version tương thích target.
- Real concurrency test: dùng independent database connections hoặc worker processes để kiểm tra lock, retry, race và deadlock thực tế.

Trước Production, mọi thay đổi liên quan database concurrency, locking, transaction, unique constraint hoặc MySQL-specific behavior phải có bằng chứng MySQL test phù hợp. Không kết luận an toàn concurrency chỉ từ PHPUnit SQLite; repository hiện chưa được coi là có đầy đủ MySQL integration/concurrency suite nếu chưa có test evidence riêng.

## Lệnh và phạm vi an toàn

### Local riêng

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan migrate:status
docker compose exec app php artisan migrate --pretend
```

Có thể reset database Local riêng khi đã xác nhận không chứa dữ liệu cần giữ:

```bash
docker compose exec app php artisan migrate:fresh --seed
```

Không dùng các lệnh reset này trên Dev dùng chung hoặc Production.

### Dev

```bash
docker compose -f docker-compose.yml -f docker-compose.aiven.yml exec app \
  php artisan migrate:status

docker compose -f docker-compose.yml -f docker-compose.aiven.yml exec app \
  php artisan migrate --pretend

docker compose -f docker-compose.yml -f docker-compose.aiven.yml exec app \
  php artisan migrate --force
```

`migrate --pretend` chỉ xem SQL, không thay đổi database. Backup và approval cần có trước `migrate --force`.

### Production

> **UNVERIFIED – REQUIRES INFRASTRUCTURE CONFIRMATION.** Production topology, container/service name, release directory, process manager và deployment mechanism chưa được xác nhận. Các lệnh dưới đây là các bước Artisan cần thực hiện trong release environment, không phải Docker Compose instructions và không được chạy nguyên văn cho đến khi hạ tầng được phê duyệt.

```bash
cd <production-release-directory>
<approved-production-runner> php artisan migrate:status
<approved-production-runner> php artisan migrate --pretend
<approved-production-runner> php artisan migrate --force
```

`<approved-production-runner>` có thể là cơ chế container, release command hoặc process wrapper do team hạ tầng phê duyệt; không giả định Production dùng Docker Compose. Chạy bằng release user/service account đã được cấp quyền, không dùng credential cá nhân trong shell history. Final command phải được chốt sau khi chọn topology và process manager.

### Inventory processing token migration

Migration `2026_12_25_000100_add_inventory_processing_token_to_warehouse_documents_table` thêm nullable `CHAR(36)` `inventory_processing_token` và index. Migration phải tồn tại trong target release và được apply trước khi start worker version mới có fencing.

Worker cũ không hiểu token. Nếu có async workers, drain/stop worker cũ trước khi bật worker mới; không để old/new workers xử lý cùng document. Sau migration, verify column/index tồn tại và kiểm tra document có `inventory_status = 'processing'` cùng `inventory_processing_started_at IS NULL`. Phải điều tra movement và snapshot của các document này trước recovery; không reset mù về `pending` hoặc `failed`.

Thứ tự tối thiểu: backup theo policy → drain old async workers nếu có → deploy code/migration artifacts tương thích → apply migration → verify column/index → verify legacy processing documents → start new workers nếu đã cấu hình → smoke test posting/cancellation/retry → verify ledger và snapshot consistency. Với queue hiện tại `sync`, các bước worker là conditional/future requirement.

## Rollback limitations

`migrate:rollback` chỉ đảo schema theo migration batch; nó không tự phục hồi:

- rows đã insert/update;
- file upload;
- job đã chạy;
- message đã gửi;
- dữ liệu đã bị transform;
- code đã ghi theo schema mới.

Sau khi release ghi dữ liệu mới, rollback schema có thể làm code cũ không đọc được dữ liệu hoặc làm mất dữ liệu. Khi đó phải chọn code rollback tương thích, restore backup có kiểm soát hoặc forward-fix.

## Verification sau migration

- [ ] `php artisan migrate:status` đúng batch.
- [ ] Schema/index/foreign key đúng expected.
- [ ] App health và cache load thành công.
- [ ] Queue worker không báo unknown column/table.
- [ ] Smoke test đọc và ghi các module bị ảnh hưởng.
- [ ] Kiểm tra row count/checksum hoặc invariant dữ liệu liên quan.
- [ ] Ghi migration batch và kết quả vào release record.
