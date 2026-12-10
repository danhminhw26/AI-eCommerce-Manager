<?php

return [
    // Khóa ứng dụng của sàn: chỉ đọc từ .env, không bao giờ đưa ra frontend. Để trống = chưa cấu hình.
    'shopee' => [
        'partner_id' => env('SHOPEE_PARTNER_ID'),
        'partner_key' => env('SHOPEE_PARTNER_KEY'),
        'redirect_url' => env('SHOPEE_REDIRECT_URL'),   // ví dụ https://domain/integrations/callback/shopee
        'sandbox' => (bool) env('SHOPEE_SANDBOX', true),
        'hosts' => [
            'production' => 'https://partner.shopeemobile.com',
            'sandbox' => 'https://partner.test-stable.shopeemobile.com',
        ],
    ],
    'tiktok_shop' => [
        'app_key' => env('TIKTOK_APP_KEY'),
        'app_secret' => env('TIKTOK_APP_SECRET'),
        'service_id' => env('TIKTOK_SERVICE_ID'),
        'auth_host' => 'https://auth.tiktok-shops.com',
        'api_host' => 'https://open-api.tiktokglobalshop.com',
        'authorize_url' => 'https://services.tiktokshop.com/open/authorize',
    ],
    // Trang /setup tạo tài khoản chủ sở hữu đầu tiên khi database còn trống. Mặc định TẮT (an toàn cho máy chủ công khai);
    // bản cài trên Windows bật để người dùng không cần sửa file .env.
    'setup' => ['allow_web' => (bool) env('ALLOW_WEB_SETUP', false)],
    'customer' => ['loyal_orders' => (int) env('CUSTOMER_LOYAL_ORDERS', 5)],
    'inventory' => [
        // true: đơn shipped/completed xuất kho; false: chỉ nhả phần đã giữ (kho do bạn tự cập nhật).
        'issue_on_ship' => (bool) env('INVENTORY_ISSUE_ON_SHIP', true),
    ],
    'sync' => [
        'initial_days' => 30,        // lịch sử lấy lần đầu
        'window_days' => 7,          // chia nhỏ khoảng thời gian mỗi lần gọi
        'overlap_minutes' => 10,     // lùi mốc để không sót đơn đổi trạng thái sát giờ
        'refresh_before_minutes' => 60,
        'retry_sleep_ms' => 400,
    ],
];
