# Rollback và recovery

Rollback là quyết định vận hành có kiểm soát, không phải chạy một lệnh duy nhất. Trước mọi release rủi ro phải ghi owner, điều kiện dừng, backup và phương án forward-fix.

## 1. Code deployment thất bại

### Điều kiện

- health check fail;
- error rate tăng;
- app không boot;
- asset thiếu;
- smoke test fail.

### Xử lý

1. Dừng rollout, giữ lại release SHA và log.
2. Nếu async worker được triển khai, drain/restart worker theo trạng thái; với queue `sync` hiện tại không có worker độc lập để restart.
3. Nếu schema vẫn backward-compatible, chuyển app về artifact/commit trước.
4. Clear/rebuild cache bằng đúng code đang chạy.
5. Chạy health check và smoke test.
6. Kiểm tra queue job đã chạy trong thời gian lỗi.

Không rollback code nếu release đã ghi dữ liệu mà code cũ không hiểu.

## 2. Migration thất bại

1. Ghi SQL, migration name, error và database state.
2. Không tự chạy lại nhiều lần nếu chưa biết migration fail ở bước nào.
3. Kiểm tra migration table, partial DDL và metadata lock.
4. Xác định migration đã atomic hay đã thực hiện một phần.
5. Nếu schema chưa expose cho app, sửa migration/forward-fix rồi chạy lại trên Dev trước.
6. Nếu dữ liệu đã bị thay đổi, ưu tiên forward-fix hoặc restore có kiểm soát.

`migrate:rollback` chỉ dùng khi đã xác nhận rollback an toàn và không có dữ liệu phụ thuộc schema mới.

## 3. Frontend build failure

- Không promote artifact thiếu `public/build`.
- Giữ artifact/image cuối cùng đã pass Dev.
- Kiểm tra Node 20/build log và asset manifest.
- Không chạy `npm update` để chữa lỗi release.
- Build lại từ cùng commit sau khi xác định nguyên nhân.

## 4. Queue worker failure

1. Kiểm tra process, queue backend, DB/Redis connection và release SHA.
2. Kiểm tra job timeout, retry và failed jobs.
3. Không retry hàng loạt nếu job không idempotent.
4. Dừng worker mới nếu schema/token compatibility chưa đúng.
5. Drain hoặc restart có kiểm soát.
6. Retry từng nhóm job sau khi xác nhận dữ liệu.

## 5. Scheduler failure

- Xác định scheduler có chạy duplicate hay không.
- Kiểm tra missed execution và lock.
- Chạy task thủ công chỉ sau khi xác định task idempotent.
- Không bật thêm scheduler instance để “bù” khi chưa có distributed lock.

## 6. Redis/database connection failure

- Xác nhận DNS/network/TLS/credentials từ secret manager.
- Kiểm tra connection pool, timeout và health.
- Không chuyển tạm sang production database khác nếu chưa có data consistency plan.
- Queue/cache fallback phải là quyết định được duyệt, không tự đổi trong runtime.

## 7. Data integrity problem

1. Dừng thao tác có thể làm sai thêm dữ liệu.
2. Giữ lại audit log, release SHA, migration batch và thời điểm lỗi.
3. Kiểm tra invariant/ledger/snapshot và phạm vi tenant bị ảnh hưởng.
4. Chọn một trong:
   - forward-fix migration;
   - replay/rebuild từ append-only ledger;
   - restore bản backup vào database tạm để đối chiếu;
   - restore production có phê duyệt đặc biệt.
5. Verify trên Dev/staging copy trước khi sửa Production.

Không restore mù một backup cũ đè lên dữ liệu mới hơn. Backup restore phải có điểm cắt, quyết định mất dữ liệu và kế hoạch merge/replay.

## Phân biệt các loại rollback

### Code rollback

Đổi artifact/code về commit trước. Chỉ an toàn khi schema và dữ liệu vẫn backward-compatible.

### Schema rollback

Đảo migration. Không đồng nghĩa với phục hồi dữ liệu; có thể làm mất column/index hoặc không đảo được data transformation.

### Data recovery

Khôi phục từ backup/PITR hoặc replay dữ liệu. Cần xác định RPO/RTO, data loss window và phê duyệt.

### Forward-fix

Thêm migration/command mới để sửa state hiện tại. Thường là lựa chọn an toàn hơn rollback schema sau khi đã có traffic.

## Recovery verification

- [ ] Health check pass.
- [ ] Error rate về ngưỡng bình thường.
- [ ] Queue không tăng bất thường.
- [ ] Không có failed job mới liên quan.
- [ ] Migration status đúng.
- [ ] Snapshot/ledger/data invariant đúng.
- [ ] Storage và file upload đọc được.
- [ ] Smoke test nghiệp vụ pass.
- [ ] Incident/release record đã cập nhật.
