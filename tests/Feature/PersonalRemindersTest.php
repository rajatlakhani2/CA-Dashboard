<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PersonalRenewal;
use App\Models\Setting;
use App\Models\User;
use App\Services\Reminders\PersonalReminderService;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PersonalRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-24 08:00', 'Asia/Kolkata'));
        $this->org = Organization::create(['name' => 'R Firm', 'slug' => 'rfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'mobile' => '8655235466',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
        foreach (['greenapi_url' => 'https://7107.api.greenapi.com', 'greenapi_instance' => '7107000001', 'greenapi_token' => 'tok', 'meeting_whatsapp_to' => '918655235466'] as $k => $v) {
            Setting::set($k, $v);
        }
        Setting::flushCache();
        config(['mail.default' => 'array']);
        Http::fake(function ($r) {
            if (str_contains($r->url(), 'getStateInstance')) {
                return Http::response(['stateInstance' => 'authorized']);
            }
            if (str_contains($r->url(), 'sendMessage')) {
                $this->sent[] = $r['message'];

                return Http::response(['idMessage' => 'X'.count($this->sent)]);
            }

            return Http::response([]);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function make(array $a): PersonalRenewal
    {
        return PersonalRenewal::create($a + ['category' => 'Other', 'amount' => 0, 'status' => PersonalRenewal::STATUS_PENDING, 'user_id' => $this->partner->id]);
    }

    private function at(string $ist): int
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 '.$ist, 'Asia/Kolkata'));

        return app(PersonalReminderService::class)->sendDue();
    }

    public function test_sends_on_the_day_at_the_set_time_once(): void
    {
        $r = $this->make(['title' => 'Call bank manager', 'due_date' => '2026-12-24', 'remind_time' => '17:00']);

        $this->assertSame(0, $this->at('16:59'));
        $this->assertSame(1, $this->at('17:00'));
        $this->assertSame(0, $this->at('17:05'));
        $this->assertStringContainsString('Call bank manager', $this->sent[0]);
        $this->assertStringContainsString('5:00 PM', $this->sent[0]);
        $this->assertNotNull($r->fresh()->reminded_at);
    }

    public function test_no_time_means_nine_am_and_renewals_get_a_3_day_heads_up(): void
    {
        $this->make(['title' => 'Renew DSC', 'due_date' => '2026-12-24']);
        $this->make(['title' => 'LIC premium', 'category' => 'LIC', 'amount' => 25000, 'due_date' => '2026-12-27']);
        $this->make(['title' => 'Old one', 'due_date' => '2026-12-20']);

        $this->assertSame(0, $this->at('08:59'));
        $this->assertSame(2, $this->at('09:00'));
        $this->assertStringContainsString('Coming up', implode("\n", $this->sent));
        $this->assertSame(0, $this->at('12:00'));
    }

    public function test_email_failure_does_not_stop_whatsapp(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.your-domain.com', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $this->make(['title' => 'Pay rent', 'due_date' => '2026-12-24', 'remind_time' => '10:00']);

        $this->assertSame(1, $this->at('10:01'));
        $this->assertCount(1, $this->sent);
    }

    public function test_editing_the_time_rearms_the_reminder(): void
    {
        $r = $this->make(['title' => 'Call CA', 'due_date' => '2026-12-24', 'remind_time' => '09:00']);
        $this->at('09:30');
        $this->actingAs($this->partner)->put(route('personal-renewals.update', $r), [
            'title' => 'Call CA', 'category' => 'Other', 'due_date' => '2026-12-24', 'remind_time' => '18:00', 'amount' => 0, 'status' => 'Pending',
        ])->assertRedirect();
        $this->assertNull($r->fresh()->reminded_at);
        $this->assertSame(1, $this->at('18:00'));
    }
}
