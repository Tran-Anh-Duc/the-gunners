# Checklist triển khai chuẩn

Đây là checklist bắt buộc. Người thực hiện đánh dấu từng mục và lưu commit SHA/release evidence.

## Stage 1 - Local development

### Source và review

- [ ] Xác nhận branch hiện tại: `git branch --show-current`.
- [ ] Kiểm tra thay đổi ngoài phạm vi: `git status --short`.
- [ ] Đọc toàn bộ `git diff`.
- [ ] Chạy `git diff --check`.
- [ ] Xác nhận không có `.env`, secret, credential hoặc dump dữ liệu trong diff.
- [ ] Cập nhật tài liệu nếu thay đổi runtime, migration, queue, scheduler hoặc storage.

### Backend

- [ ] Chạy test liên quan:

```bash
docker compose exec -T app php artisan test tests/Feature/<RelevantTest>.php
```

- [ ] Chạy full PHPUnit khi thay đổi cross-module hoặc trước merge:

```bash
docker compose exec -T app php artisan test
```

- [ ] Chạy Pint:

```bash
docker compose exec -T app ./vendor/bin/pint --test
```

- [ ] Kiểm tra syntax các file PHP đã sửa:

```bash
docker compose exec -T app php -l app/Path/ChangedFile.php
```

- [ ] Kiểm tra migration bằng database local riêng.
- [ ] Review rollback; không chạy rollback mù trên dữ liệu có giá trị.
- [ ] Kiểm tra queue job, retry, timeout và scheduler bị ảnh hưởng.
- [ ] Đọc log sau test, không bỏ qua exception hoặc failed job.

### Frontend và image

- [ ] Nếu frontend thay đổi, chạy build trong môi trường Node 20 tương đương.
- [ ] Nếu thay đổi Dockerfile, package hoặc frontend build, rebuild image:

```bash
docker compose build app
```

- [ ] Kiểm tra asset trong `public/build`.
- [ ] Smoke test app tại `http://localhost:18080`.

## Stage 2 - Local -> Dev

- [ ] Ghi exact commit SHA cần deploy.
- [ ] Xác nhận Dev đang ở release trước và database migration status.
- [ ] Backup Dev database nếu migration/data change có rủi ro.
- [ ] Review migration: destructive, lock dài, index lớn, backfill, foreign key.
- [ ] Xác định compatibility với app/worker version đang chạy.
- [ ] Nếu Dev có async queue worker hoặc scheduler process, xác định drain/restart và scheduler window tương ứng; với cấu hình hiện tại, ghi rõ các thành phần này chưa được triển khai.
- [ ] Build artifact/image từ đúng commit.
- [ ] Deploy đúng artifact; không chạy `composer update` hoặc `npm update`.
- [ ] Chạy migration đúng thứ tự:

```bash
docker compose -f docker-compose.yml -f docker-compose.aiven.yml exec app \
  php artisan migrate --force
```

- [ ] Clear/rebuild cache phù hợp:

```bash
docker compose -f docker-compose.yml -f docker-compose.aiven.yml exec app \
  php artisan optimize:clear
```

- [ ] Nếu Dev đã bật async queue worker, drain/restart worker theo [queue-and-scheduler-deployment.md]; với cấu hình hiện tại `sync`, không thực hiện bước này.
- [ ] Kiểm tra health endpoint, log, failed jobs và database consistency.
- [ ] Chạy smoke test API/frontend trên Dev.
- [ ] Ghi lại migration batch, worker version và kết quả smoke test.

## Stage 3 - Dev -> Production

- [ ] Có approval release.
- [ ] Production sẽ dùng đúng commit/image SHA đã pass Dev.
- [ ] Backup database và xác nhận backup có thể đọc/restore.
- [ ] Chọn maintenance, rolling hoặc expand-and-contract; không mặc định maintenance.
- [ ] Nếu Production có async worker, drain worker cũ; không để mixed-version worker xử lý cùng job.
- [ ] Xác nhận migration compatibility trước khi deploy code.
- [ ] Deploy artifact/code.
- [ ] Chạy migration với `--force` sau khi xác nhận backup:

```bash
# UNVERIFIED - REQUIRES INFRASTRUCTURE CONFIRMATION
<approved-production-runner> php artisan migrate --force
```

- [ ] Nếu Production có async queue worker, restart worker sau migration/code.
- [ ] Nếu bật async inventory worker, xác nhận `retry_after`/visibility timeout lớn hơn job timeout `120` giây với margin và process-manager grace period tương thích; cấu hình hiện tại vẫn là `QUEUE_CONNECTION=sync`.
- [ ] Nếu Production có scheduler process và scheduled task, restart/enable đúng một scheduler instance.
- [ ] Chạy `php artisan optimize` qua production runner đã được phê duyệt sau khi environment chính xác.
- [ ] Kiểm tra health, error rate, queue backlog, failed jobs, DB locks và storage.
- [ ] Chạy smoke test login, tenant scope, module chính và một flow ghi dữ liệu.
- [ ] Theo dõi sau release theo cửa sổ đã thống nhất.
- [ ] Nếu lỗi, dừng rollout và dùng [rollback-and-recovery.md].

### Inventory processing token (khi release có liên quan)

- [ ] Xác nhận migration `2026_12_25_000100_add_inventory_processing_token_to_warehouse_documents_table` có trong commit/release.
- [ ] Backup theo chính sách môi trường trước migration.
- [ ] Nếu có async worker cũ, drain/stop trước khi bật worker có fencing.
- [ ] Apply migration và verify column nullable `CHAR(36)` cùng index tồn tại.
- [ ] Kiểm tra document `inventory_status = 'processing'` với `inventory_processing_started_at IS NULL`; điều tra movement/snapshot, không reset mù.
- [ ] Chỉ start worker mới sau khi schema và legacy processing documents đã được kiểm tra.
- [ ] Chạy posting/cancellation/retry smoke test và verify ledger/snapshot consistency.

## Maintenance mode và zero downtime

Maintenance mode phù hợp khi:

- migration không backward-compatible;
- có data backfill cần chặn ghi;
- worker/job không thể chạy giữa hai schema;
- release đầu tiên chưa có rolling strategy.

Không cần maintenance mode khi:

- migration expand-only và tương thích cả code cũ/mới;
- deploy artifact bất biến;
- worker được drain/restart có kiểm soát;
- health check xác nhận từng instance.

Zero-downtime là mục tiêu thiết kế, không phải giả định. Nếu chưa có load balancer/rolling infrastructure được xác nhận, dùng quy trình có kiểm soát và ghi rõ downtime window.
