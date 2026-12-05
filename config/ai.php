<?php

return [
    // Khóa API chỉ đọc từ .env, chỉ dùng ở backend, không bao giờ đưa ra giao diện hay log.
    'api_key' => env('ANTHROPIC_API_KEY'),
    'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
    'version' => '2023-06-01',
    // Tên mô hình đặt ở .env để đổi mà không sửa mã. Giá trị mặc định chưa được gọi thử với khóa thật.
    'model' => env('AI_MODEL', 'claude-sonnet-5-5'),
    'max_tokens' => (int) env('AI_MAX_TOKENS', 1500),
    'timeout' => 60,
    'retry_sleep_ms' => 800,
    'max_tool_rounds' => 6,     // số lần tối đa mô hình được gọi công cụ trong một câu hỏi
    'history_messages' => 12,   // số tin nhắn gần nhất của hội thoại được gửi lại
];
