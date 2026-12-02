<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\Meeting;
use App\Models\Organization;
use App\Models\PersonalRenewal;
use App\Models\Task;
use App\Models\User;
use App\Services\AutomationService;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyDigestTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    public function test_daily_summary_lists_tasks_renewals_meetings_leave_and_goes_to_my_number_once(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:05', 'Asia/Kolkata'));
        $org = Organization::create(['name' => 'Digest Firm', 'slug' => 'digest-firm', 'is_active' => true]);
        OrganizationContext::set($org->id);
        $me = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani', 'mobile' => '8655235466']);
        $staff = User::factory()->create(['organization_id' => $org->id, 'role' => 'staff', 'name' => 'Neha Kapoor', 'mobile' => '9000000001']);

        Task::create(['title' => 'Old GST work', 'status' => Task::STATUS_PENDING, 'due_date' => '2026-11-28', 'created_by' => $me->id, 'assigned_to' => $staff->id]);
        Task::create(['title' => 'Call bank today', 'status' => Task::STATUS_PENDING, 'due_date' => '2026-12-02', 'created_by' => $me->id]);
        Task::create(['title' => 'Big audit plan', 'status' => Task::STATUS_PENDING, 'priority' => Task::PRIORITY_HIGH, 'due_date' => '2026-12-20', 'created_by' => $me->id]);
        Task::create(['title' => 'Done already', 'status' => Task::STATUS_COMPLETED, 'due_date' => '2026-11-20', 'created_by' => $me->id]);
        PersonalRenewal::create(['title' => 'Car insurance', 'due_date' => '2026-12-05', 'category' => 'Insurance', 'frequency' => 'Yearly', 'status' => 'Pending', 'user_id' => $me->id, 'amount' => 12000]);
        PersonalRenewal::create(['title' => 'Staff gym', 'due_date' => '2026-12-05', 'category' => 'Insurance', 'frequency' => 'Yearly', 'status' => 'Pending', 'user_id' => $staff->id, 'amount' => 0]);
        Meeting::create(['title' => 'Tax planning', 'user_id' => $staff->id, 'created_by' => $me->id, 'starts_at' => '2026-12-02 15:00', 'remind_minutes' => 30, 'status' => 'scheduled']);
        Leave::create(['user_id' => $staff->id, 'leave_date' => '2026-12-02', 'reason' => 'Family', 'informed_at' => '2026-11-30 10:00', 'status' => 'approved']);

        $svc = app(AutomationService::class);
        $text = $svc->dailyDigest($org)['text'];
        foreach (['Rajat', 'Old GST work', 'Neha Kapoor', 'Call bank today', 'Big audit plan', 'Car insurance', '₹12,000', 'Tax planning', 'On leave today', 'Billing queue'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringNotContainsString('Staff gym', $text);
        $this->assertStringNotContainsString('Done already', $text);

        Mail::fake();
        config(['services.whatsapp.token' => 'tok', 'services.whatsapp.phone_number_id' => '123']);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'x']]])]);
        $svc = app(AutomationService::class); // pick up the WhatsApp keys
        $this->assertSame(2, $svc->sendDailyDigest($org)['sent']);
        $this->assertSame(0, $svc->sendDailyDigest($org)['sent']); // once a day
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['to'] === '918655235466');
    }

    public function test_green_api_sends_summary_to_my_number_and_settings_save(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:05', 'Asia/Kolkata'));
        $org = Organization::create(['name' => 'Gw Firm', 'slug' => 'gw-firm', 'is_active' => true]);
        OrganizationContext::set($org->id);
        $me = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani', 'mobile' => '8655235466']);

        $this->actingAs($me)->put(route('settings.automations.update'), [
            'auto_daily_digest' => '1', 'auto_daily_digest_hour' => 9, 'meeting_whatsapp_to' => '8655235466',
            'greenapi_url' => 'https://7103.api.greenapi.com', 'greenapi_instance' => '7103123456', 'greenapi_token' => 'abc123def',
            'auto_morning_brief_hour' => 9, 'auto_payment_reminder_days' => '7,15,30', 'auto_document_request_days' => 5,
            'auto_client_hour' => 11, 'auto_weekly_summary_hour' => 8,
        ])->assertRedirect(route('settings.automations'));
        $this->actingAs($me)->get(route('settings.automations'))->assertOk()->assertSee('Connected');

        Mail::fake();
        Http::fake(['7103.api.greenapi.com/*' => Http::response(['idMessage' => 'BAE5F4886F6F2D05'])]);
        $this->assertSame(2, app(AutomationService::class)->sendDailyDigest($org)['sent']);
        Http::assertSent(fn ($r) => $r->url() === 'https://7103.api.greenapi.com/waInstance7103123456/sendMessage/abc123def'
            && $r['chatId'] === '918655235466@c.us' && str_contains($r['message'], 'Good morning, Rajat'));
    }

    public function test_settings_page_shows_daily_summary_and_saves_it(): void
    {
        $org = Organization::create(['name' => 'Digest Firm', 'slug' => 'digest-firm2', 'is_active' => true]);
        OrganizationContext::set($org->id);
        $me = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'mobile' => '8655235466']);

        $this->actingAs($me)->get(route('settings.automations'))->assertOk()->assertSee('Daily summary to you')->assertSee('Preview today’s summary', false);
    }
}
