# Chuẩn frontend và Vue

## Trạng thái thực tế

Repository hiện **chưa có Vue component, TypeScript source, Pinia store, Vue Router hoặc frontend test framework**. `package.json` chỉ xác nhận Vite 7, Tailwind CSS 4, Laravel Vite plugin, Axios và `concurrently`; `resources/js/app.js` chỉ import `bootstrap.js`, còn `bootstrap.js` cấu hình Axios global.

Các Blade view hiện có nằm tại `resources/views`. Vì vậy không được mô tả hoặc triển khai module mới như thể Vue/Pinia/router đã tồn tại.

## Quy tắc hiện tại

- Frontend hiện tại dùng Blade/Vite/Tailwind theo file thực tế.
- Gọi API qua Axios nếu module frontend cần API; giữ header `X-Requested-With` và auth flow theo backend hiện có.
- Không thêm Vue/TypeScript/Pinia/router hoặc component library mới chỉ vì sở thích; đó là quyết định kiến trúc cần team confirmation.
- Không tạo lockfile/package/dependency mới trong task không yêu cầu frontend.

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

Không có bằng chứng hiện tại cho i18n frontend riêng, Vue router, Pinia, form library, table library hoặc modal/drawer library. Khi thêm một trong các thành phần này, phải ghi quyết định dependency, folder convention, build/test impact và cập nhật tài liệu trước khi nhân rộng.
