# Chuẩn API

## Route

API hiện ở `routes/api.php`, dùng prefix theo resource và middleware `jwt`/`permission`. Auth public gồm `POST /api/auth/login` và `/register`; auth protected gồm logout/me. Business resources gồm users, units, warehouses, categories, products, customers, suppliers, warehouse-documents và inventory-openings.

Giữ route naming và action hiện tại. Không thêm version prefix hoặc đổi HTTP contract nếu chưa có quyết định tương thích.

## Lifecycle chuẩn

```text
JWT middleware -> permission middleware -> Form Request
-> Controller -> Service -> Repository -> Transformer/ApiResponse
```

Route authenticated không đồng nghĩa đã authorized. Resource ID phải được lookup trong effective business.

## Response contract

`App\Traits\ApiResponse` xác định envelope:

```json
{
  "status": true,
  "http_status": 200,
  "code": "show_success",
  "message": "Fetched successfully.",
  "data": {}
}
```

Error dùng cùng keys với `status: false`, HTTP status, code, message và data validation khi phù hợp. `BaseFormRequest::failedValidation()` dùng contract này.

Không trả raw model hoặc raw exception message vào endpoint đang dùng contract. Resource serialization hiện dùng Fractal Transformers tại `app/Transformers`, không phải Laravel JsonResource.

## Status và method

Giữ pattern hiện tại: GET list/show, POST create/action như confirm/cancel, PUT update, DELETE delete. Status code thực tế hiện nhiều create/update dùng `200`; không tự đổi sang `201` nếu không có API migration plan.

## Pagination, filtering, sorting

Response pagination hiện có:

```json
{
  "items": [],
  "current_page": 1,
  "last_page": 1,
  "per_page": 10,
  "total": 0
}
```

Filter phải đi qua Form Request/service. Sort column/order phải allowlist; không truyền identifier tùy ý từ client vào query. Nếu sửa `HasApiPagination`, kiểm tra tất cả endpoint đang dùng nó.

## Dates, files và compatibility

Giữ format date của transformer hiện tại; không đổi timezone/format ngầm. File upload phải validate type/size, lưu qua filesystem abstraction và không trả path nhạy cảm.

Mọi API change phải review:

- route/middleware/permission;
- request validation;
- response keys/status/code;
- frontend consumers;
- tenant scope;
- backward compatibility và tests.
