# 08. Từ điển nghiệp vụ

| Tiếng Việt | English/system name | Định nghĩa | Liên quan |
|---|---|---|---|
| Business/Doanh nghiệp | `Business` | Tenant độc lập chứa dữ liệu và thành viên riêng | User, mọi module |
| Thành viên | `BusinessUser` / membership | Quan hệ User với Business, giữ role/status/ownership | Quyền |
| Đơn vị tính | Unit | Đơn vị dùng cho product và dòng tồn | Product, movement |
| Kho | Warehouse | Địa điểm chứa tồn của business | Document, stock |
| Sản phẩm | Product | Hàng hóa được quản lý trong catalog và có thể theo dõi tồn | Unit, category, stock |
| Phiếu kho | Warehouse Document | Chứng từ nhập hoặc xuất gồm header và detail | Inventory |
| Dòng phiếu | Warehouse Document Detail | Một sản phẩm, đơn vị, quantity và giá trong phiếu | Document |
| Nhập kho | Import | Loại chứng từ tạo quantity delta dương | Movement |
| Xuất kho | Export | Loại chứng từ tạo quantity delta âm | Movement |
| Tồn đầu kỳ | Inventory Opening | Số lượng/giá trị ban đầu theo business, kho và product | Movement |
| Biến động tồn | Stock Movement | Một thay đổi quantity/value có nguồn và thời điểm | Ledger |
| Sổ biến động | Inventory Ledger | Tập movement append-only dùng làm nguồn tính toán | Snapshot |
| Snapshot tồn | Inventory Stock Snapshot | Số dư hiện tại được tổng hợp theo stock key | Ledger |
| Xác nhận | Confirm/Post trigger | Chuyển draft sang confirmed và khởi động processing tồn | Document |
| Hủy | Cancellation | Chuyển confirmed sang cancelled; nếu đã post thì tạo reversal | Movement |
| Hoàn tác | Reversal | Movement ngược dấu để giữ lịch sử và triệt tiêu tác động hiện tại | Cancellation |
| Processing | Inventory processing | Worker tạo movement và cập nhật snapshot sau confirm | Document |
| Stock key | `(business, warehouse, product)` | Phạm vi mà quantity/value được tổng hợp | Stock |
| Unit cost | `unit_cost` | Giá đơn vị lưu trên movement; nguồn hiện tại phụ thuộc opening hoặc detail price | Valuation |

## Phân biệt các khái niệm dễ nhầm

- **Opening** là nguồn khởi tạo tồn; **Stock** là số dư hiện tại.
- **Movement** là lịch sử từng thay đổi; **Snapshot** là kết quả tổng hợp nhanh.
- **Confirmed** là trạng thái business của phiếu; **completed** là trạng thái xử lý tồn.
- **Cancelled** không xóa lịch sử. Nếu phiếu đã post, hủy tạo reversal.
- **Inventory value** là tổng value delta hiện tại; không đồng nghĩa đã có một costing method như FIFO/Moving Average.
