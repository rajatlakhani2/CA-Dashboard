<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Meeting;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MeetingWhatsappAiTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'Asia/Kolkata'));
        $org = Organization::create(['name' => 'AI Firm', 'slug' => 'aifirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $this->partner = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->client = Client::create(['client_code' => 'A-1', 'name' => 'Delta Pvt Ltd', 'pan' => 'DELTA1234D', 'status' => Client::STATUS_ACTIVE, 'category' => 'A',
            'approval_status' => Client::APPROVAL_APPROVED, 'primary_contact_name' => 'Mehul', 'primary_contact_phone' => '9825022222', 'organization_id' => $org->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function meeting(): Meeting
    {
        return Meeting::create(['client_id' => $this->client->id, 'user_id' => $this->partner->id, 'created_by' => $this->partner->id, 'title' => 'Tax planning',
            'starts_at' => '2026-12-04 15:00', 'ends_at' => '2026-12-04 16:00', 'location' => 'https://meet.google.com/abc', 'remind_minutes' => 30, 'status' => 'scheduled']);
    }

    public function test_booking_with_whatsapp_returns_message_and_marking_done_and_sent_works(): void
    {
        $res = $this->actingAs($this->partner)->postJson(route('meetings.store'), [
            'client_id' => $this->client->id, 'title' => 'Tax planning', 'date' => '2026-12-04', 'start_time' => '15:00', 'end_time' => '16:00',
            'location' => 'https://meet.google.com/abc', 'remind_minutes' => 30, 'user_id' => $this->partner->id, 'whatsapp_client' => true,
        ])->assertOk();
        $wa = $res->json('whatsapp');
        $this->assertSame('919825022222', $wa['phone']);
        $this->assertStringContainsString('Dear Mehul', $wa['en']);
        $this->assertStringContainsString('Join: https://meet.google.com/abc', $wa['en']);
        $this->assertStringContainsString('ડિસેમ્બર', $wa['gu']);

        $m = Meeting::firstOrFail();
        $this->actingAs($this->partner)->postJson($wa['mark_url'])->assertOk();
        $this->assertNotNull($m->fresh()->client_whatsapp_at);

        $this->actingAs($this->partner)->get(route('tasks.my-day'))->assertOk()->assertSee('✓ Done')->assertSee('Client reminded');
        $this->actingAs($this->partner)->patchJson(route('meetings.status', $m), ['status' => 'done'])->assertOk();
        $this->assertSame('done', $m->fresh()->status);
        $this->actingAs($this->partner)->get(route('meetings.edit', $m))->assertOk()->assertSee('Undo done');
    }

    public function test_ai_draft_without_key_gives_templates_and_with_claude_uses_it(): void
    {
        $r = $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'template', 'title' => 'GST data', 'tone' => 'firm'])->assertOk();
        $this->assertTrue($r->json('fallback'));
        $this->assertStringContainsString('{due_date}', $r->json('en'));
        $this->assertStringContainsString('{client}', $r->json('gu'));
        $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'rewrite', 'text' => 'hello'])->assertOk()->assertJson(['ok' => false]);

        Setting::set('ai_provider', 'anthropic');
        Setting::set('ai_api_key', 'sk-ant-test');
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['content' => [['type' => 'text', 'text' => '{"en": "Dear {client}, please send GST data for {prev_month} by {due_date}. – {firm}", "gu": "નમસ્તે {client}, {due_date} સુધીમાં મોકલશો. – {firm}"}']]])
            ->push(['content' => [['type' => 'text', 'text' => 'Dear Mehul, gentle reminder of our meeting today at 3 PM. Please confirm. – AI Firm']]])]);

        $r = $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'template', 'title' => 'GST data'])->assertOk();
        $this->assertNull($r->json('fallback'));
        $this->assertStringStartsWith('Dear {client}', $r->json('en'));
        $this->assertStringContainsString('નમસ્તે', $r->json('gu'));

        $m = $this->meeting();
        $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'meeting', 'meeting_id' => $m->id, 'tone' => 'polite'])
            ->assertOk()->assertJson(['ok' => true]);
        Http::assertSent(fn ($req) => $req->hasHeader('x-api-key', 'sk-ant-test') && $req['model'] === 'claude-haiku-5-5'
            && str_contains($req['messages'][0]['content'], 'Tax planning'));
    }

    public function test_free_chatgpt_prompt_and_free_gemini_key(): void
    {
        $p = $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'template', 'title' => 'GST data', 'prompt_only' => true])->assertOk()->json('prompt');
        $this->assertStringContainsString('ENGLISH:', $p);
        $this->assertStringContainsString('GUJARATI:', $p);
        $this->assertStringContainsString('{due_date}', $p);
        $m = $this->meeting();
        $p = $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'meeting', 'meeting_id' => $m->id, 'prompt_only' => true])->json('prompt');
        $this->assertStringContainsString('Tax planning', $p);

        Setting::set('ai_provider', 'gemini');
        Setting::set('ai_api_key', 'AIza-free');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'Dear Mehul, see you at 3 PM. – AI Firm']]]])]);
        $this->actingAs($this->partner)->postJson(route('ai.draft'), ['purpose' => 'rewrite', 'text' => 'meeting at 3'])->assertOk()->assertJson(['ok' => true]);
        Http::assertSent(fn ($r) => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer AIza-free') && $r['model'] === 'gemini-2.5-flash');
        $this->actingAs($this->partner)->get(route('settings.automations'))->assertSee('Google Gemini – free key')->assertSee('Free ChatGPT');
    }

    public function test_check_connections_reports_each_service(): void
    {
        $this->partner->forceFill(['mobile' => '8655235466'])->save();
        Setting::set('meeting_whatsapp_to', '918655235466');
        Setting::set('greenapi_instance', '7103111');
        Setting::set('greenapi_token', 'tok');
        Setting::set('ai_provider', 'gemini');
        Setting::set('ai_api_key', 'AIza-x');
        Http::fake([
            'api.green-api.com/*' => Http::response(['stateInstance' => 'notAuthorized']),
            'generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'OK']]]]),
        ]);
        $checks = collect($this->actingAs($this->partner)->postJson(route('settings.automations.check'))->assertOk()->json('checks'))->keyBy('name');
        $this->assertTrue($checks['Your WhatsApp number']['ok']);
        $this->assertFalse($checks['WhatsApp to your number (GREEN-API)']['ok']);
        $this->assertStringContainsString('Scan the QR code', $checks['WhatsApp to your number (GREEN-API)']['detail']);
        $this->assertNull($checks['WhatsApp to staff & clients (Meta API)']['ok']);
        $this->assertTrue($checks['AI writing (✨ Draft with AI)']['ok']);
    }

    public function test_ai_key_is_saved_but_never_shown_back(): void
    {
        $this->actingAs($this->partner)->put(route('settings.automations.update'), [
            'ai_provider' => 'anthropic', 'ai_api_key' => 'sk-ant-secret-123', 'auto_morning_brief_hour' => 9, 'auto_payment_reminder_days' => '7,15,30',
            'auto_document_request_days' => 5, 'auto_client_hour' => 11, 'auto_weekly_summary_hour' => 8,
        ])->assertRedirect();
        $this->assertSame('sk-ant-secret-123', Setting::get('ai_api_key'));
        $this->actingAs($this->partner)->get(route('settings.automations'))->assertOk()->assertSee('AI writing assistant')->assertDontSee('sk-ant-secret-123');

        // saving again with the box empty keeps the key
        $this->actingAs($this->partner)->put(route('settings.automations.update'), ['ai_provider' => 'anthropic', 'ai_api_key' => '', 'auto_morning_brief_hour' => 9,
            'auto_payment_reminder_days' => '7,15,30', 'auto_document_request_days' => 5, 'auto_client_hour' => 11, 'auto_weekly_summary_hour' => 8]);
        $this->assertSame('sk-ant-secret-123', Setting::get('ai_api_key'));
    }
}
