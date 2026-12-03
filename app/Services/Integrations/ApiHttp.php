<?php

namespace App\Services\Integrations;

use App\Models\ApiLog;
use App\Models\Shop;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Gọi HTTP tới sàn: retry có backoff khi 429/5xx, tôn trọng Retry-After, ghi api_logs.
 * Chỉ ghi ĐƯỜNG DẪN (không query, body, header) để token/secret không bao giờ vào log.
 */
class ApiHttp
{
    public function send(?Shop $shop, string $method, string $url, array $query = [], ?string $jsonBody = null, array $headers = []): array
    {
        $max = 3;
        $sleepMs = (int) config('ecommerce.sync.retry_sleep_ms', 400);
        $res = null;
        for ($attempt = 1; $attempt <= $max; $attempt++) {
            $t0 = microtime(true);
            try {
                $req = Http::withHeaders($headers)->timeout(20)->acceptJson();
                $options = ['query' => $query];
                if ($jsonBody !== null) {
                    $req = $req->withBody($jsonBody, 'application/json');
                }
                $res = $req->send($method, $url, $options);
            } catch (ConnectionException) {
                // Không dùng message gốc: có thể chứa URL kèm tham số bí mật.
                $this->log($shop, $method, $url, null, $t0, 'Lỗi kết nối');
                if ($attempt === $max) {
                    throw new IntegrationException('Không kết nối được tới máy chủ của sàn, hãy thử lại sau.');
                }
                usleep($sleepMs * 1000 * $attempt);
                continue;
            }
            $this->log($shop, $method, $url, $res->status(), $t0, $res->successful() ? null : 'HTTP ' . $res->status(), $res->header('x-request-id') ?: null);
            if (($res->status() === 429 || $res->serverError()) && $attempt < $max) {
                $retryAfter = (int) $res->header('Retry-After');
                usleep(($retryAfter > 0 ? min($retryAfter, 5) * 1000 : $sleepMs * $attempt) * 1000);
                continue;
            }
            break;
        }
        return ['status' => $res->status(), 'body' => $res->json() ?? []];
    }

    private function log(?Shop $shop, string $method, string $url, ?int $status, float $t0, ?string $error, ?string $requestId = null): void
    {
        ApiLog::create([
            'shop_id' => $shop?->id, 'direction' => 'outbound', 'method' => $method,
            'endpoint' => Str::limit((string) parse_url($url, PHP_URL_PATH), 250, ''),
            'status_code' => $status, 'duration_ms' => (int) ((microtime(true) - $t0) * 1000),
            'request_id' => $requestId ? Str::limit($requestId, 100, '') : null, 'error' => $error,
        ]);
    }
}
