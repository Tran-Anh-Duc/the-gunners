# Queue và scheduler khi triển khai

## Cấu hình đã xác nhận

- `config/queue.php` hỗ trợ `sync`, `database`, `redis`, SQS và Beanstalkd.
- `docker-compose.yml` đặt `QUEUE_CONNECTION=sync`.
- Compose hiện không có Redis service.
- Composer script `dev` trong `composer.json` gọi Artisan command `php artisan queue:listen`; repository không có Composer script riêng tên `queue:listen`.
- Với `sync` queue, job chạy đồng bộ trong request/dispatch flow và không có queue worker độc lập cần restart.
- `routes/console.php` hiện chỉ đăng ký command `inspire`; chưa có scheduled task thực tế được xác nhận.
- Chưa có service manager, scheduler container hoặc cron deployment config trong repository.

Các thông tin về Production queue backend, worker manager, Redis và scheduler là `TODO: Requires confirmation`.

## Khi queue là `sync`

Trong cấu hình hiện tại:

- không có backlog queue để drain;
- `queue:restart` không giải quyết deployment synchronization như với async worker;
- job dài vẫn làm request/transaction dài;
- thay đổi job code có hiệu lực cùng code request sau deploy.

Nếu chuyển sang `database` hoặc `redis`, phải xem đó là thay đổi hạ tầng và hoàn thiện toàn bộ checklist worker trước khi bật.

## Khi dùng async queue

### Worker lifecycle

Worker phải:

- chạy đúng release SHA;
- có timeout phù hợp với job;
- có `retry_after` lớn hơn timeout và đủ margin;
- có `tries`, backoff và failed job policy;
- được drain trước migration không backward-compatible;
- được restart sau deploy để không giữ code cũ.

Lệnh Laravel tham khảo cho async queue (chưa phải lệnh Production đã được xác nhận):

```bash
# UNVERIFIED - REQUIRES INFRASTRUCTURE CONFIRMATION
php artisan queue:work --queue=default --tries=3 --timeout=<worker-timeout-seconds>
php artisan queue:restart
php artisan queue:failed
php artisan queue:retry <id>
```

`queue:restart` báo worker thoát sau job hiện tại; cần process manager khởi động worker mới. Process manager cụ thể chưa được xác nhận.

`retry_after` phải lớn hơn worker timeout và có safety margin. Ngoài ra phải tính cả termination grace period của process manager; grace period không được làm worker bị dừng giữa transaction hoặc trước khi job xử lý an toàn. Cấu hình hiện tại đặt mặc định `retry_after=90` cho database và Redis (`config/queue.php`), vì vậy không được dùng timeout `120` nếu chưa xác nhận và điều chỉnh cả hai giá trị.

**Release gate bắt buộc:** trước khi bật async worker cho `ProcessWarehouseDocumentInventory`, phải chứng minh `retry_after`/visibility timeout lớn hơn job timeout `120` giây với margin, worker timeout và process-manager grace period tương thích. Compose và `.env.example` hiện dùng `QUEUE_CONNECTION=sync`; đây là điều kiện cho rollout tương lai, không phải cấu hình Production đã xác nhận.

Với database queue, xác nhận `DB_QUEUE_RETRY_AFTER` và bảng queue/failed-jobs trước khi bật worker. Với Redis queue, xác nhận `REDIS_QUEUE_RETRY_AFTER`, visibility/retry behavior, Redis connection và persistence/monitoring. Các giá trị và process manager Production đều là `TODO: Requires confirmation`; không coi ví dụ trên là cấu hình đã triển khai.

### Drain và restart

1. Ngừng nhận job mới hoặc pause dispatch theo release plan.
2. Theo dõi job đang chạy và queue depth.
3. Chờ job an toàn hoàn tất hoặc xử lý stuck job theo runbook.
4. Deploy code/migration tương thích.
5. Chạy `php artisan queue:restart` nếu async worker đang được triển khai.
6. Khởi động worker bằng process manager đã được xác nhận.
7. Xác nhận worker log ghi release SHA mới.

Không kill -9 worker đang ghi dữ liệu nếu chưa hiểu transaction/idempotency của job.

### Retry và idempotency

Mọi job mới phải:

- có identity/idempotency key;
- không tạo duplicate khi retry sau commit;
- rollback movement và snapshot cùng transaction;
- xử lý timeout/crash và stale claim;
- ghi failed job với context đủ để recovery;
- không phụ thuộc state in-memory của worker cũ.

Đặc biệt không deploy worker mới khi schema mới chưa tồn tại. Không để worker cũ tiếp tục xử lý cùng loại job nếu cơ chế fencing chỉ được hỗ trợ bởi code mới.

## Inventory processing token và fencing

Migration `2026_12_25_000100_add_inventory_processing_token_to_warehouse_documents_table` thêm column nullable `CHAR(36)` `inventory_processing_token` và index cho bảng `warehouse_documents`. Đây là migration hỗ trợ fencing của inventory worker; nó không tự làm cho worker cũ an toàn.

Quy trình này chỉ áp dụng khi async worker thực sự được triển khai. Với cấu hình hiện tại `QUEUE_CONNECTION=sync`, không có worker queue độc lập để drain/start; các bước worker dưới đây là yêu cầu cho kiến trúc tương lai hoặc Production sau khi được xác nhận:

1. Backup database theo chính sách của môi trường.
2. Stop/drain worker cũ nếu có async worker.
3. Deploy application code và migration artifacts tương thích.
4. Apply migration.
5. Verify column và index tồn tại trong database đích.
6. Kiểm tra các document có `inventory_status = 'processing'` và `inventory_processing_started_at IS NULL`; điều tra movement và snapshot trước khi quyết định recovery.
7. Không reset mù các document này về `pending` hoặc `failed`.
8. Start worker version mới nếu async queue đã được cấu hình.
9. Chạy smoke test posting, cancellation và retry; verify ledger và snapshot consistency.

Worker cũ không hiểu fencing token. Không để worker cũ và worker mới cùng xử lý một document; phải drain/stop worker cũ trước khi bật worker mới có fencing. Sau deploy phải xác nhận retry sau commit/rollback không tạo duplicate movement và worker mất token không thể ghi tiếp.

## Scheduler

Hiện chưa có scheduled task thực tế trong `routes/console.php` và chưa có cấu hình cron/scheduler service trong repository.

Trước khi thêm scheduler Production:

- xác định host/process chịu trách nhiệm chạy `php artisan schedule:run` mỗi phút hoặc `schedule:work`;
- dùng một cơ chế duy nhất để tránh duplicate execution;
- thêm `withoutOverlapping`, `onOneServer` hoặc distributed lock khi cần;
- ghi rõ timezone;
- thêm monitoring cho missed/overlapping task;
- rehearsal trên Dev.

Không tự khởi động nhiều scheduler instance nếu chưa có lock strategy.

## Redis

Redis config có trong `config/database.php`, `config/cache.php` và `.env.example`, nhưng Compose không chạy Redis. Nếu dùng Redis:

- xác nhận version, persistence, auth/TLS và network;
- tách cache/queue connection khi cần;
- đặt prefix theo environment;
- monitor memory, evictions, latency và connection failure;
- kiểm tra retry/visibility timeout;
- có fallback/recovery plan.

## Kiểm tra sau deploy

- [ ] Nếu async queue được triển khai, worker/process đang chạy đúng release SHA.
- [ ] Nếu async queue được triển khai, queue backend connection thành công.
- [ ] Nếu async queue được triển khai, không có failed job mới bất thường.
- [ ] Nếu async queue được triển khai, queue depth/backlog trong ngưỡng.
- [ ] Nếu async queue được triển khai, job retry không tạo duplicate.
- [ ] Nếu scheduler được triển khai và có scheduled task, chỉ có một execution path.
- [ ] Log ghi đúng environment và không lộ secret.
