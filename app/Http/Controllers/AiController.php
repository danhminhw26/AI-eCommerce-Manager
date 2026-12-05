<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Services\Ai\AiAssistantService;
use App\Services\Ai\AiException;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(private AiAssistantService $ai)
    {
    }

    public function status()
    {
        return ['enabled' => $this->ai->isConfigured()];   // không trả khóa hay tên mô hình
    }

    public function chat(Request $r)
    {
        $d = $r->validate(['message' => ['required', 'string', 'max:2000'], 'conversation_id' => ['nullable', 'integer']]);
        $conversation = isset($d['conversation_id']) ? $this->owned($r, (int) $d['conversation_id']) : null;
        try {
            $res = $this->ai->chat($r->user(), $conversation, $d['message']);
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
        return ['conversation_id' => $res['conversation']->id, 'reply' => $res['reply'], 'tools_used' => $res['tools_used']];
    }

    public function conversations(Request $r)
    {
        return AiConversation::where('user_id', $r->user()->id)->latest('updated_at')->paginate(20, ['id', 'title', 'updated_at']);
    }

    public function show(Request $r, int $conversation)
    {
        return $this->owned($r, $conversation)->load('messages:id,conversation_id,role,content,created_at');
    }

    public function destroy(Request $r, int $conversation)
    {
        $this->owned($r, $conversation)->delete();
        return response()->noContent();
    }

    /** Chỉ chủ hội thoại mới truy cập được; người khác nhận 404 (không lộ sự tồn tại). */
    private function owned(Request $r, int $id): AiConversation
    {
        return AiConversation::where(['id' => $id, 'user_id' => $r->user()->id])->firstOrFail();
    }
}
