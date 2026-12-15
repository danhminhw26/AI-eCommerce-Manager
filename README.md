# AI E-commerce Manager

Hệ thống quản lý và phân tích bán hàng Shopee Việt Nam + TikTok Shop Việt Nam. Laravel 12, PHP 8.2+, MySQL 8 (SQLite khi chạy test), giao diện Blade + JavaScript thuần (không cần build npm).

## Trạng thái
| Phần | Trạng thái |
|---|---|
| Đăng nhập, phân quyền (RBAC), 34 bảng database | Có |
| Sản phẩm/SKU, kho (giữ/xuất/nhả theo đơn), đơn hàng, khách hàng | Có |
| Báo cáo, đối soát, chi phí, xuất CSV (quy tắc lợi nhuận: docs mục 6) | Có |
| Giao diện 10 trang + bot chibi (số liệu thật) | Có |
| Khung kết nối Shopee/TikTok (OAuth, token, đồng bộ, webhook) | Có, **chưa đối chiếu tài liệu chính thức, chưa thử với sàn thật** |
| Lấy đơn/sản phẩm/tồn kho thật từ sàn | **Chưa** (chưa có `OrderFetcher`) |
| Trợ lý AI ở backend (trò chuyện, gọi công cụ truy vấn dữ liệu thật) | Có, **chưa gọi thử với khóa thật** (cần `ANTHROPIC_API_KEY`, docs mục 9) |
| Quản lý người dùng, danh mục sản phẩm | Có |
| Xuất Excel (.xlsx) và CSV | Có (cần ext-zip, ext-xmlreader) |
| Ảnh sản phẩm (lưu ổ đĩa máy chủ), thiết lập lần đầu, sao lưu SQLite | Có |

Lưu ý: mã đã qua kiểm tra cú pháp và chạy thử giao diện bằng trình duyệt giả lập, nhưng **chưa từng chạy migration/test trong Laravel thật**. Đẩy lên GitHub rồi xem kết quả ở tab Actions, hoặc chạy `php artisan test` trên máy bạn.

## Cài đặt
```bash
composer install
cp .env.example .env          # sửa DB_*, ADMIN_EMAIL, ADMIN_PASSWORD (>= 10 ký tự)
php artisan key:generate
php artisan migrate --seed
php artisan test
php artisan serve             # http://127.0.0.1:8000/login
```
Chạy thật: MySQL 8.0.16+ (`DB_CONNECTION=mysql`), HTTPS, `SESSION_SECURE_COOKIE=true`, worker hàng đợi và cron (docs mục 7.5).

## Bảo mật
- **Không bao giờ commit `.env`**, khóa sàn, `APP_KEY`. Repo này công khai: nếu lỡ commit, hãy đổi hết khóa, vì xóa file không xóa được lịch sử Git.
- Mất `APP_KEY` là mất khả năng đọc token sàn đã mã hóa: sao lưu riêng.
- Mật khẩu admin lấy từ `.env`, không có mật khẩu mặc định trong mã nguồn.

## Tài liệu
`docs/01-thiet-ke-he-thong.md`: kiến trúc, ERD, API nội bộ, quy tắc tính lợi nhuận, khung kết nối (mục 7, gồm mức độ xác minh), giao diện (mục 8).

## CI
`.github/workflows/tests.yml` chạy `php artisan test` (PHP 8.2 và 8.3, SQLite) khi push lên `main` hoặc mở Pull Request.
