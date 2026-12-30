# Chuẩn frontend và Vue

## Trạng thái thực tế

Repository là monorepo. Vue frontend độc lập nằm tại `frontend/` và có Vue 3, TypeScript, Pinia, Vue Router, Element Plus, Axios và Vite. Blade view và Laravel Vite assets hiện có vẫn nằm tại `resources/` và dùng cấu hình root `vite.config.js`.

Frontend Vue được build/chạy từ `frontend/`; không trộn entrypoint Vue vào Laravel Blade assets nếu task không yêu cầu rõ.

## Quy tắc hiện tại

- Frontend hiện tại dùng Blade/Vite/Tailwind theo file thực tế.
- Gọi API qua Axios nếu module frontend cần API; giữ header `X-Requested-With` và auth flow theo backend hiện có.
- Dependency frontend phải được khai báo trong `frontend/package.json` và khóa bởi `frontend/package-lock.json`.
- Không đưa `frontend/node_modules`, `frontend/dist` hoặc `.env` local vào Git.
- API URL frontend lấy từ `frontend/.env*` qua `VITE_API_URL`; không hardcode URL trong component/API module.

## Khi Vue được phê duyệt

Đây là nguyên tắc cần áp dụng khi team chính thức chọn Vue; hiện chưa phải evidence của implementation:

- dùng Composition API và `<script setup>` nhất quán;
- props/emit có type rõ ràng;
- API calls đi qua service/composable dùng chung, không lặp Axios trong mọi component;
- loading, empty, validation và error state phải được biểu diễn rõ;
- permission ở UI chỉ là UX; authorization thật vẫn ở backend;
- pagination, table, drawer và dialog dùng shared component sau khi component đó được xác nhận;
- không tạo Pinia store cho state cục bộ chỉ để đủ pattern;
- route guard không thay thế JWT/permission backend;
- frontend test phải được bổ sung cùng quyết định framework.

## Form, table và permission

Backend hiện trả envelope:

```json
{
  "status": true,
  "http_status": 200,
  "code": "show_success",
  "message": "Fetched successfully.",
  "data": {}
}
```

Frontend phải consume contract hiện tại; không tự đổi `data` thành `result` hoặc đổi pagination keys. Permission hiển thị có thể dựa trên user/membership, nhưng không được dùng để kết luận request an toàn.

## Legacy và phần chưa xác nhận

Frontend Vue hiện chưa có frontend test framework được xác nhận. Khi thêm test framework, i18n hoặc thay đổi build/deployment topology, phải ghi quyết định dependency, folder convention, build/test impact và cập nhật tài liệu trước khi nhân rộng.
