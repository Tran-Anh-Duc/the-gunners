# THE GUNNERS – FRONTEND UI DESIGN SYSTEM

**Version:** 1.0  
**Framework:** Vue 3 + TypeScript + Element Plus  
**Design Direction:** Modern SaaS + Enterprise Sidebar

## 1. Design Philosophy

The Gunners sử dụng phong cách giao diện Modern SaaS kết hợp Enterprise ERP.

Mục tiêu:
- Dễ sử dụng, dễ học đối với nhân viên kho và quản lý.
- Giao diện hiện đại, chuyên nghiệp, không rườm rà.
- Nhất quán giữa tất cả các module.
- Ưu tiên khả năng đọc dữ liệu và tốc độ thao tác.
- Tái sử dụng component thay vì xây dựng UI riêng cho từng module.

**Nguyên tắc bắt buộc:** Không tự ý tạo một phong cách giao diện mới cho từng module.

## 2. Global Layout

### 2.1 Application Layout

Cấu trúc mặc định:

- Left Sidebar: navigation cố định, nền Navy.
- Topbar: breadcrumb, quick search, notification, user profile.
- Main Content: vùng hiển thị nội dung module.
- Sidebar hỗ trợ collapsed/expanded.
- Responsive cho desktop và laptop.

### 2.2 Sidebar

- Background: `#142B50`
- Text: `#E2E8F0`
- Active background: `#2456A6`
- Active text: `#FFFFFF`
- Có icon nhất quán cho từng nhóm chức năng.
- Menu phân cấp theo module nghiệp vụ.
- Trạng thái active phải rõ ràng.

### 2.3 Topbar

Bao gồm:
- Toggle sidebar.
- Breadcrumb.
- Quick search.
- Notification.
- User avatar và dropdown.

Topbar phải thống nhất trên tất cả các trang nội bộ.

## 3. Design Tokens

### 3.1 Colors

| Token | Value | Usage |
|---|---|---|
| Primary | #2563EB | Primary buttons, links |
| Primary Hover | #1D4ED8 | Hover |
| Sidebar | #142B50 | Navigation |
| Background | #F5F7FC | Main background |
| Surface | #FFFFFF | Cards, tables |
| Border | #E2E8F0 | Borders |
| Text Primary | #172554 | Main text |
| Text Secondary | #64748B | Secondary text |
| Success | #16A34A | Success state |
| Warning | #D97706 | Warning state |
| Danger | #DC2626 | Danger state |
| Info | #2563EB | Information |

### 3.2 Typography

Font ưu tiên: Inter hoặc Be Vietnam Pro.

| Element | Size | Weight |
|---|---:|---:|
| Page title | 24px | 700 |
| Section title | 16px | 600 |
| Body | 14px | 400 |
| Table header | 13px | 600 |
| Caption | 12px | 400 |

### 3.3 Spacing

Sử dụng spacing scale theo bội số 4px.

- 4px: inline spacing.
- 8px: compact spacing.
- 12px: component spacing.
- 16px: standard spacing.
- 24px: section spacing.
- 32px: large section spacing.

### 3.4 Border Radius

- Input/Button: 6–8px.
- Card: 12px.
- Badge: 999px.
- Modal: 12px.

### 3.5 Shadows

Sử dụng shadow nhẹ, không tạo hiệu ứng nổi quá mạnh.

## 4. Standard Page Structure

Các trang nghiệp vụ mặc định sử dụng cấu trúc:

1. PageHeader
2. Optional Summary/KPI Cards
3. Filter Section
4. Data Table hoặc Main Content
5. Pagination

Không bắt buộc tất cả các trang phải có KPI.

## 5. Shared Components

### 5.1 PageHeader

Responsibilities:
- Hiển thị title.
- Hiển thị description.
- Hiển thị icon tùy chọn.
- Hỗ trợ primary action và secondary actions.

Các module không tự viết lại cấu trúc header.

### 5.2 BaseCard

Responsibilities:
- Chuẩn hóa background.
- Padding.
- Border.
- Border radius.
- Shadow.

### 5.3 BaseFilter

Responsibilities:
- Search input.
- Select.
- Date picker.
- Date range.
- Search button.
- Reset button.

Yêu cầu:
- Responsive theo chiều rộng màn hình.
- Hỗ trợ cấu hình field riêng từng module.
- Không chứa logic nghiệp vụ đặc thù của module.

### 5.4 BaseDataTable

Responsibilities:
- Render column definitions.
- Loading state.
- Empty state.
- Sorting.
- Pagination.
- Custom cell slots.
- Row actions.

Yêu cầu:
- Không hardcode dữ liệu nghiệp vụ.
- Hỗ trợ formatter và custom slot.
- Cho phép cấu hình min-width từng cột.
- Hỗ trợ responsive và horizontal scroll khi cần.
- Không ép tất cả module sử dụng cùng một bộ cột.

### 5.5 StatusBadge

Chuẩn hóa các trạng thái:

- Success: xanh lá.
- Warning: vàng/cam.
- Danger: đỏ.
- Info: xanh dương.
- Neutral: xám.

Component nhận status hoặc type và mapping sang label/color.

Không tự định nghĩa màu status riêng trong từng module nếu đã có mapping chung.

### 5.6 ActionMenu

Dùng cho các hành động phụ của row:
- View.
- Edit.
- Delete.
- Approve.
- Cancel.

Chỉ hiển thị hành động hợp lệ theo trạng thái và quyền truy cập.

### 5.7 ConfirmDialog

Dùng chung cho xác nhận thao tác quan trọng:
- Delete.
- Cancel.
- Approve.
- Các thao tác có ảnh hưởng dữ liệu.

Nội dung dialog phải được truyền qua props/slots.

### 5.8 EmptyState

Dùng chung khi:
- Không có dữ liệu.
- Không tìm thấy kết quả.
- Không có dữ liệu phù hợp với filter.

## 6. Standard Table Design

- Header background sáng, phân biệt rõ với body.
- Table row hover nhẹ.
- Text alignment thống nhất.
- Mã chứng từ có font weight 600.
- Số tiền căn phải.
- Ngày tháng sử dụng format thống nhất.
- Status sử dụng StatusBadge.
- Action phụ gom vào ActionMenu.
- Pagination nằm cuối table container.

Không dùng quá nhiều màu trong một hàng dữ liệu.

## 7. Form Design

Form tạo mới/chỉnh sửa phải thống nhất:

- Sử dụng FormCard hoặc card section.
- Label đặt phía trên input.
- Required field có dấu hiệu nhận biết.
- Validation message đặt gần field.
- Các field liên quan được nhóm thành section.
- Primary action: Save/Submit.
- Secondary action: Cancel/Back.

Không tự tạo kiểu input hoặc button riêng nếu Element Plus đã có component phù hợp.

## 8. Responsive Rules

Ưu tiên desktop và laptop.

- Desktop: layout đầy đủ Sidebar + Topbar.
- Laptop: giảm khoảng cách và hỗ trợ sidebar collapse.
- Tablet: sidebar có thể chuyển thành drawer.
- Table: cho phép horizontal scroll khi cần.
- Filter: tự xuống dòng theo kích thước màn hình.

Không để button hoặc input bị tràn khỏi container.

## 9. Component Reuse Rules

Trước khi tạo component mới:

1. Kiểm tra component dùng chung hiện có.
2. Kiểm tra Element Plus có component đáp ứng không.
3. Ưu tiên mở rộng component dùng chung bằng props hoặc slots.
4. Chỉ tạo component mới khi có nhu cầu tái sử dụng hoặc logic trình bày đủ độc lập.
5. Không copy/paste component giữa các module.

Không đưa business logic của Warehouse vào shared component.

Shared component chỉ quản lý presentation và hành vi UI tổng quát.

## 10. Development Rules for Copilot

Trước khi code một module:

1. Đọc tài liệu Design System.
2. Đọc Shared Components Guide.
3. Kiểm tra component đã tồn tại.
4. Tuân thủ AppLayout hiện có.
5. Tái sử dụng PageHeader, Filter, Table, Badge, Dialog.
6. Không tự thay đổi global color, typography hoặc spacing.
7. Không tạo CSS global trùng lặp.
8. Không sửa module khác ngoài phạm vi yêu cầu.
9. Không thay đổi business logic khi task chỉ yêu cầu UI.
10. Kiểm tra responsive và build sau khi hoàn thành.

## 11. Design Consistency Checklist

Trước khi hoàn thành mỗi module, xác nhận:

- [ ] Đúng AppLayout.
- [ ] Đúng Sidebar và Topbar.
- [ ] Đúng PageHeader.
- [ ] Đúng design tokens.
- [ ] Tái sử dụng shared components.
- [ ] Filter có cùng cách trình bày.
- [ ] Table có cùng quy tắc.
- [ ] Badge có cùng màu và kiểu.
- [ ] Button có cùng hierarchy.
- [ ] Dialog có cùng phong cách.
- [ ] Responsive không vỡ layout.
- [ ] Không tạo CSS global tùy tiện.

---

**Final principle:** Business modules may differ in data and workflow, but must share the same visual language, layout structure, component conventions and interaction patterns.
