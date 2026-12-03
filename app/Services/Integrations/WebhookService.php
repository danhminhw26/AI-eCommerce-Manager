<?php

namespace App\Services\Integrations;

use App\Jobs\RunSyncJob;
use App\Models\Platform;
use App\Models\Shop;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;

/**
 * Nhận webhook: kiểm tra chữ ký, chống xử lý trùng, rồi chỉ dùng sự kiện như TÍN HIỆU để chạy đồng bộ
 * tăng dần (không tin nội dung payload để ghi dữ liệu). Chữ ký sai => lưu để truy vết nhưng không xử lý.
 */
class WebhookService
{
    /** @return array{event:WebhookEvent,valid:bool} */
    public function receive(string $platformCode, string $rawBody, array $headers, string $url): array
    {
        $platform = Platform::where('code', $platformCode)->firstOrFail();
        $connector = ConnectorFactory::code($platformCode);
        $payload = json_decode($rawBody, true);
        $payload = is_array($payload) ? $payload : [];
        $valid = $connector->verifyWebhook($rawBody, $headers, $url);
        $ref = $connector->webhookShopRef($payload);
        $shop = $ref ? Shop::where(['platform_id' => $platform->id, 'platform_shop_id' => $ref])->first() : null;
        $key = hash('sha256', $rawBody);

        try {
            $event = WebhookEvent::create([
                'platform_id' => $platform->id, 'shop_id' => $shop?->id,
                'event_type' => substr((string) ($payload['type'] ?? $payload['code'] ?? 'unknown'), 0, 80),
                'event_key' => $key, 'payload' => $valid ? $payload : [], 'signature_valid' => $valid,
                'status' => $valid ? 'received' : 'ignored', 'error' => $valid ? null : 'Chữ ký không hợp lệ',
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {   // giao lại cùng một nội dung: đã xử lý, trả OK
                return ['event' => WebhookEvent::where(['platform_id' => $platform->id, 'event_key' => $key])->firstOrFail(), 'valid' => $valid];
            }
            throw $e;
        }

        if ($valid && $shop && $shop->status === 'connected' && $connector->orderFetcher()) {
            RunSyncJob::dispatch($shop->id, 'orders', 'incremental');
            $event->update(['status' => 'processed', 'processed_at' => now()]);
        }
        return ['event' => $event, 'valid' => $valid];
    }
}
