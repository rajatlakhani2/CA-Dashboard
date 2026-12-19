<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organization;
use App\Models\RecurringReminder;
use App\Models\RecurringReminderRun;
use App\Models\Task;
use App\Models\User;
use App\Services\AutomationService;
use App\Services\Reminders\RecurringReminderService;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MonthlyRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;

    private User $staff;

    private User $other;

    private Client $a;

    private Client $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00', 'Asia/Kolkata'));
        $org = Organization::create(['name' => 'MR Firm', 'slug' => 'mrfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $this->partner = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->staff = User::factory()->create(['organization_id' => $org->id, 'role' => 'staff', 'name' => 'Neha Kapoor', 'mobile' => '9000000002', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->other = User::factory()->create(['organization_id' => $org->id, 'role' => 'staff', 'name' => 'Other Staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $mk = fn ($code, $name, $phone) => Client::create(['client_code' => $code, 'name' => $name, 'pan' => 'ABCDE'.rand(1000, 9999).'F', 'status' => Client::STATUS_ACTIVE, 'category' => 'A',
            'approval_status' => Client::APPROVAL_APPROVED, 'primary_contact_name' => explode(' ', $name)[0], 'primary_contact_phone' => $phone, 'organization_id' => $org->id]);
        $this->a = $mk('M-1', 'Alpha Traders', '98250 11111');
        $this->b = $mk('M-2', 'Beta Industries', null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'title' => 'GST data', 'send_day' => 1, 'due_day' => 5, 'assigned_to' => $this->staff->id,
            'message_en' => RecurringReminder::DEFAULT_EN, 'message_gu' => RecurringReminder::DEFAULT_GU,
            'client_ids' => [$this->a->id, $this->b->id], 'create_task' => '1', 'notify_staff' => '1', 'notify_me' => '1', 'is_active' => '1',
        ], $extra);
    }

    public function test_partner_sets_up_reminder_and_this_months_list_and_tasks_are_made_once(): void
    {
        $outsider = User::factory()->create(['organization_id' => Organization::create(['name' => 'Other', 'slug' => 'other-mr', 'is_active' => true])->id, 'role' => 'staff', 'name' => 'Outside Person']);
        $this->actingAs($this->partner)->get(route('monthly-reminders.create'))->assertOk()->assertSee('Alpha Traders')->assertSee('ગુજરાતી')->assertDontSee('Outside Person');
        $this->actingAs($this->partner)->post(route('monthly-reminders.store'), $this->payload(['assigned_to' => $outsider->id]))->assertSessionHasErrors('assigned_to');
        $this->actingAs($this->partner)->post(route('monthly-reminders.store'), $this->payload())
            ->assertRedirect(route('monthly-reminders.index'));

        $r = RecurringReminder::firstOrFail();
        $this->assertSame(2, $r->clients()->count());
        // send day (1st) has passed this month, so the list is ready straight away
        $this->assertSame(2, RecurringReminderRun::where('period', '2026-12')->count());
        $task = Task::where('client_id', $this->a->id)->firstOrFail();
        $this->assertSame('GST data – November 2026', $task->title);
        $this->assertSame('2026-12-05', $task->due_date->toDateString());
        $this->assertSame($this->staff->id, $task->assigned_to);

        $this->assertSame(0, app(RecurringReminderService::class)->generateDue());
        $this->assertSame(2, Task::count());

        // next month: made again on the 1st, not before
        Carbon::setTestNow(Carbon::parse('2026-12-31 23:00', 'Asia/Kolkata'));
        $this->assertSame(0, app(RecurringReminderService::class)->generateDue());
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Asia/Kolkata'));
        $this->assertSame(2, app(RecurringReminderService::class)->generateDue());
        $this->assertSame(4, Task::count());
    }

    public function test_messages_in_english_and_gujarati_with_wa_link_and_mark_sent(): void
    {
        $this->actingAs($this->partner)->post(route('monthly-reminders.store'), $this->payload());
        $run = RecurringReminderRun::where('client_id', $this->a->id)->firstOrFail();

        $en = $run->message('en');
        $this->assertStringContainsString('Dear Alpha,', $en);
        $this->assertStringContainsString('*GST data* (November 2026)', $en);
        $this->assertStringContainsString('by 5 Dec 2026', $en);
        $gu = $run->message('gu');
        $this->assertStringContainsString('નવેમ્બર 2026', $gu);
        $this->assertStringContainsString('5 ડિસેમ્બર સુધીમાં', $gu);
        $this->assertStringStartsWith('https://wa.me/919825011111?text=', $run->waLink('en'));

        $this->actingAs($this->partner)->get(route('monthly-reminders.index'))->assertOk()
            ->assertSee('Send one by one')->assertSee('GST data')->assertSee('919825011111');

        $this->actingAs($this->staff)->postJson(route('monthly-reminders.sent', $run), ['lang' => 'gu'])->assertOk()->assertJson(['ok' => true, 'sent_by' => 'Neha Kapoor']);
        $this->assertNotNull($run->fresh()->wa_sent_at);
        $this->assertSame('gu', $run->fresh()->wa_lang);
        $this->actingAs($this->staff)->postJson(route('monthly-reminders.sent', $run), ['undo' => 1])->assertOk();
        $this->assertNull($run->fresh()->wa_sent_at);
    }

    public function test_form_with_a_mistake_comes_back_with_the_message_not_an_error_page(): void
    {
        $this->actingAs($this->partner)->from(route('monthly-reminders.create'))
            ->post(route('monthly-reminders.store'), $this->payload(['client_ids' => []]))
            ->assertRedirect(route('monthly-reminders.create'));
        $this->actingAs($this->partner)->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['client_ids' => 'Tick at least one client.']))])
            ->get(route('monthly-reminders.create'))->assertOk()->assertSee('Tick at least one client.');
    }

    public function test_staff_see_only_their_reminders_and_cannot_set_up(): void
    {
        $this->actingAs($this->partner)->post(route('monthly-reminders.store'), $this->payload());
        $run = RecurringReminderRun::firstOrFail();

        $this->actingAs($this->other)->get(route('monthly-reminders.index'))->assertOk()->assertDontSee('Alpha Traders');
        $this->actingAs($this->other)->postJson(route('monthly-reminders.sent', $run))->assertForbidden();
        $this->actingAs($this->other)->get(route('monthly-reminders.create'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('monthly-reminders.index'))->assertOk()->assertSee('Alpha Traders');
    }

    public function test_reminder_day_later_in_month_waits_and_daily_summary_lists_unsent(): void
    {
        $this->actingAs($this->partner)->post(route('monthly-reminders.store'), $this->payload(['send_day' => 20, 'due_day' => 5]));
        $r = RecurringReminder::firstOrFail();
        $this->assertSame(0, RecurringReminderRun::count());
        $this->assertSame('2027-01-05', $r->dueDateFor(RecurringReminder::monthStart())->toDateString());

        $this->actingAs($this->partner)->post(route('monthly-reminders.generate', $r))->assertRedirect();
        $this->assertSame(2, RecurringReminderRun::count());

        $text = app(AutomationService::class)->dailyDigest(Organization::firstOrFail(), $this->partner)['text'];
        $this->assertStringContainsString('CLIENT WHATSAPP REMINDERS TO SEND* (2)', $text);
        $this->assertStringContainsString('GST data – 2 clients', $text);
    }
}
