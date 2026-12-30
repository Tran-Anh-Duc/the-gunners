# Frontend Go-live Readiness cho môi trường người dùng thật

## 1. Phạm vi và kết luận hiện tại

Tài liệu này áp dụng cho frontend Vue 3/TypeScript được gọi là “demo” nhưng
phục vụ khoảng 100 người dùng thật. Frontend phải được triển khai như một
production frontend nhỏ, có HTTPS, API proxy ổn định và khả năng kiểm tra lỗi
runtime.

**Trạng thái hiện tại: CONDITIONALLY READY — chưa mở cho người dùng thật cho
đến khi hoàn tất smoke test trên môi trường deploy thực tế.**

Các phần đã có bằng chứng build hoặc source:

- Production frontend image dùng multi-stage build.
- Build chạy bằng `npm ci` và `npm run build`.
- Nginx có SPA fallback.
- Nginx proxy `/api/` tới backend service `app:80`.
- Type-check và frontend native tests đã có evidence PASS.
- Auth session dùng API `/auth/me`.
- Các luồng Delete API/UI và Warehouse Document Confirm/Cancel đã được tích
  hợp theo remediation hiện tại.

Các phần chưa thể coi là PASS chỉ bằng build local:

- HTTPS, domain, CORS, cookie và JWT behavior qua reverse proxy thật.
- API proxy từ frontend tới backend trong topology deploy.
- Deep-link navigation, refresh session và lỗi 401/403/422/500.
- Upload, timeout, network failure và retry behavior.
- Security headers, cache policy và monitoring thực tế.

## 2. Các vấn đề Frontend còn lại

| Mức độ | Vấn đề | Bằng chứng hiện tại | Cần làm |
|---|---|---|---|
| Bắt buộc | API proxy chưa được smoke test trên topology thật | `frontend/nginx.production.conf` proxy tới `app:80/api/` | Đảm bảo cùng Docker network hoặc thay upstream theo nhà cung cấp; test qua domain HTTPS |
| Bắt buộc | HTTPS/CORS/cookie/session chưa có runtime evidence | Hạ tầng ingress nằm ngoài repository | Cấu hình domain HTTPS, origin hợp lệ và kiểm tra `/auth/me` sau refresh |
| Bắt buộc | `VITE_API_URL` là build-time variable | `frontend/Dockerfile.production` dùng `ARG VITE_API_URL` | Chốt `VITE_API_URL=/api` hoặc build lại image khi backend domain thay đổi |
| Bắt buộc | Chưa kiểm tra deep-link và refresh | Nginx có `try_files ... /index.html` nhưng chưa có browser smoke test | Test trực tiếp các route admin sau mở mới và refresh trang |
| Bắt buộc | Chưa kiểm tra lỗi API thực tế | Error handling đã có ở source nhưng chưa test qua ingress | Test 401, 403, 422, 404, 409, 429, 500 và network timeout |
| Nên xử lý | Thiếu security headers tại Nginx | `frontend/nginx.production.conf` chưa khai báo headers | Bổ sung headers sau khi chốt domain/CSP, không bật CSP quá chặt khi chưa kiểm kê asset |
| Nên xử lý | `npm run lint` hiện chỉ chạy `vue-tsc --noEmit` | `frontend/package.json` | Có thể bổ sung ESLint/format check sau; không coi type-check là lint đầy đủ |
| Nên xử lý | Frontend test coverage còn giới hạn | Test dùng Node native runner | Bổ sung test các flow auth, delete, confirm/cancel và error mapping khi có thời gian |
| Có thể trì hoãn | Chunk/cache optimization và image hardening nâng cao | Không phải blocker chức năng | Thực hiện sau khi baseline ổn định |

## 3. Kiến trúc triển khai tối thiểu

1. Reverse proxy hoặc load balancer có HTTPS.
2. Frontend Nginx container từ immutable production image.
3. Backend app reachable từ frontend container qua private network.
4. Domain frontend trỏ tới reverse proxy, không trỏ trực tiếp vào backend
   container.
5. Chỉ public port của reverse proxy/frontend; không public DB hoặc Redis.

Frontend không được kết nối trực tiếp tới MySQL, Redis hoặc service nội bộ.
Mọi request nghiệp vụ phải đi qua backend API.

## 4. Chuẩn bị trước khi build

### 4.1. Xác định API URL

Ưu tiên cùng domain và reverse proxy `/api`:

```dotenv
VITE_API_URL=/api
```

Với cấu hình này, trình duyệt gọi API cùng origin và tránh phải mở CORS thêm
cho frontend. Nếu backend nằm ở domain khác, phải dùng URL HTTPS đầy đủ và
đồng thời cấu hình CORS/cookie/credentials tương ứng ở backend.

`VITE_API_URL` được nhúng vào bundle lúc build, không phải biến runtime. Không
đổi biến trong container Nginx sau khi image đã build và kỳ vọng bundle tự
thay đổi.

### 4.2. Build image

Build từ release commit, không copy secret hoặc file `.env` vào build context:

```sh
docker build \
  -f frontend/Dockerfile.production \
  --build-arg VITE_API_URL=/api \
  -t <registry>/the-gunners-frontend:<release> \
  frontend
```

Trước khi publish image:

- `npm ci` sử dụng lockfile đúng với `package.json`.
- Build hoàn tất không warning nghiêm trọng chưa được đánh giá.
- Image runtime chỉ chứa Nginx và `dist`.
- Không có `.env`, credential, source repository hoặc `node_modules` trong
  runtime image.
- Image tag là immutable, không chỉ dùng `latest`.

## 5. Cấu hình reverse proxy/Nginx

Tối thiểu phải xác nhận:

- `/` trả `index.html`.
- `/api/` proxy đúng tới backend.
- `Host`, `X-Forwarded-For` và `X-Forwarded-Proto` được chuyển tiếp.
- Route SPA như `/admin/products` và `/admin/warehouses` không trả 404 khi
  truy cập trực tiếp hoặc refresh.
- HTTP redirect sang HTTPS ở reverse proxy.
- Chỉ cho phép method và path cần thiết nếu edge policy yêu cầu.

Nginx hiện chưa có security headers đầy đủ. Trước go-live nên chốt và kiểm
tra:

- `Strict-Transport-Security` chỉ bật khi HTTPS đã ổn định.
- `X-Content-Type-Options: nosniff`.
- `X-Frame-Options` hoặc CSP `frame-ancestors`.
- `Referrer-Policy`.
- CSP phù hợp với Vue/Element Plus và các asset thực tế.

Không bật CSP quá hạn chế mà chưa kiểm tra bundle, font, image và API request;
không vô hiệu hóa security header chỉ để làm smoke test pass.

## 6. Smoke test bắt buộc sau deploy

Thực hiện qua domain HTTPS thật, không chỉ gọi container nội bộ:

- Mở trang login.
- Login user hợp lệ.
- Refresh trang sau login; session vẫn được khởi tạo qua `/auth/me`.
- Token không hợp lệ hoặc hết hạn đưa user về trạng thái unauthenticated.
- User không có quyền không thấy hoặc không gọi được chức năng bị hạn chế.
- User chỉ thấy dữ liệu business/tenant được cấp.
- Mở trực tiếp và refresh các route chính:
  - Dashboard.
  - Products.
  - Categories.
  - Customers/Suppliers.
  - Warehouses.
  - Inventory Openings.
  - Warehouse Documents.
- Tạo, cập nhật và xóa resource được phép.
- Confirm và Cancel Warehouse Document.
- Kiểm tra validation lỗi 422 hiển thị đúng trên form.
- Kiểm tra 401, 403, 404, 409, 429 và 500 có thông báo phù hợp.
- Tắt mạng hoặc làm backend timeout; UI phải thoát loading và báo lỗi, không
  treo vô hạn.
- Upload/read file nếu module có dùng file.
- Kiểm tra browser console không có mixed content hoặc request tới host nội
  bộ.
- Kiểm tra response header HTTPS và security headers.

Ghi lại domain, image tag, browser, thời gian và kết quả từng test. Nếu login,
refresh session, tenant isolation hoặc API proxy thất bại, không mở cho người
dùng thật.

## 7. Tiêu chí GO/NO-GO

Chỉ đánh dấu **GO** khi tất cả điều kiện sau đạt:

- [ ] Frontend truy cập được qua HTTPS và domain chính thức.
- [ ] `/api` proxy tới đúng backend, không lộ upstream nội bộ.
- [ ] Login, `/auth/me`, logout/expiry và refresh session PASS.
- [ ] Tenant isolation và permission UI/API smoke test PASS.
- [ ] SPA deep-link và browser refresh PASS.
- [ ] CRUD, delete, confirm/cancel và validation lỗi PASS.
- [ ] Network timeout và HTTP error states không làm UI treo.
- [ ] Không có mixed content hoặc secret trong bundle.
- [ ] Nginx cache/security policy đã được review.
- [ ] Có log/monitoring ở reverse proxy và backend để điều tra lỗi.
- [ ] Image tag, API URL và kết quả smoke test được ghi lại.

Nếu chưa đạt, trạng thái là **NO-GO** hoặc **BLOCKED**, không gọi là
production-ready chỉ vì `npm run build` thành công.

## 8. Các hạng mục có thể làm sau

Sau khi baseline ổn định:

1. Bổ sung ESLint/template lint riêng thay vì dùng type-check làm `lint`.
2. Mở rộng frontend integration tests cho auth, delete, confirm/cancel và
   error handling.
3. Bổ sung CI build frontend production image, Compose validation và image
   scanning.
4. Tối ưu chunk size, cache headers và compression sau khi có traffic
   thực tế.

Các hạng mục này không thay đổi API contract, tenant isolation hoặc business
rules hiện có.

## 9. Tài liệu tham chiếu

- `frontend/package.json`
- `frontend/Dockerfile.production`
- `frontend/nginx.production.conf`
- `docs/frontend-audit-phase-2-review.md`
- `docs/deployment/production-readiness-audit.md`
- `docs/deployment/production-operations.md`
