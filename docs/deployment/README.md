# Quy trình triển khai The Gunners

Đây là quy trình triển khai chính thức của dự án theo luồng:

```text
Local -> Dev -> Production
```

Mục tiêu là bảo đảm code, dependency, migration, image và quy trình vận hành được kiểm tra ở Dev trước khi đưa cùng một phiên bản lên Production.

## Nguyên tắc bắt buộc

- Local dùng để phát triển và kiểm thử ban đầu.
- Dev là môi trường tích hợp và diễn tập triển khai.
- Production là môi trường live, không dùng để thử nghiệm.
- Dev và Production phải triển khai một commit hoặc release có thể truy xuất.
- Production chỉ nhận đúng commit đã được kiểm tra trên Dev.
- Mọi thay đổi schema phải đi qua Laravel migration được commit vào Git.
- Secret và biến môi trường phải khác nhau theo từng môi trường.
- Không sao chép database, secret hoặc dữ liệu nhạy cảm Production về Local/Dev.
- Nếu Production có asynchronous queue worker, worker phải được drain/restart theo quy trình tương ứng.
- Nếu Production có scheduler process và scheduled task, scheduler phải được quản lý trong mỗi lần deploy.
- Cấu hình hiện tại dùng `QUEUE_CONNECTION=sync`, chưa có worker async hoặc scheduled task được xác nhận.
- Migration phải tương thích với cả phiên bản application đang chạy trước và sau deploy.
- Kế hoạch rollback phải được chuẩn bị trước migration rủi ro.
- Deploy code thành công không chứng minh database, queue và scheduler đang khỏe.

## Môi trường hiện tại

| Môi trường | Vai trò | Cấu hình đã xác nhận |
|---|---|---|
| Local | Phát triển | Docker Compose, PHP 8.2, MySQL 8.0, app `:18080` |
| Dev | Tích hợp/rehearsal | Tài liệu hiện tại mô tả Aiven dùng chung; kết nối qua `docker-compose.aiven.yml` |
| Local compare | Kiểm tra hạ tầng cục bộ | Compose file riêng `docker-compose.compare.yml`, app `:18082`, MySQL `:13308` |
| Production | Live | Tài liệu hiện tại mô tả Hetzner; web server, worker, backup và monitoring vẫn cần xác nhận hạ tầng |

## Tài liệu

- [Quản lý môi trường](environment-management.md)
- [Checklist triển khai](deployment-checklist.md)
- [Chiến lược migration](database-migration-strategy.md)
- [Queue và scheduler](queue-and-scheduler-deployment.md)
- [Rollback và recovery](rollback-and-recovery.md)
- [Checklist release Production đầu tiên](first-production-release.md)

## Monorepo frontend

Vue frontend nằm trong `frontend/` và có dependency/build lifecycle riêng với Laravel Blade assets:

```bash
cd frontend
npm ci
npm run type-check
npm run build
```

Dockerfile hiện tại vẫn build Laravel root assets bằng `vite.config.js`; việc serve `frontend/dist` trong production cần một deployment design được xác nhận riêng. Dev frontend dùng `VITE_API_URL` và phải kiểm tra CORS khi chạy khác origin với API.

## Quy tắc khi thêm module

Mỗi module mới phải ghi nhận trước khi merge:

1. Runtime, PHP extension hoặc package mới.
2. Biến môi trường và secret cần thêm.
3. Migration, index, foreign key và kế hoạch tương thích.
4. Queue job, retry, timeout, scheduler hoặc worker mới.
5. File storage, cache, Redis hoặc service hạ tầng mới.
6. Health check, log, metric và smoke test.
7. Cách deploy, rollback và xử lý dữ liệu dở dang.

Nếu chưa xác định được hạ tầng Production, ghi `TODO: Requires confirmation` trong issue/release checklist; không tự suy đoán.
