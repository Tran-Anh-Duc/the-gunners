# Production operations

Tài liệu này mô tả topology production tối thiểu được khai báo trong
`docker-compose.production.yml`. Database, secrets, TLS termination và backup
storage phải do hạ tầng production cung cấp; file Compose không chứa credential
hoặc service database public.

## Required environment

Tạo `.env.production` bên ngoài Git với tối thiểu:

```dotenv
APP_KEY=base64:<stable-key>
JWT_SECRET=<long-random-secret>
DB_CONNECTION=mysql
DB_HOST=<private-database-host>
DB_PORT=3306
DB_DATABASE=<database>
DB_USERNAME=<runtime-user>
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

`APP_DEBUG` phải là `false`. Không copy `.env.example` vào image và không dùng
credential mặc định của local Compose.

## Deploy and rollback

1. Build immutable images từ release commit.
2. Xác nhận backup database mới nhất có thể đọc và có restore drill tương ứng.
3. Kiểm tra migration compatibility; chỉ runner được phê duyệt mới chạy
   `php artisan migrate --force`.
4. Start app, health check `/up`, sau đó start worker và scheduler.
5. Smoke test login, tenant scope, một flow đọc và một flow ghi.
6. Nếu release lỗi, dừng rollout, giữ image/database snapshot và dùng
   `docs/deployment/rollback-and-recovery.md`; không rollback database mù.

## Backup and restore

Backup phải chạy bằng công cụ của managed MySQL hoặc runner riêng, lưu ngoài
host ứng dụng, mã hóa và có retention. Mỗi release phải ghi backup ID,
timestamp, checksum và kết quả restore thử nghiệm. Restore production cần
approval, maintenance/traffic control và kế hoạch replay dữ liệu phát sinh sau
cut-off; không thực hiện bằng lệnh Compose mặc định.

## Queue and scheduler

`queue-worker` dùng timeout 120 giây và cần `retry_after` lớn hơn timeout với
margin. Production Compose chốt Redis cho queue, cache và session; PHP Redis
extension được cài trong backend image. Scheduler chỉ được chạy một execution
path trong mỗi environment.
Nếu chưa có Redis/database queue production, giữ `QUEUE_CONNECTION=sync` chỉ
cho development; không coi Compose local là worker deployment.
