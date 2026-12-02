<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Meeting;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Services\Meetings\MeetingReminderService;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class QuickAddMeetingsBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;

    private User $staff;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $org = Organization::create(['name' => 'QA Firm', 'slug' => 'qafirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($org->id);
        $this->partner = User::factory()->create(['organization_id' => $org->id, 'role' => 'partner', 'name' => 'CA Partner', 'mobile' => '9000000001', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->staff = User::factory()->create(['organization_id' => $org->id, 'role' => 'staff', 'name' => 'Staff One', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->client = Client::create(['client_code' => 'Q-1', 'name' => 'Quick Client', 'pan' => 'QUICK1234Q', 'status' => Client::STATUS_ACTIVE, 'category' => 'A', 'approval_status' => Client::APPROVAL_APPROVED, 'organization_id' => $org->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_quick_add_options_and_panel_on_every_page(): void
    {
        $this->actingAs($this->partner)->getJson(route('quick-add.options'))->assertOk()
            ->assertJsonPath('types', ['task', 'meeting', 'reminder', 'leave'])
            ->assertJsonFragment(['name' => 'Quick Client']);

        $this->actingAs($this->partner)->get(route('clients.index'))->assertOk()->assertSee('class="qa-fab"', false);
    }

    public function test_quick_add_task_reminder_and_leave_save_as_json(): void
    {
        $this->actingAs($this->partner)->postJson(route('tasks.store'), ['title' => 'Call client', 'client_id' => $this->client->id, 'due_date' => '2026-12-03', 'priority' => 'Auto', 'assigned_to' => $this->partner->id])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('High', Task::where('title', 'Call client')->value('priority'));

        $this->actingAs($this->partner)->postJson(route('personal-renewals.store'), ['title' => 'Pay LIC', 'due_date' => '2026-12-10', 'category' => 'Other', 'amount' => 0])
            ->assertOk()->assertJson(['ok' => true]);

        $this->actingAs($this->partner)->postJson(route('leaves.store'), ['leave_date' => '2026-12-12', 'reason' => 'Family function', 'informed_at' => '2026-12-02'])
            ->assertOk()->assertJson(['ok' => true]);
        $this->actingAs($this->partner)->postJson(route('leaves.store'), ['leave_date' => '2026-12-12', 'reason' => 'Again', 'informed_at' => '2026-12-02'])
            ->assertStatus(422);
    }

    public function test_book_meeting_defaults_title_and_shows_on_calendar_home_and_my_day(): void
    {
        $this->actingAs($this->partner)->postJson(route('meetings.store'), [
            'client_id' => $this->client->id, 'date' => '2026-12-02', 'start_time' => '15:00', 'end_time' => '16:00', 'location' => 'Client office', 'remind_minutes' => 30,
        ])->assertOk()->assertJson(['ok' => true]);

        $m = Meeting::firstOrFail();
        $this->assertSame('Meeting with Quick Client', $m->title);
        $this->assertSame($this->partner->id, $m->user_id);

        $this->actingAs($this->partner)->get(route('meetings.index'))->assertOk()->assertSee('Meeting with Quick Client')->assertSee('3:00 PM');
        $this->actingAs($this->partner)->get(route('tasks.my-day'))->assertOk()->assertSee('Meeting with Quick Client');
        $events = $this->actingAs($this->partner)->getJson(route('calendar.events'))->assertOk()->json('events');
        $this->assertContains('meeting_'.$m->id, array_column($events, 'id'));
    }

    public function test_end_before_start_is_rejected_and_staff_cannot_book_for_others(): void
    {
        $this->actingAs($this->partner)->postJson(route('meetings.store'), ['date' => '2026-12-02', 'start_time' => '15:00', 'end_time' => '14:00'])
            ->assertStatus(422)->assertJsonValidationErrors('end_time');

        $this->actingAs($this->staff)->postJson(route('meetings.store'), ['date' => '2026-12-04', 'start_time' => '11:00', 'user_id' => $this->partner->id])->assertOk();
        $this->assertSame($this->staff->id, Meeting::latest('id')->value('user_id'));
    }

    public function test_staff_only_see_and_change_their_own_meetings(): void
    {
        $partnerMeeting = Meeting::create(['title' => 'Board review', 'user_id' => $this->partner->id, 'created_by' => $this->partner->id, 'starts_at' => '2026-12-05 10:00', 'status' => 'scheduled']);
        $this->actingAs($this->staff)->get(route('meetings.index'))->assertOk()->assertDontSee('Board review');
        $this->actingAs($this->staff)->get(route('meetings.edit', $partnerMeeting))->assertForbidden();
        $this->actingAs($this->staff)->patch(route('meetings.status', $partnerMeeting), ['status' => 'cancelled'])->assertForbidden();
    }

    public function test_reminder_is_sent_once_when_its_time_comes(): void
    {
        Mail::fake();
        $m = Meeting::create(['title' => 'Tax planning', 'client_id' => $this->client->id, 'user_id' => $this->partner->id, 'created_by' => $this->partner->id, 'starts_at' => '2026-12-02 11:00', 'remind_minutes' => 30, 'status' => 'scheduled']);

        $svc = app(MeetingReminderService::class);
        $this->assertSame(0, $svc->sendDue());            // 10:00, reminder due at 10:30
        Carbon::setTestNow('2026-12-02 10:31:00');
        $this->assertSame(1, $svc->sendDue());
        $this->assertSame(0, $svc->sendDue());            // never twice
        Mail::assertSent(\App\Mail\MeetingReminderMail::class, fn ($mail) => $mail->hasTo($this->partner->email));
        $this->assertNotNull($m->fresh()->reminded_at);

        // moving the meeting re-arms the reminder
        $this->actingAs($this->partner)->put(route('meetings.update', $m), ['date' => '2026-12-03', 'start_time' => '11:00', 'remind_minutes' => 30, 'client_id' => $this->client->id])->assertRedirect();
        $this->assertNull($m->fresh()->reminded_at);
    }

    public function test_meeting_whatsapp_goes_only_to_the_chosen_number(): void
    {
        Mail::fake();
        config(['services.whatsapp.token' => 'tok', 'services.whatsapp.phone_number_id' => '123']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['messages' => [['id' => 'x']]])]);
        $this->partner->forceFill(['mobile' => '8655235466'])->save();
        $this->staff->forceFill(['mobile' => '9000000001'])->save();

        Meeting::create(['title' => 'Staff visit', 'client_id' => $this->client->id, 'user_id' => $this->staff->id, 'created_by' => $this->staff->id, 'starts_at' => '2026-12-02 10:20', 'remind_minutes' => 30, 'status' => 'scheduled']);
        $this->assertSame(1, app(MeetingReminderService::class)->sendDue());

        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['to'] === '918655235466' && str_contains($r['text']['body'], 'Attendee:'));

        // a different number chosen in Settings → Automations wins
        \App\Models\Setting::set('meeting_whatsapp_to', '919999999999');
        $this->assertSame('919999999999', MeetingReminderService::whatsappNumberFor($this->partner->organization_id));
    }

    public function test_finished_tasks_land_in_billing_queue_with_invoice_billed_and_foc(): void
    {
        $clientTask = Task::create(['title' => 'GST return Nov', 'client_id' => $this->client->id, 'status' => Task::STATUS_COMPLETED, 'created_by' => $this->partner->id, 'assigned_to' => $this->partner->id]);
        $internal = Task::create(['title' => 'Office filing cleanup', 'status' => Task::STATUS_COMPLETED, 'created_by' => $this->partner->id]);
        Task::create(['title' => 'Still open', 'client_id' => $this->client->id, 'status' => Task::STATUS_PENDING, 'created_by' => $this->partner->id]);

        $this->actingAs($this->partner)->get(route('billing.index'))->assertOk()
            ->assertSee('GST return Nov')->assertSee('Office filing cleanup')->assertDontSee('Still open')
            ->assertSee(route('invoices.create', ['task_id' => $clientTask->id, 'client_id' => $this->client->id]));

        $this->actingAs($this->partner)->patch(route('tasks.mark-billed', $clientTask), ['billing_reference' => 'TALLY/145'])->assertRedirect();
        $t = $clientTask->fresh();
        $this->assertTrue($t->is_billed);
        $this->assertSame(Task::BILLING_OUTSIDE, $t->billing_outcome);
        $this->assertSame('TALLY/145', $t->billing_reference);

        $this->actingAs($this->partner)->patch(route('tasks.mark-foc', $internal))->assertRedirect();
        $this->assertSame(Task::BILLING_FOC, $internal->fresh()->billing_outcome);

        $this->actingAs($this->partner)->get(route('billing.index'))->assertOk()->assertDontSee('GST return Nov')->assertDontSee('Office filing cleanup');

        $this->actingAs($this->partner)->patch(route('tasks.mark-unbilled', $clientTask))->assertRedirect();
        $this->assertFalse($clientTask->fresh()->is_billed);

        $this->actingAs($this->staff)->patch(route('tasks.mark-billed', $clientTask))->assertForbidden();
    }
}
