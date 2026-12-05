<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Gọi Anthropic Messages API. Không ghi log nội dung request/response; lỗi trả về thông điệp chung. */
class AnthropicClient
{
    public function isConfigured(): bool
    {
        return filled(config('ai.api_key'));
    }

    public function complete(array $payload): array
    {
        if (!$this->isConfigured()) {
            throw new AiException('Chưa cấu hình ANTHROPIC_API_KEY trên máy chủ.', 503);
        }
        $sleep = (int) config('ai.retry_sleep_ms', 800) * 1000;
        $res = null;
        for ($i = 1; $i <= 2; $i++) {
            try {
                $res = Http::withHeaders(['x-api-key' => config('ai.api_key'), 'anthropic-version' => config('ai.version')])
                    ->timeout((int) config('ai.timeout', 60))->acceptJson()->asJson()
                    ->post(rtrim(config('ai.base_url'), '/') . '/v1/messages', $payload);
            } catch (ConnectionException) {
                if ($i < 2) {
                    usleep($sleep);
                    continue;
                }
                throw new AiException('Không kết nối được dịch vụ AI, hãy thử lại sau.', 502);
            }
            if (($res->status() === 429 || $res->serverError()) && $i < 2) {
                usleep($sleep);
                continue;
            }
            break;
        }
        $s = $res->status();
        if ($s === 401 || $s === 403) {
            throw new AiException('Dịch vụ AI từ chối khóa API, hãy kiểm tra ANTHROPIC_API_KEY.', 502);
        }
        if ($s === 429) {
            throw new AiException('Dịch vụ AI đang quá tải, hãy thử lại sau ít phút.', 503);
        }
        if ($s >= 400) {
            throw new AiException("Dịch vụ AI trả về lỗi ($s).", 502);
        }
        return $res->json() ?? [];
    }
}
