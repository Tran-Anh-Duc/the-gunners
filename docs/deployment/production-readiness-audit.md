# Production Readiness Audit – The Gunners

Ngày audit: 2026-12-28  
Phạm vi: cấu hình Docker Production, Laravel runtime, frontend image, CI/CD và tài liệu vận hành.  
Phương pháp: review tĩnh source/configuration; đối chiếu với build/test evidence đã có trong workspace. Không chạy migration, không tạo `.env.production`, không truy cập Production.

## 1. Executive Summary

**Kết luận: NOT PRODUCTION READY**

Các image Production đã build thành công trước đó; frontend type-check/build, frontend tests, AuthFlow, regression tests và MySQL concurrency tests cũng đã có evidence PASS. Tuy nhiên chưa thể triển khai production vì:

1. `docker-compose.production.yml` dùng `${QUEUE_CONNECTION:?…}` và các biến nội suy khác trong khi `env_file` không cung cấp biến cho bước Compose interpolation; deployment có thể fail trước khi container start hoặc lấy nhầm giá trị từ shell.
2. DB, Redis, TLS/reverse proxy, persistent storage, backup/restore, monitoring và process-manager Production là hạ tầng bên ngoài nhưng chưa có evidence xác nhận.
3. Scheduler chưa có lock/leader mechanism trong Compose; nếu scale nhiều instance có nguy cơ chạy task trùng.
4. Apache/Nginx chưa có security headers hoặc hardening đầy đủ; Apache còn bật directory indexing.
5. CI chưa build/validate production images và production Compose; test suite chính bị ép SQLite nên chưa phải quality gate đầy đủ cho MySQL production.

## 2. Audit Checklist

| Hạng mục | Trạng thái | Bằng chứng | Rủi ro | Hành động |
|---|---|---|---|---|
| Compose dùng `.env.production` | PASS (static remediation) | `docker-compose.production.yml:6-14,29-37,47-55`; `docker/production-entrypoint.sh:6-25`; `docs/deployment/production-remediation-report.md` | Chưa có staging dry-run với env file thật | Chạy `docker compose config` và smoke test bằng environment staging thật |
| App healthcheck | PASS | `docker-compose.production.yml:18-23`, `/up` khai báo trong `bootstrap/app.php:11-16` | Chỉ chứng minh HTTP process sống, chưa chứng minh DB/Redis hoạt động | Bổ sung smoke/health verification phụ thuộc topology nếu health contract yêu cầu |
| Worker dependency | PASS WITH OPEN QUESTIONS | `docker-compose.production.yml:37-41` | Worker chỉ start sau app healthy; không kiểm tra Redis/DB external readiness | Xác nhận DNS, auth, TLS và connectivity trong staging |
| Scheduler dependency | NEED VERIFY | `docker-compose.production.yml:43-59` | Không có distributed lock/leader election; scale scheduler có thể duplicate | Chỉ chạy một scheduler hoặc chứng minh `onOneServer`/lock cho từng task trước khi scale |
| Public ports/network | NEED VERIFY | Chỉ frontend publish `8080`; app dùng `expose` tại `docker-compose.production.yml:15-16,70-71` | TLS/firewall/reverse proxy bên ngoài chưa được xác nhận | Xác nhận ingress chỉ public frontend/reverse proxy, app/DB/Redis private |
| Restart policy | PASS | `restart: unless-stopped` ở app/worker/scheduler/frontend | Không thay thế health-based rollout hoặc alerting | Kết hợp process monitoring và rollout policy |
| Queue timeout/retry | PASS WITH OPEN QUESTIONS | Worker `--timeout=120`, retry mặc định `180` tại `docker-compose.production.yml:35-37,52-55`; `config/queue.php:30-72` | Chỉ đúng nếu backend queue và process-manager grace period tương thích | Xác nhận `retry_after > timeout` và stop grace period trên staging/production |
| Backend PHP extensions | PASS | `docker/Dockerfile.production:6-24`; extensions gồm `bcmath, exif, gd, intl, mysqli, pcntl, pdo_mysql, zip` | Browsershot runtime chưa được xác nhận | Kiểm tra module sử dụng Browsershot và Chromium/Node requirement trước bật |
| Composer production install | PASS | `docker/Dockerfile.production:34-39` dùng `composer install --no-dev` | Build phụ thuộc cache cleanup và environment runtime | Giữ lockfile immutable, kiểm tra image provenance |
| Secret injection | PASS WITH OPEN QUESTIONS | Entrypoint yêu cầu `APP_KEY`, `JWT_SECRET` tại `docker/production-entrypoint.sh:6-7`; docs yêu cầu secret ngoài Git | Chỉ kiểm tra non-empty, chưa kiểm tra secret manager/rotation/stability | Xác nhận secret manager, rotation plan và không đổi APP_KEY tùy tiện |
| Image không chứa secret/git | PASS (static) | `.dockerignore:1-10` loại `.git`, `.env`, `vendor`, logs/cache | `COPY . .` vẫn đưa tests/docs/source không cần thiết vào image | Tối giản build context/image sau khi có policy artifact |
| Apache DocumentRoot | PASS | `docker/apache/000-default.conf:3-9` trỏ `/var/www/html/public` | `Options Indexes` và `AllowOverride All` làm tăng attack surface | Tắt directory listing, review `.htaccess` và hardening Apache |
| Runtime permissions | PASS WITH OPEN QUESTIONS | Entrypoint chown/chmod `docker/production-entrypoint.sh:9-11`; Apache image mặc định chạy worker www-data | Entrypoint cần root để chown; không có explicit user/process policy | Xác nhận effective UID, writable paths và read-only filesystem policy |
| Storage symlink | NEED FIX | `docker/production-entrypoint.sh:13-14` nuốt lỗi bằng `|| true` | Upload/storage lỗi có thể bị che giấu trong khi container vẫn healthy | Log/raise lỗi hoặc healthcheck storage theo policy |
| Frontend build | PASS | `frontend/Dockerfile.production:1-11`; build chạy `npm ci` và `npm run build` | Build-time `VITE_API_URL` không được runtime override | Chốt API URL theo topology và kiểm tra smoke qua ingress |
| Frontend runtime image | PASS | `frontend/Dockerfile.production:13-18` chỉ copy `dist` vào Nginx | Nginx config chưa harden headers/cache | Bổ sung security headers/cache policy được review |
| Frontend `/api` proxy | PASS WITH OPEN QUESTIONS | `frontend/nginx.production.conf:8-15` proxy tới `app:80/api/` | Chỉ đúng trong cùng Docker network; không chứng minh ingress/TLS thực tế | Smoke test từ frontend container trong staging |
| SPA fallback | PASS | `frontend/nginx.production.conf:17-19` | Không có evidence browser navigation thực tế | Smoke test deep-link routes |
| Laravel debug/logging | PASS WITH OPEN QUESTIONS | `config/app.php:30-33`; Compose set `APP_DEBUG=false`, `LOG_LEVEL=warning` | Logging vẫn ghi file local; rotation/centralization chưa xác nhận | Cấu hình stderr/collector, retention và alerting |
| JWT/auth | PASS WITH OPEN QUESTIONS | `JwtHelper.php:20-28` dùng `JWT_SECRET`, TTL mặc định 7200; routes dùng `jwt` | TTL/rotation/revocation policy chưa được chốt; middleware trả raw exception message ở một số lỗi | Chốt TTL, rotation và production error contract |
| Queue/cache/session defaults | NEED VERIFY (static remediation) | `docker-compose.production.yml:8-14,31-37,49-55`; `docs/deployment/production-operations.md`; `docs/deployment/production-remediation-report.md` | Đã chốt Redis trên cấu hình, nhưng chưa xác minh Redis endpoint, auth, TLS, persistence và runtime connectivity | Chạy staging smoke test cho queue, cache, session và JWT blacklist |
| DB SSL | NEED VERIFY | `config/database.php:57-61` chỉ dùng `MYSQL_ATTR_SSL_CA` khi env có giá trị | Kết nối DB production có thể không mã hóa nếu hạ tầng yêu cầu TLS nhưng env bỏ trống | Xác nhận DB TLS policy và CA secret mount |
| Health endpoint | PASS (static) | `bootstrap/app.php:11-16` cấu hình `/up` | `/up` không chứng minh dependencies | Bổ sung dependency smoke riêng, không làm liveness phụ thuộc DB nếu không được thiết kế |
| API middleware | PASS WITH OPEN QUESTIONS | `routes/api.php`, `bootstrap/app.php:17-29`; JWT và permission aliases được khai báo | Runtime tenant/permission chưa được kiểm thử production topology | Chạy staging smoke test tenant A/B và unauthorized flows |
| CI PHP/Node versions | PASS | `.github/workflows/ci.yml:33-38,81-85` PHP 8.2, Node 22 | Docs còn đề cập Node 20 ở một số nơi | Đồng bộ release support matrix và Docker/CI version policy |
| CI migration safety | PASS (CI scope) | `.github/workflows/ci.yml:60-71` migration chạy trên service MySQL ephemeral | Không phải production safety evidence | Giữ service isolated; không reuse production credentials |
| CI quality gate | NEED FIX | `.github/workflows/ci.yml:40-58,87-97` có test/Pint/frontend checks nhưng không build production images/Compose | Production Docker regressions có thể lọt CI | Thêm image build/config validation và artifact/security checks |
| Backup/restore/rollback docs | NEED VERIFY | `docs/deployment/production-operations.md`, `rollback-and-recovery.md`, `first-production-release.md` mô tả quy trình | Chưa có backup ID, restore drill, RPO/RTO hoặc runner evidence | Hoàn tất staging restore drill và release record |
| TLS/monitoring/ingress | BLOCKED | Docs ghi hạ tầng bên ngoài; không có config/evidence trong repo | Không thể chứng minh HTTPS, firewall, DNS, alerting, rate limiting | Cần thông tin và bằng chứng từ operator/staging |

## 3. Findings

### F-01 — HIGH — Compose interpolation không lấy giá trị từ `env_file`

- **Vị trí:** `docker-compose.production.yml:6-12,29-36,47-54`.
- **Remediation:** Đã loại required interpolation của `QUEUE_CONNECTION` khỏi service environment; queue/cache/session defaults được khai báo tường minh và entrypoint fail-fast khi thiếu biến bắt buộc. Evidence: `docker-compose.production.yml`, `docker/production-entrypoint.sh`, `docs/deployment/production-remediation-report.md`.
- **Trạng thái:** Remediated ở mức static configuration; chưa có staging dry-run với `.env.production` thật.
- **Mô tả:** Service có `env_file: .env.production`, nhưng các biểu thức `${QUEUE_CONNECTION:?…}`, `${DB_QUEUE_RETRY_AFTER:-180}` và `${VITE_API_URL:-/api}` được Compose nội suy trước khi tạo service. `env_file` không phải nguồn cho interpolation ở bước này. Vì vậy chỉ đặt `QUEUE_CONNECTION` trong `.env.production` có thể vẫn làm `docker compose config/up` fail nếu shell/project environment không có biến đó.
- **Tác động:** Deployment fail trước khi container start hoặc dùng giá trị shell khác với secret file; worker/app có thể không dùng cùng queue backend.
- **Khắc phục đề xuất:** Chọn một nguồn interpolation được kiểm soát (approved deployment env file/wrapper), hoặc bỏ required interpolation khỏi Compose và validate đầy đủ tại release runner/entrypoint. Không dùng credential production trong repository.
- **Điều kiện xác nhận:** `docker compose config` và deployment dry-run pass bằng environment staging thật; app và worker log cùng queue/database target.

### F-02 — HIGH — DB/Redis/TLS/network production chưa có bằng chứng runtime

- **Vị trí:** `docker-compose.production.yml:1-72`; `docs/deployment/production-operations.md:3-13`; `docs/deployment/first-production-release.md:24-50`.
- **Mô tả:** Compose không khai báo DB hoặc Redis; đây là external infrastructure theo tài liệu. Không có endpoint, TLS, firewall, secret manager, persistent storage, monitoring hoặc operator evidence trong repository.
- **Tác động:** Không thể chứng minh app/worker kết nối đúng private DB/Redis, queue retry hoạt động, hoặc traffic được bảo vệ bằng TLS.
- **Khắc phục đề xuất:** Xác nhận topology staging/production, DNS/network rules, DB/Redis TLS/auth, backup provider, persistent storage, ingress và process manager bằng release evidence.
- **Điều kiện xác nhận:** Có staging smoke test login, tenant scope, read/write, queue connectivity, health, TLS và restore drill.

### F-03 — HIGH — Scheduler có nguy cơ chạy trùng khi scale

- **Vị trí:** `docker-compose.production.yml:43-59`.
- **Mô tả:** Service chạy `php artisan schedule:work` nhưng không có replica constraint, leader election hoặc distributed lock trong topology. `routes/console.php` hiện chỉ có command `inspire`, chưa có scheduled task; đây là rủi ro thiết kế khi task được thêm hoặc scheduler scale.
- **Tác động:** Scheduled jobs có thể chạy nhiều lần, gây duplicate side effects hoặc tăng tải.
- **Khắc phục đề xuất:** Chỉ chạy một scheduler process mỗi environment hoặc yêu cầu từng scheduled task dùng lock/idempotency phù hợp (`onOneServer`, `withoutOverlapping` khi semantics cho phép). Chốt process manager/replica policy.
- **Điều kiện xác nhận:** Có test/staging evidence với nhiều instance hoặc policy rõ ràng chứng minh chỉ một execution path.

### F-04 — MEDIUM — Apache directory listing và hardening chưa phù hợp production

- **Vị trí:** `docker/apache/000-default.conf:5-9`.
- **Mô tả:** `Options Indexes` bật directory listing; Nginx frontend cũng chưa khai báo security headers (`frontend/nginx.production.conf:1-20`).
- **Tác động:** Có thể lộ file public nếu thư mục không có index; thiếu CSP/HSTS/clickjacking/referrer hardening tại edge.
- **Khắc phục đề xuất:** Tắt `Indexes`, review `AllowOverride`, bổ sung headers ở ingress/Nginx theo domain/CSP policy đã duyệt. HSTS chỉ bật sau khi HTTPS ổn định.
- **Điều kiện xác nhận:** Security scan/staging response headers và directory access test đạt, không phá asset/API.

### F-05 — MEDIUM — Entrypoint nuốt lỗi storage

- **Vị trí:** `docker/production-entrypoint.sh:13-14`.
- **Mô tả:** `php artisan storage:link` thất bại bị bỏ qua bằng `|| true`.
- **Tác động:** Container có thể báo healthy dù public storage/upload không hoạt động; lỗi chỉ xuất hiện khi người dùng truy cập file.
- **Khắc phục đề xuất:** Ghi log lỗi và fail startup nếu symlink là invariant bắt buộc, hoặc kiểm tra storage riêng trong readiness/smoke test nếu storage optional.
- **Điều kiện xác nhận:** Startup với storage lỗi cho kết quả được định nghĩa; upload/read smoke test pass.

### F-06 — MEDIUM — Queue/cache/session backend chưa được chốt explicit

- **Vị trí:** `config/queue.php:16`, `config/cache.php:18`, `config/session.php:18`; `docker-compose.production.yml:8-14,31-37,49-55`; `docs/deployment/production-operations.md`.
- **Remediation:** Đã chốt Redis cho queue, cache và session; đã khai báo `REDIS_CLIENT=phpredis`, retry `180` giây và các Redis database/prefix placeholders trong tài liệu. Evidence build/runtime được ghi tại `docs/deployment/production-remediation-report.md`.
- **Trạng thái:** PARTIAL — cấu hình tĩnh đã được remediation, nhưng chưa đủ evidence để đánh dấu DONE vì chưa có Redis staging/runtime connectivity, auth, TLS, persistence và capacity verification.
- **Mô tả:** Trước remediation, tài liệu production chưa chốt rõ `CACHE_STORE`, `SESSION_DRIVER`, `REDIS_*` đầy đủ; Laravel default cache/session lần lượt là `database`, còn queue lấy `QUEUE_CONNECTION`. Cấu hình hiện tại đã chốt Redis, nhưng runtime Redis chưa được kiểm chứng.
- **Tác động:** JWT blacklist/cache, session web và queue có thể dùng backend khác dự kiến; database cache/session cần schema và capacity phù hợp.
- **Khắc phục đề xuất:** Giữ cấu hình Redis đã chốt; verify secret/TLS/timeout, endpoint, persistence/capacity và Redis connectivity trong staging.
- **Điều kiện xác nhận:** `php artisan about`/config inspection trong staging và smoke test blacklist, session, queue pass.

### F-07 — MEDIUM — Production image chứa nhiều thành phần không cần thiết và chưa chứng minh Browsershot runtime

- **Vị trí:** `docker/Dockerfile.production:6-24,30`; `composer.json` có `spatie/browsershot`; `PUPPETEER_SKIP_DOWNLOAD=true` tại dòng 3-4.
- **Mô tả:** Image cài `default-mysql-client`, nhiều `*-dev`, `sqlite` development libraries, `unzip/zip`; `COPY . .` đưa tests/docs/source phụ vào image. Đồng thời image không cài Node/Chromium, trong khi package Browsershot tồn tại; hiện chưa tìm thấy usage runtime trong `app/`, nhưng capability chưa được xác nhận.
- **Tác động:** Image lớn hơn cần thiết và nếu feature Browsershot được bật sẽ fail runtime.
- **Khắc phục đề xuất:** Xác định feature usage; tách build/runtime dependencies, giảm context/image contents và kiểm tra Chromium/Node theo module thực tế.
- **Điều kiện xác nhận:** SBOM/image scan đạt, runtime smoke test các endpoint export/PDF (nếu có) pass.

### F-08 — MEDIUM — CI chưa phải production deployment quality gate

- **Vị trí:** `.github/workflows/ci.yml:11-97`.
- **Mô tả:** CI chạy PHP tests/Pint, MySQL concurrency và frontend checks; chưa build `docker/Dockerfile.production`, `frontend/Dockerfile.production`, chưa validate `docker-compose.production.yml`, chưa có image vulnerability/provenance check.
- **Tác động:** Production image/config regression có thể chỉ phát hiện khi release.
- **Khắc phục đề xuất:** Bổ sung build không publish, Compose config validation bằng non-secret placeholders trong CI, lockfile checks và image scan; không chạy migration trên external/production DB.
- **Điều kiện xác nhận:** Pull request bắt buộc pass các job image/config và artifact digest được ghi nhận.

### F-09 — LOW — Environment/timezone và error/log output cần chốt vận hành

- **Vị trí:** `config/app.php:42-75`, `config/logging.php:58-73`, `docs/deployment/first-production-release.md:41-49`.
- **Mô tả:** App timezone mặc định `UTC`, log mặc định file `storage/logs/laravel.log`; production docs chưa có evidence timezone business, log shipping/rotation và retention thực tế.
- **Tác động:** Khó đối chiếu thời gian nghiệp vụ và có nguy cơ đầy disk/mất log khi container thay thế.
- **Khắc phục đề xuất:** Chốt timezone policy, emit log tới collector hoặc persistent log volume, retention/alerting.
- **Điều kiện xác nhận:** Operator sign-off và staging log/clock verification.

## 4. Những cấu hình đã đúng

- Backend image dùng `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader` và không tự copy `.env` (`docker/Dockerfile.production:30-39`, `.dockerignore:1-10`).
- Entrypoint bắt buộc `APP_KEY` và `JWT_SECRET` không rỗng, phù hợp nguyên tắc secret ngoài image (`docker/production-entrypoint.sh:6-7`).
- Apache DocumentRoot trỏ vào `public/`, không expose root project trực tiếp (`docker/apache/000-default.conf:3-9`).
- Frontend dùng multi-stage build; runtime chỉ là Nginx và chỉ nhận `/app/dist` (`frontend/Dockerfile.production:1-18`).
- SPA fallback và proxy `/api/` được khai báo nhất quán với `VITE_API_URL=/api` (`frontend/nginx.production.conf:8-19`, `frontend/Dockerfile.production:9-11`).
- App không publish port trực tiếp trong production Compose; chỉ frontend publish port (`docker-compose.production.yml:15-16,61-72`).
- Worker chỉ start sau app health; timeout 120 giây và retry mặc định 180 giây có margin (`docker-compose.production.yml:37-40`; `config/queue.php:30-72`).
- `APP_DEBUG=false` và log level warning được đặt ở Compose (`docker-compose.production.yml:8-14,31-36,49-54`).
- JWT dùng một helper/HS256, secret từ environment và TTL có cấu hình (`app/Helpers/JwtHelper.php:20-28,55-70`).
- API routes có JWT và permission middleware; `/up` được đăng ký bằng Laravel health routing (`routes/api.php`, `bootstrap/app.php:11-29`).
- CI có MySQL 8 service riêng, healthcheck, PHP syntax, Pint, backend tests, MySQL concurrency và frontend type/test/build (`.github/workflows/ci.yml:12-97`).
- Các build/test evidence đã có trong workspace: backend production image PASS sau khi loại stale Laravel cache; frontend production image/type-check/build PASS; frontend tests 4 PASS; AuthFlow 5 tests/33 assertions PASS; Phase 2 regression 70 tests/320 assertions PASS; MySQL concurrency 3 tests/37 assertions PASS. Đây là evidence build/test, không phải production runtime proof.

## 5. Những kiểm tra chưa thực hiện được

| Kiểm tra | Trạng thái | Lý do |
|---|---|---|
| `docker compose -f docker-compose.production.yml config` với env file production | BLOCKED | Không tạo `.env.production` giả theo yêu cầu; repository không có file production |
| Kết nối DB/Redis production hoặc staging | BLOCKED | Không có endpoint/credential/topology được cấp; không được chạy trên Production |
| TLS, DNS, firewall, reverse proxy, public exposure | NEED VERIFY | Không có hạ tầng runtime trong repository |
| Backup restore drill, RPO/RTO, PITR | NEED VERIFY | Cần operator/managed database evidence |
| Scheduler multi-instance behavior | NEED VERIFY | Hiện chưa có scheduled task và chưa có production scheduler topology |
| Runtime UID, storage persistence và upload behavior | NEED VERIFY | Chỉ review Dockerfile/entrypoint tĩnh |
| Health dependency semantics | NEED VERIFY | `/up` đã cấu hình nhưng chưa smoke test DB/Redis/storage |
| Vulnerability/SBOM/image scan | NOT RUN | Chưa có scanner/tooling/evidence trong repository |
| Full production-like rollout/rollback | BLOCKED | Chưa có staging/release runner/artifact registry và không được thao tác Production |

## 6. Production Go-live Checklist

### Bắt buộc trước Production

- [ ] Sửa/chuẩn hóa Compose interpolation; chạy `docker compose config` bằng environment staging thật.
- [ ] Chốt DB/Redis private endpoints, TLS/CA, firewall, credentials và secret manager.
- [ ] Xác nhận `APP_KEY` ổn định, `JWT_SECRET` stable/rotation policy và `JWT_TTL`.
- [ ] Chốt `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION`, Redis/database tables và retry/timeout.
- [ ] Tắt Apache directory listing; chốt security headers tại Nginx/ingress.
- [ ] Xác nhận TLS certificate, HTTP→HTTPS redirect, domain/DNS và public port exposure.
- [ ] Có backup gần nhất, checksum, restore drill và RPO/RTO được phê duyệt.
- [ ] Xác nhận persistent storage cho uploads/logs hoặc chuyển sang object/log service.
- [ ] Chọn đúng một scheduler instance hoặc chứng minh distributed locking/idempotency.
- [ ] Build image từ immutable commit, lưu digest/provenance và scan image/SBOM.
- [ ] Chạy staging smoke test: health, login/logout, tenant A/B, read/write, upload, queue, blacklist và rollback.

### Nên hoàn thành trước Production

- [ ] CI build production images và validate Compose không dùng secret thật.
- [ ] Centralized logging, rotation, alerting 5xx/latency/DB locks/queue failures/disk.
- [ ] Chốt timezone business và log retention.
- [ ] Xác nhận Browsershot/Chromium runtime nếu module có dùng.
- [ ] Xác nhận graceful shutdown/grace period cho worker và rolling deployment.

### Có thể lập kế hoạch sau khi baseline ổn định

- [ ] Giảm package/build context không cần thiết trong production image.
- [ ] Tối ưu frontend chunk size và cache policy.
- [ ] Hoàn thiện automated security/dependency scanning nếu chưa đưa vào CI.

## 7. Thứ tự xử lý

### 1. Critical/High – bắt buộc xử lý trước Production

1. F-01: Compose interpolation và environment loading.
2. F-02: Xác nhận DB/Redis/TLS/network/secret manager/backup topology.
3. F-03: Scheduler single-instance hoặc distributed lock policy.

### 2. Medium – nên xử lý trước Production

1. F-04: Apache/Nginx hardening.
2. F-05: Không nuốt lỗi storage.
3. F-06: Explicit queue/cache/session backend.
4. F-07: Image minimization và Browsershot runtime verification.
5. F-08: CI production image/config quality gates.

### 3. Low – có thể lên kế hoạch sau

1. F-09: Timezone, centralized log và retention nếu chưa phải release blocker theo operator policy.

## 8. Kết luận cuối

**Hiện tại chưa thể triển khai Production.** Các blocker chính là environment interpolation của Compose và việc chưa có bằng chứng hạ tầng/runtime cho DB, Redis, TLS, backup, storage, monitoring và scheduler topology. Đây là các điều kiện vận hành thực tế, không thể kết luận bằng việc image build hoặc PHPUnit pass.

Các phần đã được xác minh bằng kiểm tra tĩnh/build/test gồm Dockerfile backend/frontend, PHP/Node build, frontend tests, backend regression, MySQL concurrency, route/middleware mapping và health route registration. Các phần mới chỉ review tĩnh hoặc chưa thể kiểm tra gồm Compose với `.env.production` thật, DB/Redis connectivity, TLS/ingress, runtime permissions, backup/restore, multi-instance scheduler, image scan và production rollback.

Không có thay đổi business rule nào được đề xuất trong audit này. Báo cáo này không thay thế staging sign-off, release approval hoặc production smoke/rollback evidence.
