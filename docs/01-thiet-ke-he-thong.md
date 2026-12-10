# Thiết kế hệ thống – AI E-commerce Manager (Laravel + MySQL)

## 1. Kiến trúc tổng thể

```mermaid
flowchart LR
  UI[Giao diện Blade + JS<br/>port từ prototype] -->|session + CSRF| API[API nội bộ /api/v1<br/>Controller]
  API --> SVC[Service Layer<br/>Product / Inventory / OrderSync / Customer]
  SVC --> DB[(MySQL 8)]
  SCH[Scheduler + Queue] --> SYNC[SyncService]
  SYNC --> SP[Shopee*Service]
  SYNC --> TT[TikTok*Service]
  SP & TT -->|dữ liệu chuẩn hóa| SVC
  WH[Webhook endpoint] --> SYNC
  AI[AI Service] -->|truy vấn qua Service| SVC
```

Nguyên tắc: Controller chỉ nhận request và trả kết quả; nghiệp vụ nằm ở Service; Service của từng sàn chỉ làm việc "gọi API + chuẩn hóa dữ liệu" rồi giao cho `OrderSyncService` / `ProductService` / `InventoryService` ghi vào DB.

## 2. ERD

```mermaid
erDiagram
  users ||--o{ user_roles : has
  roles ||--o{ user_roles : has
  roles ||--o{ role_permissions : has
  permissions ||--o{ role_permissions : has

  platforms ||--o{ shops : has
  shops ||--o| shop_credentials : "1 bộ token"
  shops ||--o{ sync_logs : logs
  shops ||--o{ shop_sync_states : "mốc đồng bộ"
  shops ||--o{ api_logs : logs
  platforms ||--o{ webhook_events : receives

  categories ||--o{ products : groups
  products ||--|{ product_variants : has
  products ||--o{ product_images : has
  shops ||--o{ platform_products : lists
  product_variants ||--o{ platform_products : "ghép SKU"

  shops ||--o{ orders : has
  customers ||--o{ orders : places
  customers ||--o{ customer_addresses : has
  orders ||--|{ order_items : contains
  product_variants ||--o{ order_items : "SKU (có thể rỗng)"
  orders ||--o{ order_status_histories : history
  orders ||--o{ payments : paid_by
  orders ||--o{ refunds : refunded_by

  warehouses ||--o{ inventories : stores
  product_variants ||--o{ inventories : stocked
  inventories ||--o{ inventory_transactions : movements
  platform_products ||--o{ stock_sync_histories : pushes

  shops ||--o{ revenue_transactions : earns
  shops ||--o{ platform_fees : charged
  orders ||--o{ platform_fees : incurs
  shops ||--o{ expenses : spends
  users ||--o{ ai_conversations : owns
  ai_conversations ||--o{ ai_messages : has
```

### Giải thích quan hệ chính
- **RBAC:** `users` N–N `roles` (qua `user_roles`), `roles` N–N `permissions` (qua `role_permissions`). Middleware `permission:` kiểm tra từng route.
- **Nền tảng:** `platforms` 1–N `shops`. Mỗi shop có tối đa một `shop_credentials` (token mã hóa bằng `APP_KEY`). Shop mới ở trạng thái `pending`, chỉ thành `connected` sau khi OAuth thành công.
- **Sản phẩm:** `products` 1–N `product_variants`; SKU nội bộ là khóa chung. `platform_products` ghép biến thể với listing trên từng sàn (`variant_id` rỗng = chưa ghép).
- **Đơn hàng:** `orders` thuộc một `shop`; `order_items.variant_id` có thể rỗng (SKU chưa khai báo) và lưu `cost_price_snapshot` tại thời điểm tạo dòng.
- **Kho:** `inventories` là tồn theo (kho, biến thể); mọi biến động ghi vào `inventory_transactions` kèm `balance_after`.

### Ràng buộc chống trùng và toàn vẹn
| Mục tiêu | Cơ chế |
|---|---|
| Không trùng đơn khi đồng bộ nhiều lần | UNIQUE `orders(shop_id, platform_order_id)` + upsert trong transaction + bỏ qua bản cũ theo `platform_updated_at` |
| Không trùng dòng hàng | UNIQUE `order_items(order_id, platform_line_id)` |
| Không trùng listing sàn | UNIQUE `platform_products(shop_id, platform_product_id, platform_variant_id)` (dùng '' thay NULL) |
| Không xử lý webhook hai lần | UNIQUE `webhook_events(platform_id, event_key)` |
| Không tính phí hai lần | UNIQUE `platform_fees(order_id, fee_type, fee_ref)` |
| Không tồn âm | CHECK ở DB + `lockForUpdate` trong `InventoryService` |
| SKU duy nhất | UNIQUE `product_variants.sku` (kể cả bản đã xóa mềm) |

Tiền tệ lưu số nguyên VND (không dùng số thực) để tránh sai số. Đổi sang đa tiền tệ sau này cần thêm cột `currency` cho các bảng tiền (đơn hàng đã có).

## 3. API nội bộ (`/api/v1`, session + CSRF)

| Method | Đường dẫn | Quyền | Ghi chú |
|---|---|---|---|
| GET | /me | đăng nhập | thông tin và danh sách quyền |
| GET | /products | products.view | lọc q, category_id, status; phân trang |
| GET/POST/PUT/DELETE | /products[/{id}] | products.view / manage | tạo kèm biến thể; xóa mềm, chặn khi còn tồn hoặc còn ghép sàn |
| DELETE | /variants/{id} | products.manage | |
| GET | /orders, /orders/{id} | orders.view | lọc q, shop_id, platform, status, from, to; chi tiết kèm lịch sử trạng thái |
| GET | /inventory | inventory.view | `low_stock=1` lọc hàng sắp hết |
| GET | /inventory/{id}/history | inventory.view | lịch sử biến động |
| POST | /inventory/adjust | inventory.manage | action: receipt, issue, set, reorder_level |
| GET | /customers, /customers/{id}, /customers/stats | customers.view | khách mới và quay lại |

| GET | /reports/summary, /reports/daily, /reports/products | reports.view | tham số from, to, shop_id, platform (tối đa 366 ngày) |
| GET | /reports/export/daily.csv, /reports/export/orders.csv | reports.view | CSV UTF-8 có BOM, chống formula injection |
| GET | /finance/reconciliation | finance.view | đối soát từng gian hàng + tổng |
| GET | /expenses | finance.view | |
| POST/DELETE | /expenses[/{id}] | finance.manage | chi phí khác, tạm dùng category `advertising` cho quảng cáo |

| GET | /inventory/shortages | inventory.view | dòng hàng của đơn không đủ tồn để giữ/xuất |
| POST | /shops/{id}/inventory-tracking | inventory.manage | bật/tắt theo dõi tồn theo đơn từ một mốc thời gian |
| GET | /integrations | integrations.manage | trạng thái từng gian hàng (không trả token/khóa) |
| POST | /integrations/{id}/connect, /test, /disconnect, /sync | integrations.manage | connect trả `authorization_url`; sync trả 202 và chạy ngầm |
| GET | /integrations/{id}/sync-logs | integrations.manage | |
| GET | /integrations/callback/{platform} | integrations.manage | sàn chuyển hướng trình duyệt về đây (ngoài /api/v1) |
| POST | /webhooks/{platform} | chữ ký sàn | không session/CSRF; sai chữ ký trả 401 |



## 4. Luồng đồng bộ đơn hàng (thiết kế cho bước tích hợp)

```mermaid
flowchart TD
  A[Scheduler / Webhook] --> B{Shop status = connected<br/>và token còn hạn?}
  B -- không --> R[Làm mới token; thất bại thì<br/>đánh dấu expired + cảnh báo]
  B -- có --> C[Mở sync_logs: running]
  C --> D[Gọi API theo cửa sổ thời gian<br/>từ shop_sync_states.last_synced_at]
  D --> E[Phân trang, kiểm soát rate limit, retry có backoff]
  E --> F[Chuẩn hóa dữ liệu thô]
  F --> G[OrderSyncService.upsert<br/>transaction + unique + bỏ qua bản cũ]
  G --> H[Ghi lịch sử trạng thái nếu đổi]
  H --> I[Cập nhật thống kê khách]
  I --> J[Đóng sync_logs, cập nhật shop_sync_states]
```

Lần đầu kết nối: lấy 30 ngày gần nhất theo từng cửa sổ nhỏ, sau đó chạy tăng dần.

## 5. Quyết định còn mở (cần bạn xác nhận ở bước sau)
1. **Tồn kho và đơn hàng (đã chốt, xem mục 7.3):** giữ hàng khi có đơn, nhả hàng khi hủy. Phần xuất kho khi đơn đã giao là đề xuất của mình, có thể tắt bằng `INVENTORY_ISSUE_ON_SHIP=false`; cần bạn xác nhận.
2. **Phân loại khách hàng:** ngưỡng mặc định new / returning (2+ đơn) / loyal (5+ đơn), chỉnh ở `CUSTOMER_LOYAL_ORDERS`.
3. **Dữ liệu cá nhân người mua:** sàn có thể che số điện thoại hoặc địa chỉ; hệ thống chỉ lưu những gì API trả về.

## 6. Quy tắc tính doanh thu và lợi nhuận (ReportService)

- Kỳ báo cáo theo **ngày đặt hàng**, múi giờ ứng dụng. Đơn hợp lệ = không bị hủy.
- **Doanh thu bán hàng** = tổng `subtotal`. **Doanh thu sau hoàn** = bán hàng − giảm giá người bán chịu − hoàn tiền (`orders.refunded_amount`, nguồn duy nhất).
- Giảm giá do sàn tài trợ chỉ hiển thị, không trừ khỏi doanh thu.
- **Tiền thực nhận** (đơn hoàn tất) = doanh thu sau hoàn − phí sàn − phí vận chuyển người bán chịu. Phí vận chuyển lấy từ `orders.shipping_fee_seller`; dòng `platform_fees` loại `shipping_seller` bị bỏ qua để không trừ hai lần.
- **Lợi nhuận tạm tính** = tiền thực nhận − giá vốn − chi phí khác trong kỳ, chỉ trên đơn **đã hoàn tất**. Trả về `null` kèm `profit_blockers` nếu còn dòng hàng chưa có giá vốn hoặc đơn hoàn tất chưa có phí sàn. Không ước lượng.
- Giá vốn lấy từ `cost_price_snapshot` (chốt khi tạo dòng hàng), không đổi khi giá vốn sản phẩm đổi về sau.
- "Lãi gộp" theo SKU = doanh thu SKU − giá vốn, chưa gồm phí sàn, vận chuyển, quảng cáo.
- Giới hạn đã biết: phí trên đơn hoàn hàng sau khi đã hoàn tất không được tính; đơn hoàn hàng thiếu số tiền hoàn sẽ có cảnh báo. Xuất Excel: xem mục 11.

## 7. Khung kết nối Shopee / TikTok Shop

### 7.1 Thành phần
| Thành phần | Vai trò |
|---|---|
| `PlatformConnector` (ShopeeConnector, TikTokConnector) | ký request, OAuth, làm mới token, kiểm tra kết nối, xác thực webhook. Thêm sàn mới = viết thêm một connector |
| `ApiHttp` | retry có backoff với 429/5xx, tôn trọng `Retry-After`, ghi `api_logs` chỉ gồm đường dẫn |
| `ConnectionService` | bắt đầu/hoàn tất ủy quyền, kiểm tra, thu hồi |
| `TokenRefreshService` + `integrations:refresh-tokens` | làm mới token sắp hết hạn (mỗi 30 phút), khóa dòng khi làm mới |
| `SyncService` + `RunSyncJob` + `integrations:sync` | đồng bộ theo cửa sổ 7 ngày, upsert idempotent, ghi `sync_logs` và `shop_sync_states` |
| `WebhookService` | kiểm tra chữ ký, chống trùng, dùng sự kiện như tín hiệu để chạy đồng bộ |
| `OrderFetcher` (interface) | nơi sàn trả đơn đã chuẩn hóa. **Chưa có bản cài đặt thật** (xem 7.4) |

### 7.2 Quy tắc "không giả kết nối"
- Gian hàng chỉ thành `connected` sau khi **đổi token thành công và gọi thử một API chỉ-đọc bằng token đó thành công**. Một trong hai thất bại: trạng thái `error`, token bị xóa.
- Thiếu khóa trong `.env`: không tạo được liên kết ủy quyền, API trả lỗi rõ ràng.
- `state` OAuth dùng một lần, hết hạn sau 10 phút, gắn với người dùng đã bấm Kết nối.
- Token mã hóa bằng `APP_KEY`, không có trong JSON trả về, không có trong log. Lỗi kết nối không dùng thông điệp gốc (có thể chứa URL kèm khóa).
- Lỗi xác thực khi làm mới/đồng bộ: gian hàng chuyển `expired`; lỗi mạng tạm thời: giữ nguyên và thử lại.
- Chữ ký webhook sai hoặc thiếu: trả 401, lưu sự kiện ở trạng thái `ignored` không kèm nội dung, không kích hoạt gì.
- Đồng bộ lỗi một cửa sổ thời gian: không đẩy mốc `last_synced_at` từ đó trở đi, lần sau lấy lại (idempotent nên không trùng).

### 7.3 Tồn kho theo đơn (`StockReservationService`)
| Trạng thái đơn | Tác động |
|---|---|
| pending, processing | giữ hàng (`reserved`) |
| shipped, completed | xuất kho phần đã giữ (nếu `INVENTORY_ISSUE_ON_SHIP=true`), ngược lại chỉ nhả |
| cancelled | nhả hàng |
| returned | nhả phần còn đang giữ; hàng đã xuất không tự nhập lại |

Chỉ áp dụng cho đơn đặt từ `shops.inventory_tracking_from` trở đi; mặc định trống = không đụng tồn kho, để lần đồng bộ 30 ngày lịch sử không làm sai số tồn hiện tại. Quy trình khuyến nghị: kiểm kê tồn, rồi gọi `POST /shops/{id}/inventory-tracking {"enabled": true}`. Thiếu tồn không chặn việc ghi đơn: dòng hàng mang trạng thái `shortage` (xem `/inventory/shortages`) và được thử lại ở lần đồng bộ sau.

### 7.4 Mức độ xác minh (đọc kỹ)
| Hạng mục | Trạng thái |
|---|---|
| Shopee: endpoint auth/token/refresh/get_shop_info, công thức chữ ký, access token 4 giờ, refresh token 30 ngày | Đối chiếu với SDK cộng đồng và hướng dẫn công khai. **Chưa đối chiếu tài liệu chính thức, chưa gọi thử thật** |
| TikTok Shop: host auth/API, token get/refresh, `/authorization/202309/shops`, công thức chữ ký, header `x-tts-access-token`, mốc hết hạn dạng epoch | Như trên |
| Chữ ký webhook của cả hai sàn, và việc Shopee giữ nguyên `state` trong redirect URL | **Giả định chưa kiểm chứng**; sai thì webhook bị từ chối (an toàn), polling vẫn chạy |
| Lấy danh sách/chi tiết đơn, sản phẩm, tồn kho, tài chính từ sàn | **Chưa viết.** `orderFetcher()` trả `null`, giao diện và API báo "chưa hỗ trợ". Cần xác minh từng trường dữ liệu từ tài liệu chính thức rồi mới ánh xạ |
| TikTok Marketing API (quảng cáo) | Ngoài phạm vi; cần quyền riêng. Tạm nhập chi phí quảng cáo thủ công/CSV |

Trước khi dùng thật: kiểm thử bằng sandbox của Shopee và gian hàng thử của TikTok, đối chiếu từng endpoint với tài liệu chính thức.

### 7.5 Vận hành
```
# .env: SHOPEE_*, TIKTOK_*, QUEUE_CONNECTION=database, APP_URL=https://ten-mien-cua-ban
php artisan queue:work --tries=3          # chạy bằng Supervisor/systemd
* * * * * cd /duong-dan && php artisan schedule:run >> /dev/null 2>&1
```
URL cần đăng ký ở sàn: callback `https://ten-mien/integrations/callback/shopee` (và `tiktok_shop`), webhook `https://ten-mien/webhooks/shopee` (và `tiktok_shop`). Cần HTTPS.

## 8. Giao diện (Blade + JavaScript)

Giữ nguyên phong cách prototype: sidebar navy, thanh trên có bộ lọc thời gian, thẻ KPI, bảng, màu Shopee/TikTok, giao diện sáng/tối, bot chibi góc trái. Khác biệt duy nhất: mọi số liệu lấy từ `/api/v1`, không còn dữ liệu mẫu.

```
resources/views/layouts/app.blade.php      khung chung (menu theo quyền, bộ lọc thời gian, bot)
resources/views/pages/*.blade.php          mỗi trang một view mỏng
public/assets/css/app.css                  CSS từ prototype + modal, toast, tab, form
public/assets/js/core.js                   gọi API (CSRF), định dạng, modal, toast, biểu đồ, bộ lọc thời gian
public/assets/js/pages/*.js                mỗi trang một file: dashboard, orders, products, inventory, customers,
                                           ads, finance, daily, alerts, integrations
public/assets/js/bot.js                    bot chibi
app/Support/Menu.php                       danh mục trang + quyền (dùng cho menu, route, trang chủ)
```

| Trang | Dữ liệu | Ghi chú |
|---|---|---|
| Tổng quan | reports/summary, daily, finance/reconciliation, reports/products, inventory | lợi nhuận hiện "Chưa đủ dữ liệu" kèm lý do khi thiếu giá vốn/phí |
| Đơn hàng | orders, orders/{id} | lọc, phân trang, chi tiết kèm lịch sử trạng thái, xuất CSV |
| Sản phẩm | products (CRUD), reports/products | form nhiều biến thể, giá vốn được để trống |
| Kho hàng | inventory, shortages, history, adjust | nhập, xuất, kiểm kê, ngưỡng cảnh báo |
| Khách hàng | customers, stats | |
| Quảng cáo | expenses (nhóm advertising) | ghi rõ CHƯA KẾT NỐI quảng cáo; không có CTR/ROAS giả |
| Tài chính | finance/reconciliation, expenses | đối soát từng gian hàng, thêm/xóa chi phí |
| Báo cáo ngày | reports/daily | xuất CSV |
| Cảnh báo | summary, daily, inventory, integrations | tính từ số liệu thật; ngưỡng lưu trên trình duyệt |
| Kết nối sàn | integrations/* | trạng thái, kết nối, kiểm tra, thu hồi, nhật ký, bật theo dõi tồn |

Phân quyền giao diện: menu và nút chỉ hiện khi người dùng có quyền, nhưng quyền thật được kiểm ở backend cho từng route và từng API.
Bot chibi chỉ hiện với người có quyền `reports.view`; nó đánh giá ngày hôm nay từ số liệu thật. **Trò chuyện AI chưa khả dụng** vì module AI chưa viết ở backend, ô nhập bị khóa và ghi rõ như vậy.

Những mục prototype có nhưng bản chính thức chưa có: trang cài đặt hệ thống riêng (đổi giao diện sáng/tối nằm ở thanh trên). Quản lý danh mục và người dùng: xem mục 10.

## 9. Trợ lý AI (backend)

```mermaid
sequenceDiagram
  participant UI as Bot (bot.js)
  participant API as AiController
  participant S as AiAssistantService
  participant M as Anthropic API
  participant T as AiToolbox
  UI->>API: POST /api/v1/ai/chat (session + CSRF)
  API->>S: chat(user, conversation, message)
  loop tối đa 6 vòng
    S->>M: messages + tools (khóa API chỉ ở backend)
    M-->>S: tool_use
    S->>T: execute(tool, input) [kiểm quyền, kiểm tham số]
    T-->>S: số liệu từ ReportService / database
  end
  M-->>S: câu trả lời cuối
  S-->>API: lưu ai_conversations/ai_messages
  API-->>UI: reply + tên công cụ đã dùng
```

| Công cụ | Quyền cần | Nguồn số liệu |
|---|---|---|
| get_business_summary | reports.view | ReportService::summary |
| get_daily_metrics | reports.view | ReportService::daily (tối đa 62 dòng) |
| get_top_products | reports.view | ReportService::topProducts |
| project_month_end_revenue | reports.view | trung bình ngày × số ngày trong tháng, tính ở máy chủ |
| get_inventory_status | inventory.view/manage | bảng inventories, order_items |
| get_connection_status | integrations.manage | shops, shop_sync_states (không có token) |

**Chống bịa số liệu:** mô hình không có số liệu nào ngoài kết quả công cụ; system prompt buộc phải gọi công cụ, nêu khoảng thời gian, nói rõ khi `profit = null` (chưa đủ dữ liệu) và không khẳng định nguyên nhân khi thiếu bằng chứng. Dự báo cuối tháng do máy chủ tính, mô hình chỉ diễn giải.
**An toàn:** khóa API chỉ đọc từ `.env`, không trả ra giao diện, không ghi log, lỗi trả thông điệp chung; công cụ chỉ-đọc và lọc theo quyền; kết quả công cụ được coi là dữ liệu (chống chèn chỉ dẫn qua tên sản phẩm); mỗi hội thoại chỉ chủ sở hữu truy cập được (người khác nhận 404); giới hạn 20 yêu cầu/phút và 2000 ký tự mỗi câu hỏi; tối đa 6 vòng gọi công cụ.
**API:** `GET /ai/status`, `POST /ai/chat`, `GET /ai/conversations`, `GET|DELETE /ai/conversations/{id}` (quyền `ai.use`: chủ sở hữu và quản lý).
**Cấu hình:** `ANTHROPIC_API_KEY`, `AI_MODEL` (mặc định `claude-sonnet-5-5`), `AI_MAX_TOKENS`. Để trống khóa thì chat tắt và bot hiển thị rõ lý do.
**Giới hạn và mức xác minh:**
- Test dùng `Http::fake` để kiểm tra định dạng request/response, vòng gọi công cụ, phân quyền, cô lập hội thoại, giới hạn vòng lặp và không lộ khóa. **Chưa gọi thử với khóa thật**: định dạng theo Messages API (`x-api-key`, `anthropic-version: 2023-06-01`, `tools`, `tool_use`/`tool_result`) và tên mô hình mặc định cần bạn xác nhận khi có khóa.
- Chưa có phản hồi theo luồng (streaming), chưa dùng bảng `ai_analysis_histories`, chưa có dữ liệu quảng cáo nên trợ lý không đưa số liệu quảng cáo.
- Mỗi câu hỏi tốn token của tài khoản Anthropic của bạn; hãy theo dõi chi phí.

## 10. Quản lý người dùng và danh mục

**Người dùng** (trang `/users`, quyền `users.manage`, mặc định chỉ chủ sở hữu): thêm, sửa tên/email/vai trò, đặt lại mật khẩu, khóa/mở khóa.
- Mật khẩu tối thiểu 10 ký tự, được băm; API không bao giờ trả mật khẩu hay `remember_token`.
- Không xóa cứng tài khoản, chỉ khóa, để giữ lịch sử thao tác.
- Khóa, đổi mật khẩu hoặc đổi vai trò sẽ xóa mọi phiên đăng nhập của người đó (bảng `sessions`) và làm mới `remember_token`, nên có hiệu lực ngay.
- Không tự khóa hoặc tự đổi vai trò của chính mình; luôn phải còn ít nhất một chủ sở hữu đang hoạt động (kể cả khi thao tác bởi người có quyền `users.manage` nhưng không phải chủ sở hữu).

**Danh mục sản phẩm** (`/api/v1/categories`, xem: `products.view`, sửa: `products.manage`): có danh mục cha/con (chặn vòng lặp), slug ASCII tự sinh và tự tránh trùng. Xóa danh mục không xóa sản phẩm: sản phẩm về "Chưa phân loại". Trang Sản phẩm có chọn danh mục trong form, lọc theo danh mục và hộp quản lý danh mục.

| Method | Đường dẫn | Quyền |
|---|---|---|
| GET, POST | /users | users.manage |
| PUT | /users/{id} | users.manage |
| GET | /roles | users.manage |
| GET | /categories | products.view hoặc products.manage |
| POST, PUT, DELETE | /categories[/{id}] | products.manage |

## 11. Xuất Excel (.xlsx)

| Đường dẫn | Quyền | Nội dung |
|---|---|---|
| `GET /api/v1/reports/export/daily.xlsx` | reports.view | báo cáo theo ngày (cùng cột với CSV) |
| `GET /api/v1/reports/export/orders.xlsx` | reports.view | danh sách đơn hàng, ghi theo luồng (không nạp hết vào bộ nhớ) |
| `GET /api/v1/finance/reconciliation.xlsx` | finance.view | đối soát từng gian hàng và tổng |

Cùng tham số `from`, `to`, `platform`, `shop_id` như các API báo cáo (tối đa 366 ngày). Số tiền và số lượng được ghi là **số** (định dạng `#,##0`), lợi nhuận thiếu dữ liệu ghi "Chưa đủ dữ liệu".
Thư viện: `openspout/openspout ^4.28` (cần ext-zip, ext-xmlreader, ext-dom). `composer.json` đặt `config.platform.php = 8.2.0` để kết quả cài đặt giống nhau trên PHP 8.2 và 8.3.

**Bảo mật (đã kiểm chứng khi chạy thật):** OpenSpout tự coi chuỗi bắt đầu bằng `=` là công thức khi dùng `Cell::fromValue()`. Vì vậy `XlsxExport` tạo mọi chuỗi bằng `StringCell` (lưu dạng `inlineStr`), nên tên sản phẩm/khách hàng như `=HYPERLINK(...)` luôn là văn bản. Có test kiểm tra file không chứa thẻ `<f>`.

## 12. Ảnh sản phẩm, thiết lập lần đầu, sao lưu

**Ảnh sản phẩm (lưu trên ổ đĩa máy chủ):** `POST /api/v1/products/{id}/images` (multipart, trường `image`), `PUT /api/v1/images/{id}/primary`, `DELETE /api/v1/images/{id}` (quyền `products.manage`); xem ảnh qua `GET /media/products/{id}` (cần đăng nhập và quyền xem sản phẩm).
- Lưu ở disk `local` (`storage/app/private/product-images/{sản phẩm}/{uuid}.{jpg|png|webp}`), **không có thư mục công khai** và không cần `storage:link` (chạy được trên Windows không có quyền tạo symlink).
- Chỉ nhận JPG/PNG/WebP, kiểm tra theo **nội dung tệp** (không tin phần mở rộng), tối đa 3 MB và 6000×6000 px, tối đa 8 ảnh mỗi sản phẩm. Không nhận SVG (có thể chứa script). Tên tệp do người dùng gửi không được dùng.
- Khi phục vụ: đúng `Content-Type`, `X-Content-Type-Options: nosniff`, CSP `sandbox`.
- Xóa ảnh xóa luôn tệp; ảnh chính tự chuyển sang ảnh kế tiếp. Giới hạn: chưa tạo ảnh thu nhỏ, chưa tự xóa tệp khi xóa mềm sản phẩm.

**Thiết lập lần đầu:** khi `ALLOW_WEB_SETUP=true` và database chưa có người dùng, `/login` chuyển tới `/setup` để tạo chủ sở hữu (mật khẩu tối thiểu 10 ký tự), đồng thời nạp vai trò, quyền, nền tảng và kho mặc định. Có người dùng rồi thì `/setup` tự đóng. Mặc định **tắt** để máy chủ công khai không bị tạo tài khoản trái phép.
**`php artisan app:bootstrap`:** chạy migration và nạp dữ liệu cấu hình (idempotent, không tạo người dùng), dùng mỗi lần khởi động bản cài.
**`php artisan app:backup`:** sao lưu SQLite bằng `VACUUM INTO` (bản chụp nhất quán khi đang chạy), giữ 14 bản mới nhất; lịch tự chạy lúc 02:00 hằng ngày khi dùng SQLite. Với MySQL dùng `mysqldump`. Sao lưu **chưa** bao gồm thư mục ảnh: hãy sao chép cả thư mục dữ liệu.

