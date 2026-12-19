<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientWorksheet;
use App\Models\Meeting;
use App\Models\Organization;
use App\Models\PersonalRenewal;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Models\WaBotMessage;
use App\Services\WhatsApp\WaBot;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppBotTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    private User $staff;

    private Client $client;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-19 10:00', 'Asia/Kolkata'));
        $this->org = Organization::create(['name' => 'Bot Firm', 'slug' => 'botfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani', 'mobile' => '8655235466',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'name' => 'Kiran Patel', 'mobile' => '9000000002',
            'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->client = Client::factory()->create(['organization_id' => $this->org->id, 'name' => 'Shah Traders']);
        foreach (['greenapi_url' => 'https://7107.api.greenapi.com', 'greenapi_instance' => '7107000001', 'greenapi_token' => 'tok',
            'meeting_whatsapp_to' => '918655235466', 'ai_provider' => 'gemini', 'ai_api_key' => 'AIzaTEST'] as $k => $v) {
            Setting::set($k, $v);
        }
        Setting::flushCache();
    }

    protected function tearDown(): void
    {
        \Carbon\Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private array $next = [];

    private bool $faked = false;

    private function aiReturns(array $json): void
    {
        $this->next = $json;
        if ($this->faked) {
            return;
        }
        $this->faked = true;
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, 'generativelanguage.googleapis.com')) {
                return Http::response(['choices' => [['message' => ['content' => json_encode($this->next)]]]]);
            }
            if (str_contains($url, 'setSettings')) {
                return Http::response(['saveSettings' => true]);
            }
            if (str_contains($url, 'sendMessage')) {
                return Http::response(['idMessage' => 'OUT1']);
            }

            return Http::response([], 200);
        });
    }

    private function bot(): WaBot
    {
        return app(WaBot::class);
    }

    public function test_task_is_previewed_then_saved_on_yes_and_closed_with_done(): void
    {
        $this->aiReturns(['intent' => 'add_task', 'title' => 'GST 3B return', 'client' => 'shah traders', 'due_date' => '2026-12-20', 'priority' => 'High', 'assignee' => null]);
        $r = $this->bot()->handle($this->partner, 'task GST 3B for Shah Traders by 20 Dec, high', '918655235466@c.us');
        $this->assertStringContainsString('*New task*', $r);
        $this->assertStringContainsString('Shah Traders', $r);
        $this->assertStringContainsString('Sun, 20 Dec 2026', $r);
        $this->assertSame(0, Task::count());

        $r = $this->bot()->handle($this->partner, 'yes', '918655235466@c.us');
        $task = Task::first();
        $this->assertSame(['GST 3B return', $this->client->id, '2026-12-20', 'High', $this->partner->id], [$task->title, $task->client_id, $task->due_date->toDateString(), $task->priority, $task->assigned_to]);
        $this->assertStringContainsString('#'.$task->id, $r);

        $r = $this->bot()->handle($this->partner, 'done '.$task->id, '918655235466@c.us');
        $this->assertSame(Task::STATUS_COMPLETED, $task->fresh()->status);
        $this->assertStringContainsString('MARKED DONE', $r);
        $this->assertSame(6, WaBotMessage::count());
        $this->assertSame('saved', WaBotMessage::where('direction', 'out')->where('intent', 'add_task')->where('status', 'saved')->value('status'));
    }

    public function test_no_cancels_and_meeting_reminder_note_bill(): void
    {
        $this->aiReturns(['intent' => 'add_meeting', 'title' => 'Tax planning', 'client' => 'Shah', 'start' => '2026-12-20 15:00', 'minutes' => 30, 'location' => null]);
        $this->bot()->handle($this->partner, 'meeting with shah tomorrow 3pm', 'c');
        $this->assertStringContainsString('Cancelled', $this->bot()->handle($this->partner, 'no', 'c'));
        $this->assertSame(0, Meeting::count());
        $this->bot()->handle($this->partner, 'meeting with shah tomorrow 3pm', 'c');
        $this->bot()->handle($this->partner, 'haa', 'c');
        $m = Meeting::first();
        $this->assertSame(['2026-12-20 15:00', 60, $this->client->id], [$m->starts_at->format('Y-m-d H:i'), (int) $m->remind_minutes, $m->client_id]);

        $this->aiReturns(['intent' => 'add_reminder', 'title' => 'Renew DSC', 'due_date' => '2026-12-25', 'amount' => null]);
        $this->bot()->handle($this->partner, 'remind me 25 dec renew dsc', 'c');
        $this->bot()->handle($this->partner, 'yes', 'c');
        $this->assertSame('Renew DSC', PersonalRenewal::first()->title);

        $this->aiReturns(['intent' => 'add_note', 'client' => 'Shah Traders', 'text' => 'bank statements received']);
        $this->bot()->handle($this->partner, 'note shah traders: bank statements received', 'c');
        $this->bot()->handle($this->partner, 'yes', 'c');
        $this->assertStringContainsString('bank statements received', $this->client->fresh()->office_notes);

        $this->aiReturns(['intent' => 'add_bill', 'client' => 'Shah Traders', 'amount' => 15000, 'description' => 'Audit fee']);
        $this->bot()->handle($this->partner, 'bill shah traders 15000 audit fee', 'c');
        $this->bot()->handle($this->partner, 'yes', 'c');
        $this->assertSame(15000.0, (float) ClientWorksheet::first()->amount);

        // staff cannot bill
        $this->assertStringContainsString('Only partners', $this->bot()->handle($this->staff, 'bill shah traders 15000 audit fee', 'c2'));
    }

    public function test_lists_today_and_help_without_ai(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        Task::create(['title' => 'TDS return', 'client_id' => $this->client->id, 'assigned_to' => $this->staff->id, 'created_by' => $this->partner->id,
            'due_date' => '2026-12-18', 'status' => Task::STATUS_PENDING]);
        $this->assertStringContainsString('OVERDUE', $this->bot()->handle($this->staff, 'today', 'c'));
        $this->assertStringContainsString('TDS return', $this->bot()->handle($this->staff, 'pending', 'c'));
        $this->assertStringContainsString('CA Dashboard bot', $this->bot()->handle($this->staff, 'help', 'c'));
        // AI down: fixed words still work
        $this->bot()->handle($this->staff, 'task call bank manager', 'c');
        $this->bot()->handle($this->staff, 'yes', 'c');
        $this->assertSame('call bank manager', Task::latest('id')->first()->title);
    }

    private function hook(array $over = []): array
    {
        return array_replace_recursive([
            'typeWebhook' => 'outgoingMessageReceived', 'instanceData' => ['idInstance' => 7107000001, 'wid' => '918655235466@c.us'],
            'idMessage' => 'M'.random_int(1, 999999), 'senderData' => ['chatId' => '918655235466@c.us', 'sender' => '918655235466@c.us'],
            'messageData' => ['typeMessage' => 'textMessage', 'textMessageData' => ['textMessage' => 'help']],
        ], $over);
    }

    public function test_webhook_reads_only_own_chat_and_team_numbers(): void
    {
        $this->aiReturns(['intent' => 'unknown']);
        $this->actingAs($this->partner)->post(route('settings.whatsapp-bot.connect'))->assertSessionHas('success');
        $sent = collect(Http::recorded())->first(fn ($p) => str_contains($p[0]->url(), 'setSettings'));
        preg_match('#/integrations/greenapi/([A-Za-z0-9]+)#', $sent[0]['webhookUrl'], $m);
        $url = '/integrations/greenapi/'.$m[1];
        OrganizationContext::clear();

        // own chat → answered
        $this->postJson($url, $this->hook())->assertOk()->assertJson(['ok' => true]);
        OrganizationContext::set($this->org->id);
        $this->assertSame(1, WaBotMessage::where('direction', 'in')->count());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage') && $r['chatId'] === '918655235466@c.us' && str_contains($r['message'], 'CA Dashboard bot'));
        OrganizationContext::clear();

        // owner typing in some other chat → ignored, not stored
        $this->postJson($url, $this->hook(['senderData' => ['chatId' => '919811111111@c.us']]))->assertJson(['ignored' => 'type']);
        // staff member → answered; stranger → ignored
        $this->postJson($url, $this->hook(['typeWebhook' => 'incomingMessageReceived', 'senderData' => ['chatId' => '919000000002@c.us', 'sender' => '919000000002@c.us']]))->assertJson(['ok' => true]);
        $this->postJson($url, $this->hook(['typeWebhook' => 'incomingMessageReceived', 'senderData' => ['chatId' => '919777777777@c.us', 'sender' => '919777777777@c.us']]))->assertJson(['ignored' => 'unknown number']);
        // groups, wrong instance, bad secret
        $this->postJson($url, $this->hook(['senderData' => ['chatId' => '1203@g.us']]))->assertJson(['ignored' => 'chat']);
        $this->postJson($url, $this->hook(['instanceData' => ['idInstance' => 1]]))->assertJson(['ignored' => 'instance']);
        $this->postJson('/integrations/greenapi/'.str_repeat('x', 48), $this->hook())->assertStatus(404);

        OrganizationContext::set($this->org->id);
        $this->assertSame(2, WaBotMessage::where('direction', 'in')->count());
        $this->actingAs($this->partner)->get(route('settings.whatsapp-bot'))->assertOk()->assertSee('Conversation')->assertSee('Kiran Patel');
    }
}
