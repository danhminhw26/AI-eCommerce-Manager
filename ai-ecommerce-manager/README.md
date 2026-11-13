# AI E-commerce Manager – Demo (Modular)

Dashboard quản lý bán hàng đa sàn (Shopee + TikTok Shop) – bản demo đã tách module.

## Cấu trúc

```
ai-ecommerce-manager/
├── index.html          # HTML chính
├── css/
│   └── styles.css      # Toàn bộ style
├── js/
│   ├── app.js          # Entry, điều hướng, đăng nhập, render tối ưu
│   ├── config.js       # Phí sàn + giá vốn (localStorage)
│   ├── data.js         # Dữ liệu mô phỏng + cache aggregate
│   ├── pages.js        # Các trang UI
│   ├── bot.js          # Trợ lý AI
│   └── utils.js        # Helper định dạng
└── README.md
```

## Cách chạy

Mở `index.html` bằng trình duyệt (hoặc serve bằng bất kỳ static server nào).

```bash
# Ví dụ
npx serve .
# hoặc
python -m http.server 8080
```

Đăng nhập: **admin** / **demo1234**

## Tính năng mới so với bản monolithic

### 1. Tách module
- Mỗi phần trách nhiệm riêng, dễ bảo trì và mở rộng.
- Dùng ES modules (`import` / `export`).

### 2. Tối ưu render
- Cache kết quả `aggregate()` theo khoảng ngày + sàn.
- `requestAnimationFrame` + bỏ qua re-render khi trang và khoảng thời gian không đổi.
- `clearCache()` khi đổi phí sàn / giá vốn / khoảng thời gian.

### 3. Cấu hình phí sàn & giá vốn
- Vào menu **Cấu hình**.
- Chỉnh % phí Shopee / TikTok Shop.
- Chỉnh giá bán và giá vốn từng SKU.
- Lưu vào `localStorage`, áp dụng ngay cho mọi báo cáo.
- Nút **Khôi phục mặc định**.

## Ghi chú

- Dữ liệu vẫn là mô phỏng (seed cố định).
- Đăng nhập chỉ ở client (demo).
- Chatbot ưu tiên Claude nếu có, không thì rule-based.
