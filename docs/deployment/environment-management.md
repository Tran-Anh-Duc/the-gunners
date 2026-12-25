# Quản lý môi trường

## 1. Mô hình Local -> Dev -> Production

### Local

Local là nơi developer sửa code, chạy test và kiểm tra migration trên database riêng. Cấu hình mặc định trong repository dùng Docker Compose với:

- PHP 8.2 Apache.
- Node 20 ở build stage.
- MySQL 8.0.
- Laravel 12.34.0 theo `composer.lock`.
- `APP_ENV=local`, debug bật cho local.

Local không được trỏ nhầm vào Production. Khi cần dùng database Dev/Aiven, phải dùng `.env` riêng và đọc lại `DB_HOST`, `DB_DATABASE` trước khi chạy Artisan.

### Dev

Dev là môi trường tích hợp và rehearsal. Tài liệu hiện tại của dự án mô tả Dev dùng database Aiven dùng chung, được bật qua:

```bash
docker compose -f docker-compose.yml -f docker-compose.aiven.yml up --build -d
```

Dev phải triển khai một commit cụ thể, không chạy code chưa được review. Database dùng chung không được reset tùy tiện.

### Production

Production là môi trường live. Tài liệu hiện tại mô tả app và MySQL chạy trên Hetzner, nhưng các thông tin sau vẫn cần xác nhận trước release đầu tiên:

- topology web/worker/scheduler;
- cách cấp release artifact;
- backup provider và retention;
- monitoring/error reporting;
- persistent storage/object storage;
- TLS, firewall và domain;
- quy trình cấp quyền vận hành.

## 2. Đồng bộ bắt buộc

Phải đồng bộ giữa Local, Dev và Production:

- source code và commit/release;
- `composer.lock` và PHP dependency versions;
- migration files và thứ tự migration;
- PHP major/minor version và extensions cần thiết;
- Node/build tool versions;
- database engine/version và các tính năng SQL được sử dụng;
- queue, cache, scheduler và storage requirements;
- Dockerfile/build procedure;
- health check và smoke test.

Không đồng bộ:

- production database records;
- production secrets, JWT secret, APP key, passwords, API keys;
- user credentials hoặc dữ liệu cá nhân nhạy cảm;
- log và file upload Production nếu chưa được khử nhạy cảm.

## 3. Git và release

Repository hiện có các nhánh `dev` và `master`; chưa có CI/CD hoặc release-tag convention được xác nhận trong repository.

Quy ước áp dụng:

1. Feature branch được merge vào `dev`.
2. Dev deploy từ commit đã merge và ghi lại SHA.
3. Sau khi Dev smoke test đạt, promote đúng SHA đó sang `master`/Production.
4. Không rebuild dependency theo phiên bản mới giữa Dev và Production.
5. Release note phải ghi commit SHA, migration mới, worker/scheduler thay đổi và rollback plan.

Việc ép branch protection, tag format và CI provider là `TODO: Requires confirmation`.

## 4. PHP, Laravel và Composer

- Laravel framework hiện tại: 12.34.0 theo `composer.lock`.
- PHP runtime trong Dockerfile: 8.2.
- Cài dependency bằng `composer install`, không dùng `composer update` trong deployment.
- Luôn commit và review `composer.lock`.
- Production dùng:

```bash
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
```

- Dev/local có thể dùng:

```bash
docker compose exec app composer install --prefer-dist --no-interaction
```

Nếu thay đổi PHP extension hoặc Dockerfile, phải rebuild image; mount source không thay thế image rebuild.

## 5. Node và frontend

Dockerfile root dùng Node 20 ở build stage cho Laravel Blade/Vite assets. Vue frontend độc lập nằm tại `frontend/`, yêu cầu Node `^20.19.0 || >=22.12.0`, và dùng Vite 7, Vue 3, TypeScript, Pinia, Vue Router và Element Plus.

Frontend có lockfile riêng tại `frontend/package-lock.json`. Release phải dùng:

```bash
cd frontend
npm ci
npm run type-check
npm run build
```

Không commit `frontend/node_modules`, `frontend/dist` hoặc các file `.env` local. Khi thay đổi `frontend/package.json`, `frontend/package-lock.json` hoặc `frontend/vite.config.ts`, phải chạy lại frontend validation. Dockerfile root hiện chưa bake Vue `frontend/dist` vào image; production topology cần được xác nhận trước khi triển khai.

## 6. Database, cache, queue và Redis

- Database chính trong Compose: MySQL 8.0.
- PHPUnit ép `DB_CONNECTION=sqlite` và `DB_DATABASE=:memory:`.
- Compose hiện đặt `QUEUE_CONNECTION=sync`; không có Redis service trong `docker-compose.yml`.
- Redis chỉ xuất hiện trong config/example, chưa được xác nhận là service đang vận hành.
- Cache Compose dùng file; Redis cache chưa được bật.

Không được ghi tài liệu hoặc code rằng Production đã dùng Redis/async queue nếu hạ tầng chưa xác nhận. Khi chuyển queue sang database/Redis, phải bổ sung migration/table, worker, retry/timeout, monitoring và rehearsal trên Dev.

### Giới hạn kiểm thử SQLite

`phpunit.xml` ép PHPUnit dùng SQLite in-memory, trong khi database ứng dụng/Compose là MySQL 8.0. PHPUnit/unit/regression test chạy trên SQLite không chứng minh được:

- row locking và lock order của MySQL;
- deadlock và lock wait behavior;
- concurrent upsert khi hai transaction cùng tạo stock row;
- transaction isolation của MySQL;
- DDL/migration và index/constraint behavior riêng của MySQL;
- correctness khi nhiều queue worker xử lý đồng thời.

Vì vậy:

- SQLite tests dùng để kiểm tra logic và regression cơ bản.
- MySQL integration tests phải chạy trên MySQL tương thích version đích cho thay đổi liên quan transaction, locking, unique constraint hoặc MySQL-specific SQL.
- Real concurrency tests phải dùng independent database connections hoặc worker processes; test tuần tự trên SQLite không đủ làm bằng chứng trước Production.

Repository hiện chưa được coi là có đầy đủ MySQL integration/concurrency suite nếu chưa có bằng chứng riêng trong test/release record.

## 7. Environment variables và secrets

- Commit `.env.example`, không commit `.env`.
- Mỗi môi trường có secret riêng.
- `APP_DEBUG=false` bắt buộc ở Dev public và Production.
- `APP_KEY`, `JWT_SECRET`, database credentials, TLS CA và cloud credentials phải cấp qua secret manager hoặc cơ chế bảo mật của hạ tầng.
- Không đưa giá trị thật vào Markdown, issue, log hoặc Docker image.
- Sau khi đổi environment, chạy `php artisan config:clear` trước khi cache lại config.

## 8. Locale, timezone, storage

- Locale mặc định hiện tại là `vi`, fallback `en`.
- Application timezone hiện hardcode là `UTC`; không được giả định là `Asia/Ho_Chi_Minh`.
- Compose dùng filesystem local và volume `app_storage`.
- Production phải xác nhận persistent volume hoặc object storage cho uploads trước khi scale nhiều instance.
- `storage:link`, quyền `storage` và `bootstrap/cache` phải được kiểm tra sau deploy.
