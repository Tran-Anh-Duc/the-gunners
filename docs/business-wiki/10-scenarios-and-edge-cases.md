# 10. Scenarios và edge cases

| ID | Scenario | Expected result | Rules |
|---|---|---|---|
| SC-001 | Đăng ký user mới | Tạo user, business, owner membership và token trong một flow thành công. | BR-001, BR-004 |
| SC-002 | User không có membership active đăng nhập | Từ chối đăng nhập hoặc không tạo business context nghiệp vụ. | BR-002 |
| SC-003 | User A đọc business B không có membership | Bị từ chối, không trả dữ liệu B. | BR-003, BR-028 |
| SC-004 | Manager cố gán owner | Bị từ chối; membership đích không đổi. | BR-005 |
| SC-005 | Tạo product với unit business khác | Validation/service từ chối. | BR-006, BR-007 |
| SC-006 | Tạo opening hợp lệ | Tạo opening, opening movement và snapshot khớp quantity/value. | BR-013, BR-015, BR-017 |
| SC-007 | Tạo opening trùng stock key | Từ chối 422, không tạo movement thứ hai. | BR-013 |
| SC-008 | Tạo opening khi chỉ có draft document | Được phép vì chưa có operational movement. | BR-014 |
| SC-009 | Tạo opening khi document confirmed nhưng chưa processing | Theo test hiện tại vẫn được phép nếu chưa có movement. | BR-014 |
| SC-010 | Tạo/sửa opening khi document đã post | Từ chối vì đã có movement liên quan. | BR-014 |
| SC-011 | Sửa opening trước operational movement | Cập nhật opening, reversal movement cũ và movement mới; snapshot khớp ledger. | BR-015, BR-016, BR-017 |
| SC-012 | Hủy document draft | Không áp dụng transition cancel hiện tại; cần từ chối vì cancel chỉ nhận confirmed. | BR-020 |
| SC-013 | Hủy document confirmed đang processing | Từ chối, không tạo reversal. | BR-020 |
| SC-014 | Hủy document completed | Tạo reversal cho từng source line, giữ movement gốc, snapshot được tổng hợp lại. | BR-016, BR-019 |
| SC-015 | Retry job sau lỗi | Không tạo duplicate movement; lần thành công kết thúc completed. | BR-018, BR-027 |
| SC-016 | Export vượt tồn | Transaction bị rollback và từ chối do aggregate âm theo behavior hiện tại. | BR-021 |
| SC-017 | Hai processing cùng document | Chỉ worker giữ token hợp lệ được tiếp tục; worker stale không ghi đè. | BR-018, BR-027 |
| SC-018 | Snapshot thiếu trước processing | Processing fail rõ ràng; không coi thành công nếu snapshot không tồn tại. | BR-017, BR-027 |
| SC-019 | Document details rỗng rồi confirm | Từ chối confirm. | BR-010 |
| SC-020 | Unit khác canonical unit | Chưa có rule conversion; phải đưa vào open question, không tự cộng như cùng đơn vị. | Q-002 |

## Cách dùng cho QA

Mỗi scenario cần kiểm tra cả response, trạng thái document, movement ledger và snapshot. Với SC-010/SC-014, kiểm tra rằng cancelled document không làm mất lịch sử và opening vẫn bị khóa nếu movement liên quan đã từng tồn tại.

**Evidence test:** `tests/Feature/InventoryOpeningModuleTest.php`, `tests/Feature/HighSeveritySecurityRegressionTest.php`, các test warehouse document hiện có trong `tests/Feature/`.
