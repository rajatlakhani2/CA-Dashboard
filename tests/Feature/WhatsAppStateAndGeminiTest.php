<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Setting;
use App\Services\Intelligence\AiAssistantService;
use App\Services\WhatsApp\PersonalWhatsApp;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppStateAndGeminiTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::create(['name' => 'Firm', 'slug' => 'firmx', 'plan' => 'professional', 'seat_limit' => 5, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        foreach (['greenapi_url' => 'https://7107.api.greenapi.com', 'greenapi_instance' => '7107000001', 'greenapi_token' => 'tok', 'meeting_whatsapp_to' => '918655235466'] as $k => $v) {
            Setting::set($k, $v);
        }
        Setting::flushCache();
    }

    protected function tearDown(): void
    {
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_message_is_not_marked_sent_when_whatsapp_is_logged_out(): void
    {
        Http::fake([
            '*/getStateInstance/*' => Http::response(['stateInstance' => 'notAuthorized']),
            '*/sendMessage/*' => Http::response(['idMessage' => 'ABC']),
        ]);
        $res = PersonalWhatsApp::send($this->org->id, 'Hello');
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('not linked', $res['message']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'sendMessage'));
    }

    public function test_message_goes_out_when_linked(): void
    {
        Http::fake([
            '*/getStateInstance/*' => Http::response(['stateInstance' => 'authorized']),
            '*/sendMessage/*' => Http::response(['idMessage' => 'ABC']),
        ]);
        $this->assertTrue(PersonalWhatsApp::send($this->org->id, 'Hello')['success']);
    }

    public function test_gemini_moves_to_a_newer_model_when_one_is_retired(): void
    {
        Setting::set('ai_provider', 'gemini');
        Setting::set('ai_api_key', 'AIzaTEST');
        Setting::flushCache();
        Cache::forget('ai_gemini_model_ok');
        Http::fake(function ($request) {
            return $request['model'] === 'gemini-3.1-flash-lite'
                ? Http::response(['choices' => [['message' => ['content' => 'OK']]]])
                : Http::response(['error' => ['message' => 'not found']], 404);
        });
        $res = app(AiAssistantService::class)->write('Reply OK', 'Test');
        $this->assertTrue($res['ok']);
        $this->assertSame('gemini-3.1-flash-lite', Cache::get('ai_gemini_model_ok'));
        $this->assertSame('gemini-3.1-flash-lite', app(AiAssistantService::class)->connection()['model']);
    }
}
