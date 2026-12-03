<?php

namespace App\Http\Controllers;

use App\Services\Integrations\WebhookService;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function handle(Request $r, string $platform, WebhookService $svc)
    {
        abort_unless(in_array($platform, ['shopee', 'tiktok_shop'], true), 404);
        // URL dùng cho chữ ký: không kèm query string.
        $url = $r->url();
        $res = $svc->receive($platform, $r->getContent(), $r->headers->all(), $url);
        return response()->json(['received' => true], $res['valid'] ? 200 : 401);
    }
}
