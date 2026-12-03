<?php

namespace App\Services\Integrations;

use RuntimeException;

/** Lỗi tích hợp với thông điệp an toàn để hiển thị cho người dùng (không chứa token, khóa, URL có tham số). */
class IntegrationException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $authFailure = false)
    {
        parent::__construct($message);
    }
}
