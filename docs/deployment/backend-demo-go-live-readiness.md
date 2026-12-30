# Backend Go-live Readiness cho môi trường người dùng thật

## 1. Phạm vi và kết luận hiện tại

Tài liệu này áp dụng cho môi trường được gọi là “demo” nhưng có khoảng 100
người dùng thật. Vì có dữ liệu và người dùng thật, môi trường này phải được
vận hành như một production nhỏ, dù chưa yêu cầu đầy đủ HA hoặc autoscaling.

**Trạng thái hiện tại: CONDITIONALLY READY — chưa được mở cho người dùng thật
cho đến khi hoàn tất các kiểm tra runtime bắt buộc bên dưới.**

Các remediation backend đã có bằng chứng tĩnh/build:

- Backend production image build thành công.
- PHP Redis extension `6.4.0` có trong image.
- Queue, cache và session đã được chốt dùng Redis trong Compose.
- Entrypoint fail-fast khi thiếu secret hoặc biến môi trường quan trọng.
- `APP_ENV=production` và `APP_DEBUG=false` được kiểm tra khi container start.
- Không có migration, dữ liệu production hoặc secret production nào được tạo
  trong repository.

Các nội dung chưa thể coi là PASS chỉ bằng review source:

- DB/Redis connectivity, authentication, TLS, persistence và capacity.
- HTTPS, firewall, reverse proxy, DNS và public exposure.
- Backup/restore thực tế.
- Persistent storage và upload behavior.
- Logging, monitoring, alerting và rollback thực tế.

## 2. Các vấn đề Backend còn lại

| Mức độ | Vấn đề | Bằng chứng hiện tại | Cần làm |
|---|---|---|---|
| Bắt buộc | DB/Redis chưa có runtime evidence | `docker-compose.production.yml`; `production-readiness-audit.md` F-02/F-06 | Cấp endpoint private, credential, TLS policy và chạy smoke test trên môi trường deploy |
| Bắt buộc | Secret chưa được kiểm chứng qua secret manager | `docker/production-entrypoint.sh`; `production-operations.md` | Tạo secret ngoài Git; giữ ổn định `APP_KEY`, quản lý `JWT_SECRET`, phân quyền tối thiểu |
| Bắt buộc | HTTPS/network chưa được xác nhận | Hạ tầng ingress nằm ngoài repository | Chỉ public reverse proxy/frontend; giữ app, DB và Redis private |
| Bắt buộc | Backup/restore chưa có bằng chứng | `production-operations.md` | Tạo backup trước go-live và thực hiện ít nhất một restore drill |
| Bắt buộc | Storage có thể lỗi nhưng entrypoint đang nuốt lỗi | `docker/production-entrypoint.sh` dùng `storage:link ... || true` | Kiểm tra symlink và upload/read thực tế; nếu storage là invariant thì phải fail rõ khi lỗi |
| Bắt buộc | Scheduler duplicate risk nếu chạy nhiều instance | `docker-compose.production.yml`, service scheduler | Chỉ chạy một scheduler instance trong môi trường này |
| Nên xử lý | Apache directory listing/hardening | `docker/apache/000-default.conf` có `Options Indexes` | Tắt directory listing và kiểm tra không lộ file ngoài `public/` |
| Nên xử lý | Logging/monitoring chưa chứng minh | Audit F-02/F-09 | Thu thập log container, theo dõi 5xx, queue failure, DB/Redis health và disk |
| Nên xử lý | CI chưa build production image/Compose | `.github/workflows/ci.yml` | Bổ sung quality gate trước khi có release thường xuyên |
| Có thể trì hoãn | HA, autoscaling, multi-instance scheduler | Chưa có yêu cầu vận hành tương ứng | Đánh giá lại khi tải hoặc SLA tăng; không áp dụng multi-instance scheduler lúc này |

## 3. Kiến trúc tối thiểu đề xuất

Môi trường nên có các thành phần sau:

1. **Reverse proxy/HTTPS** của nhà cung cấp hoặc máy chủ riêng.
2. **Backend app container** từ immutable production image.
3. **Một queue worker**.
4. **Một scheduler** duy nhất.
5. **Managed MySQL** hoặc MySQL riêng có backup.
6. **Redis riêng/private** cho queue, cache và session.
7. **Persistent storage** cho file upload nếu ứng dụng sử dụng upload.
8. **Log/monitoring** có thể xem được khi app lỗi.

Không public trực tiếp port MySQL, Redis hoặc Apache app ra Internet. Chỉ
reverse proxy/frontend được public.

## 4. Việc cần chuẩn bị trước khi deploy

### 4.1. Chuẩn bị hạ tầng

- Chọn nhà cung cấp và tạo network/private network.
- Tạo MySQL database riêng cho môi trường này.
- Tạo Redis riêng, bật password hoặc cơ chế auth phù hợp.
- Xác định storage upload persistent; không dùng filesystem tạm nếu cần giữ
  file sau khi container restart.
- Cấu hình domain, DNS và HTTPS certificate.
- Cấu hình firewall/security group:
  - Public: chỉ HTTPS/HTTP redirect tại reverse proxy.
  - Private: app, MySQL và Redis.
- Cấu hình log retention và cảnh báo tối thiểu.

### 4.2. Tạo secret và environment

Tạo secret bằng secret manager hoặc cơ chế bảo mật của nhà cung cấp, không
commit vào Git và không đưa vào Docker image:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:<stable-random-key>
JWT_SECRET=<long-random-secret>

DB_CONNECTION=mysql
DB_HOST=<private-db-host>
DB_PORT=3306
DB_DATABASE=<database>
DB_USERNAME=<least-privilege-runtime-user>
DB_PASSWORD=<secret>

QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_STORE=default
SESSION_SECURE_COOKIE=true

REDIS_CLIENT=phpredis
REDIS_HOST=<private-redis-host>
REDIS_PORT=6379
REDIS_PASSWORD=<secret>
REDIS_DB=0
REDIS_CACHE_DB=1

VITE_API_URL=/api
```

`APP_KEY` phải ổn định trong toàn bộ vòng đời môi trường. Không tự sinh lại
`APP_KEY` khi container restart. Không dùng credential local/development.

### 4.3. Build và kiểm tra image

Build image từ release commit, không build từ workspace có file `.env` hoặc
secret:

```sh
docker build -f docker/Dockerfile.production -t <registry>/the-gunners-backend:<release> .
docker build -f frontend/Dockerfile.production -t <registry>/the-gunners-frontend:<release> frontend
```

Trước khi publish image, kiểm tra:

- Image không chứa `.env`, `.git` hoặc secret.
- PHP Redis extension có trong backend image.
- Frontend gọi đúng `/api`.
- Image tag là immutable, không chỉ dùng `latest`.

### 4.4. Validate Compose và khởi động

Chạy bằng environment thật của môi trường demo, không tạo file giả chứa
credential:

```sh
docker compose --env-file <secure-env-file> \
  -f docker-compose.production.yml config
```

Khởi động theo thứ tự:

1. Network, DB, Redis và storage.
2. Backend app.
3. Kiểm tra `/up`.
4. Queue worker.
5. Một scheduler duy nhất.
6. Frontend/reverse proxy.

Không chạy migration tự động trên mỗi container start. Migration chỉ được
thực hiện bởi người vận hành đã xác nhận backup và tương thích schema.

## 5. Smoke test bắt buộc sau deploy

Ghi lại thời gian, image tag, người thực hiện và kết quả từng bước:

- `GET /up` trả HTTP thành công.
- Đăng nhập bằng user hợp lệ.
- Token không hợp lệ bị từ chối.
- User chỉ truy cập được business/tenant được cấp quyền.
- Đọc một resource chính.
- Tạo một bản ghi demo được phép.
- Validation lỗi trả response đúng contract.
- Queue dispatch và worker xử lý thành công.
- Cache read/write thành công.
- Session giữ được sau request tiếp theo.
- JWT blacklist/revocation hoạt động nếu flow sử dụng.
- Upload file, đọc file và storage link hoạt động.
- Frontend gọi API qua HTTPS, không gọi DB/Redis trực tiếp.
- User không thể truy cập port DB/Redis từ Internet.

Nếu một smoke test bắt buộc thất bại, không mở môi trường cho người dùng
thật; quay về image/config trước đó hoặc dừng rollout theo runbook.

## 6. Backup, rollback và vận hành

Trước khi mở user:

- Tạo backup DB và ghi backup ID, timestamp, checksum.
- Thực hiện restore drill trên database riêng hoặc staging.
- Xác nhận rollback image không làm mất tương thích schema.
- Ghi rõ người có quyền rollback và kênh liên lạc khi có sự cố.
- Theo dõi tối thiểu:
  - HTTP 5xx và latency.
  - Container restart.
  - Queue failed jobs và queue lag.
  - MySQL connections/errors.
  - Redis memory/connections/errors.
  - Disk/storage usage.
  - Login và authorization failures.

Rollback ứng dụng không đồng nghĩa rollback database. Không dùng
`migrate:rollback` tùy tiện khi chưa có kế hoạch dữ liệu được phê duyệt.

## 7. Tiêu chí go-live

Chỉ đánh dấu **GO** khi tất cả điều kiện sau đạt:

- [ ] Secret đã nằm ngoài Git và được inject thành công.
- [ ] `APP_DEBUG=false`, HTTPS hoạt động.
- [ ] DB/Redis private và smoke test connectivity PASS.
- [ ] Backup và restore drill PASS.
- [ ] Storage/upload smoke test PASS.
- [ ] Một scheduler duy nhất đang chạy.
- [ ] Queue worker xử lý job PASS.
- [ ] Tenant isolation và authorization smoke test PASS.
- [ ] Có log, monitoring và người chịu trách nhiệm xử lý sự cố.
- [ ] Đã ghi image tag, environment, backup ID và kết quả smoke test.

Nếu chưa đạt, trạng thái là **NO-GO** hoặc **BLOCKED**, không gọi là
production-ready chỉ vì image build thành công.

## 8. Các hạng mục có thể làm sau

Sau khi baseline ổn định, có thể triển khai theo ưu tiên:

1. Tắt `Options Indexes`, bổ sung security headers và hardening Apache/Nginx.
2. Thêm CI build production images, Compose validation và image scan.
3. Chuẩn hóa centralized logging, alert routing và retention.
4. Bổ sung HA, autoscaling và distributed scheduler lock nếu tải tăng.

Các mục trên không thay đổi costing policy, inventory ledger, tenant business
rules hoặc các business decision đang mở.

## 9. Tài liệu tham chiếu

- `docker-compose.production.yml`
- `docker/Dockerfile.production`
- `docker/production-entrypoint.sh`
- `docs/deployment/production-operations.md`
- `docs/deployment/production-readiness-audit.md`
- `docs/deployment/production-remediation-report.md`
