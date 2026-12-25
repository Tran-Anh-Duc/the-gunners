# 02. Người dùng, business và quyền

## Business và membership

`business` là tenant độc lập. Một `User` có thể tham gia nhiều business thông qua `business_users`. Role, trạng thái membership và ownership nằm trên membership, không nằm trực tiếp trên bảng `users`.

Ranh giới dữ liệu là `business_id`: người dùng chỉ được xem hoặc thao tác dữ liệu của business đang được resolve và membership active tương ứng.

## Vai trò hiện tại

| Role | Ý nghĩa nghiệp vụ | Quyền đã thấy trong code |
|---|---|---|
| `owner` | Chủ business, chịu trách nhiệm cao nhất | Được phép mọi permission theo logic hiện tại |
| `manager` | Quản lý vận hành | Quản lý users ở mức được cấp, products, inventory, customers, suppliers và xem/tạo/cập nhật warehouse documents |
| `staff` | Nhân viên thao tác cơ bản | Xem/tạo/cập nhật products, xem/tạo inventory, xem/tạo/cập nhật customers, xem suppliers |

Đây là role-to-permission map trong MVP, chưa phải RBAC động hoàn chỉnh từ database. Permission cụ thể phải đối chiếu `User::hasPermission()` thay vì suy đoán từ tên role.

## Luồng chọn business

Business context được resolve qua `BusinessContext`. Request có thể chỉ rõ `business_id`; nếu không, hệ thống dùng context từ JWT. Business được chọn phải có membership active hợp lệ. Permission middleware và service/repository phải dùng cùng context đó.

## Quyền ownership

- Chỉ owner được grant ownership cho thành viên khác.
- Owner không được tự revoke ownership của chính mình qua luồng ownership.
- Manager không được tự gán `is_owner=true` qua endpoint user thông thường.
- Xóa user khỏi một business trước hết xóa membership của business đó; tài khoản toàn cục chỉ bị xóa nếu không còn membership nào.

## Ranh giới dữ liệu

- Không dùng ID toàn cục để suy ra quyền truy cập.
- Foreign key như warehouse, product, unit trong chứng từ phải thuộc cùng business.
- Quyền frontend, nếu có, không thay thế authorization backend.
- Dữ liệu của business khác phải bị từ chối, kể cả khi người dùng biết ID.

**Evidence:** `app/Models/User.php`, `app/Models/BusinessUser.php`, `app/Support/BusinessContext.php`, `app/Http/Middleware/CheckPermission.php`, `app/Policies/BusinessUserPolicy.php`, `tests/Feature/HighSeveritySecurityRegressionTest.php`.
