<?php

namespace App\Services\Ai;

use RuntimeException;

/** Lỗi của module AI với thông điệp an toàn để hiển thị (không chứa khóa API hay nội dung phản hồi gốc). */
class AiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502)
    {
        parent::__construct($message);
    }
}
