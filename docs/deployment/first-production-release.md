# Checklist release Production đầu tiên

Đây là checklist riêng cho release đầu tiên. Mục nào chưa có bằng chứng phải ghi `TODO: Requires confirmation`; không đánh dấu hoàn thành bằng giả định.

## 1. Governance và release

- [ ] Chốt owner release, approver, on-call và người quyết định rollback.
- [ ] Chốt commit/release SHA đã pass Dev.
- [ ] Chốt release notes, migration list và risk register.
- [ ] Chốt downtime/rolling strategy.
- [ ] Chốt RPO/RTO và cửa sổ monitoring.
- [ ] Chốt quyền truy cập Production và audit trail.

## 2. Infrastructure

- [ ] Xác nhận domain và DNS.
- [ ] Xác nhận HTTPS certificate, renewal và redirect HTTP.
- [ ] Xác nhận firewall/security group/network.
- [ ] Xác nhận web server/reverse proxy.
- [ ] Xác nhận PHP 8.2 và các extension Dockerfile yêu cầu: bcmath, exif, gd, intl, mysqli, pcntl, pdo_mysql, zip.
- [ ] Xác nhận Chromium nếu module dùng Browsershot.
- [ ] Xác nhận process manager cho Apache/web.
- [ ] Nếu async queue được triển khai, xác nhận process manager cho queue worker.
- [ ] Nếu scheduled task được triển khai, xác nhận scheduler process và cơ chế tránh duplicate.
- [ ] Xác nhận persistent storage cho `storage` và uploaded files.

Topology Production hiện chưa được cấu hình đầy đủ trong repository; Hetzner/Nginx/PHP-FPM là thông tin trong tài liệu hiện có và cần xác nhận lại trước release.

## 3. Database và Redis

> **UNVERIFIED – REQUIRES INFRASTRUCTURE CONFIRMATION.** Các lệnh Artisan và Composer trong checklist Production là bước logic, không phải lệnh triển khai đã được xác nhận. Phải chạy qua release directory/container/service runner được team hạ tầng phê duyệt; không giả định Docker Compose.

- [ ] MySQL version/engine/collation tương thích MySQL 8.0 và migrations.
- [ ] Database user có quyền tối thiểu cần thiết.
- [ ] Backup full và restore test thành công trên database tạm.
- [ ] Có binlog/PITR nếu yêu cầu RPO thấp.
- [ ] `php artisan migrate:status` đã được kiểm tra.
- [ ] Migrations đã rehearsal trên Dev với dữ liệu tương tự.
- [ ] Xác nhận Redis có dùng hay không; hiện Compose chưa chạy Redis.
- [ ] Nếu dùng Redis, xác nhận auth/TLS/persistence/monitoring.

## 4. Environment và secret

- [ ] Tạo `.env` Production từ secret manager, không copy `.env` Local/Dev.
- [ ] `APP_ENV=production`.
- [ ] `APP_DEBUG=false`.
- [ ] APP key, JWT secret, DB credentials và cloud credentials là secret riêng.
- [ ] `APP_URL` đúng HTTPS domain.
- [ ] Locale/timezone được quyết định rõ; app hiện dùng locale `vi` và timezone `UTC`.
- [ ] Cache/session/queue/filesystem backend được xác nhận.
- [ ] Chạy `php artisan config:clear`, sau đó cache config theo release procedure.

## 5. Code, dependency và frontend

- [ ] Checkout đúng commit đã pass Dev.
- [ ] `composer.lock` khớp commit.
- [ ] `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`.
- [ ] Build frontend từ Node 20 tương thích.
- [ ] Kiểm tra `public/build/manifest.json`.
- [ ] Không chạy Composer/npm update trong lúc release.
- [ ] Artifact/image có provenance và checksum/release SHA.

## 6. Migration và deployment order

- [ ] Backup trước migration.
- [ ] Nếu Production có async worker, drain worker cũ nếu migration/code không backward-compatible.
- [ ] Chạy migration trước khi bật code yêu cầu schema mới.
- [ ] Deploy web artifact.
- [ ] Clear/cache config, route và view phù hợp.
- [ ] Nếu async queue được triển khai, restart worker sau deploy.
- [ ] Nếu scheduled task/process đã được xác nhận, bật đúng một scheduler instance.
- [ ] Kiểm tra health trước khi nhận traffic đầy đủ.

## 7. Admin, seed và dữ liệu ban đầu

- [ ] Có kế hoạch tạo admin bằng command/flow được review.
- [ ] Không chạy demo seeder trên Production.
- [ ] Nếu cần initial data, dùng seeder idempotent, allowlist rõ ràng và approval.
- [ ] Không dùng tài khoản mẫu hoặc password trong repository.
- [ ] Xác nhận tenant/business isolation sau khởi tạo.

## 8. Logging, monitoring và security

- [ ] Error reporting đã cấu hình và không lộ secret/PII.
- [ ] Log rotation và retention đã xác nhận.
- [ ] Theo dõi 5xx, latency, DB connection, lock/deadlock, queue failure.
- [ ] Theo dõi disk, memory, CPU và storage.
- [ ] TLS, CORS, cookie/session và security headers đã review.
- [ ] Public debug route/debug mode không tồn tại.

## 9. Smoke test sau release

- [ ] Health endpoint trả kết quả hợp lệ.
- [ ] Login/logout và JWT flow.
- [ ] Tenant/business context không truy cập chéo.
- [ ] Tạo/đọc một record nghiệp vụ không phá dữ liệu.
- [ ] Một flow migration-sensitive.
- [ ] Upload/storage nếu module sử dụng.
- [ ] Queue job nếu async queue đã bật.
- [ ] Kiểm tra database invariant và log.

## 10. Monitoring window và sign-off

- [ ] Theo dõi liên tục trong cửa sổ release đã chốt.
- [ ] So sánh error/latency/queue với baseline Dev.
- [ ] Không có migration, job hoặc scheduler failure chưa xử lý.
- [ ] Approver ký release thành công hoặc kích hoạt recovery runbook.
- [ ] Lưu release SHA, migration batch, backup ID và smoke-test evidence.
