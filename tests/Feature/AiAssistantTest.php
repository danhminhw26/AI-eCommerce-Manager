<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Ai\AiToolbox;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.api_key' => 'test-key', 'ai.retry_sleep_ms' => 0, 'ai.max_tool_rounds' => 6, 'ai.model' => 'test-model']);
        $this->seed(RolePermissionSeeder::class);
        $this->owner = $this->userWithRole('owner');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userWithRole(string $role): User
    {
        $u = User::create(['name' => $role, 'email' => "$role@example.test", 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    private function text(string $t, string $stop = 'end_turn'): array
    {
        return ['id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'text', 'text' => $t]], 'stop_reason' => $stop];
    }

    private function toolUse(string $name, array $input, string $id = 'tu_1'): array
    {
        return ['id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'stop_reason' => 'tool_use',
            'content' => [['type' => 'text', 'text' => 'Để mình tra dữ liệu.'], ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]]];
    }

    private function fakeSequence(array ...$responses): void
    {
        $seq = Http::sequence();
        foreach ($responses as $r) {
            $seq->push($r);
        }
        Http::fake(['api.anthropic.com/*' => $seq]);
    }

    private function shop(): Shop
    {
        $p = Platform::create(['code' => 'shopee', 'name' => 'Shopee']);
        return Shop::create(['platform_id' => $p->id, 'name' => 'S', 'status' => 'pending']);
    }

    private function sentBodies(): array
    {
        return array_map(fn ($pair) => json_decode($pair[0]->body(), true), Http::recorded()->all());
    }

    public function test_status_reports_whether_key_is_configured(): void
    {
        $this->actingAs($this->owner)->getJson('/api/v1/ai/status')->assertOk()->assertExactJson(['enabled' => true]);
        config(['ai.api_key' => null]);
        $this->actingAs($this->owner)->getJson('/api/v1/ai/status')->assertOk()->assertExactJson(['enabled' => false]);
    }

    public function test_chat_without_api_key_returns_clear_error(): void
    {
        config(['ai.api_key' => null]);
        Http::fake();
        $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'Xin chào'])->assertStatus(503)
            ->assertJsonPath('message', 'Chưa cấu hình ANTHROPIC_API_KEY trên máy chủ.');
        Http::assertNothingSent();
    }

    public function test_plain_reply_is_returned_and_saved_and_request_is_well_formed(): void
    {
        $this->fakeSequence($this->text('Chào bạn!'));
        $res = $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'Xin chào'])->assertOk();
        $res->assertJsonPath('reply', 'Chào bạn!')->assertJsonPath('tools_used', []);

        $this->assertSame(1, AiConversation::count());
        $this->assertSame(['user', 'assistant'], AiConversation::first()->messages()->orderBy('id')->pluck('role')->all());

        Http::assertSent(function (Request $r) {
            $b = $r->data();
            return $r->url() === 'https://api.anthropic.com/v1/messages'
                && $r->header('x-api-key') === ['test-key'] && $r->header('anthropic-version') === ['2023-06-01']
                && $b['model'] === 'test-model' && str_contains($b['system'], now()->format('Y-m-d'))
                && collect($b['tools'])->pluck('name')->contains('get_business_summary')
                && $b['messages'] === [['role' => 'user', 'content' => 'Xin chào']];
        });
    }

    public function test_tool_loop_feeds_real_database_numbers_back_to_the_model(): void
    {
        $shop = $this->shop();
        Order::create(['shop_id' => $shop->id, 'platform_order_id' => 'O1', 'status' => 'completed', 'subtotal' => 300000, 'total_amount' => 300000, 'ordered_at' => '2026-11-10 10:00:00']);
        $this->fakeSequence(
            $this->toolUse('get_business_summary', ['from' => '2026-11-01', 'to' => '2026-11-30']),
            $this->text('Doanh thu tháng 11 là 300.000 ₫.'),
        );
        $res = $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'Doanh thu tháng 11?'])->assertOk();
        $res->assertJsonPath('tools_used', ['get_business_summary']);

        $bodies = $this->sentBodies();
        $this->assertCount(2, $bodies);
        $last = end($bodies['1']['messages']);
        $this->assertSame('tool_result', $last['content'][0]['type']);
        $this->assertSame('tu_1', $last['content'][0]['tool_use_id']);
        $this->assertStringContainsString('"gross_sales":300000', $last['content'][0]['content']);
        $this->assertSame('assistant', $bodies[1]['messages'][1]['role']);   // lượt gọi công cụ được gửi lại nguyên vẹn
        $this->assertSame('get_business_summary', AiConversation::first()->messages()->where('role', 'assistant')->value('tool_calls')[0]['name']);
    }

    public function test_empty_tool_input_is_sent_back_as_json_object(): void
    {
        $this->fakeSequence($this->toolUse('get_inventory_status', []), $this->text('Xong'));
        $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'Tồn kho?'])->assertOk();
        $second = Http::recorded()->all()[1][0]->body();
        $this->assertStringContainsString('"input":{}', $second);
    }

    public function test_tool_input_errors_are_returned_to_the_model_not_thrown(): void
    {
        $this->fakeSequence($this->toolUse('get_business_summary', ['from' => '2026-13-45']), $this->text('Mình sẽ thử lại.'));
        $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'x'])->assertOk();
        $bodies = $this->sentBodies();
        $this->assertStringContainsString('Ngày không hợp lệ', end($bodies[1]['messages'])['content'][0]['content']);
    }

    public function test_tool_rounds_are_capped(): void
    {
        config(['ai.max_tool_rounds' => 2]);
        Http::fake(['api.anthropic.com/*' => Http::response($this->toolUse('get_inventory_status', []))]);
        $res = $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'lặp mãi'])->assertOk();
        $this->assertStringContainsString('chưa hoàn tất', $res->json('reply'));
        Http::assertSentCount(2);
    }

    public function test_api_key_never_leaks_in_error_responses(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key test-key']], 401)]);
        $res = $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'x'])->assertStatus(502);
        $this->assertStringNotContainsString('test-key', $res->getContent());
        $this->assertSame(0, AiConversation::count());   // lỗi thì không lưu hội thoại dở dang
    }

    public function test_follow_up_message_includes_previous_turns(): void
    {
        $this->fakeSequence($this->text('Câu trả lời 1'), $this->text('Câu trả lời 2'));
        $id = $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'Câu hỏi 1'])->json('conversation_id');
        $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'Câu hỏi 2', 'conversation_id' => $id])->assertOk();
        $msgs = $this->sentBodies()[1]['messages'];
        $this->assertSame(['Câu hỏi 1', 'Câu trả lời 1', 'Câu hỏi 2'], array_column($msgs, 'content'));
    }

    public function test_conversations_are_private_to_their_owner(): void
    {
        $this->fakeSequence($this->text('ok'));
        $id = $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => 'bí mật'])->json('conversation_id');
        $other = $this->userWithRole('manager');
        $this->actingAs($other)->getJson("/api/v1/ai/conversations/$id")->assertNotFound();
        $this->actingAs($other)->postJson('/api/v1/ai/chat', ['message' => 'x', 'conversation_id' => $id])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/ai/conversations/$id")->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/ai/conversations')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->owner)->getJson("/api/v1/ai/conversations/$id")->assertOk()->assertJsonCount(2, 'messages');
    }

    public function test_users_without_ai_permission_are_rejected(): void
    {
        Http::fake();
        foreach (['staff', 'viewer'] as $role) {
            $this->actingAs($this->userWithRole($role))->postJson('/api/v1/ai/chat', ['message' => 'x'])->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_message_is_validated(): void
    {
        Http::fake();
        $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', [])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson('/api/v1/ai/chat', ['message' => str_repeat('a', 2001)])->assertUnprocessable();
    }

    // ---- bộ công cụ ----
    public function test_tools_are_filtered_by_permissions(): void
    {
        $box = app(AiToolbox::class);
        $names = fn (User $u) => array_column($box->definitions($u), 'name');
        $this->assertContains('get_connection_status', $names($this->owner));
        $viewer = $this->userWithRole('viewer');
        $this->assertContains('get_business_summary', $names($viewer));
        $this->assertNotContains('get_connection_status', $names($viewer));
        $this->assertSame(['get_inventory_status'], $names($this->userWithRole('staff')));   // nhân viên chỉ có quyền xem kho
        $this->assertSame(['error' => 'Công cụ không khả dụng: get_connection_status'], $box->execute($viewer, 'get_connection_status', []));
    }

    public function test_tool_schemas_are_valid_for_the_api(): void
    {
        foreach (app(AiToolbox::class)->definitions($this->owner) as $d) {
            $json = json_encode($d['input_schema']);
            $this->assertStringContainsString('"type":"object"', $json);
            $this->assertStringContainsString('"properties":{', $json, $d['name'] . ': properties phải là object JSON');
        }
    }

    public function test_month_end_projection_is_deterministic(): void
    {
        Carbon::setTestNow('2026-11-10 12:00:00');
        $shop = $this->shop();
        foreach ([['A', '2026-11-02', 'completed'], ['B', '2026-11-05', 'processing'], ['C', '2026-11-09', 'completed'], ['D', '2026-11-09', 'cancelled']] as [$id, $d, $st]) {
            Order::create(['shop_id' => $shop->id, 'platform_order_id' => $id, 'status' => $st, 'subtotal' => 100000, 'total_amount' => 100000, 'ordered_at' => "$d 10:00:00"]);
        }
        $r = app(AiToolbox::class)->execute($this->owner, 'project_month_end_revenue', []);
        $this->assertSame([300000, 10, 30, 30000, 900000], [$r['revenue_so_far'], $r['elapsed_days'], $r['days_in_month'], $r['avg_per_day'], $r['projected_gross_sales']]);
    }

    public function test_date_range_over_a_year_is_rejected_by_tool(): void
    {
        $r = app(AiToolbox::class)->execute($this->owner, 'get_business_summary', ['from' => '2024-01-01', 'to' => '2026-01-01']);
        $this->assertSame('Khoảng thời gian tối đa 366 ngày.', $r['error']);
    }
}
