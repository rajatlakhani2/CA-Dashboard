<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Services\AutomationService;
use App\Services\Mail\MailImapClient;
use App\Services\Mail\MailMime;
use App\Services\Mail\MailTracker;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FakeImap extends MailImapClient
{
    public function __construct(public array $boxes)
    {
        parent::__construct('imap.gmail.com', 993, 'x', 'y');
    }

    public function connect(): void {}

    public function sentFolder(): ?string
    {
        return '[Gmail]/Sent Mail';
    }

    private string $cur = 'INBOX';

    public function examine(string $folder): array
    {
        $this->cur = $folder;

        return ['uidvalidity' => 7, 'uidnext' => max(array_keys($this->boxes[$folder] ?: [0 => 1])) + 1];
    }

    public function uidsSince(\DateTimeInterface $d): array
    {
        return array_keys($this->boxes[$this->cur]);
    }

    public function uidsAfter(int $uid): array
    {
        return array_values(array_filter(array_keys($this->boxes[$this->cur]), fn ($u) => $u > $uid));
    }

    public function message(int $uid): array
    {
        return MailMime::summarise($this->boxes[$this->cur][$uid]) + ['gm_thread' => null];
    }

    public function close(): void {}
}

class MailTrackerTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    private Client $client;

    private MailAccount $acc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', 'Asia/Kolkata'));
        $this->org = Organization::create(['name' => 'Mail Firm', 'slug' => 'mailfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
        $this->client = Client::factory()->create(['organization_id' => $this->org->id, 'name' => 'Shah Traders',
            'gstin' => '24ABCPD7734E1Z3', 'pan' => 'ABCPD7734E', 'primary_contact_email' => 'accounts@shahtraders.in']);
        $this->acc = MailAccount::create(['email' => 'rajatlakhani2@gmail.com', 'provider' => 'gmail', 'host' => 'imap.gmail.com', 'port' => 993,
            'username' => 'rajatlakhani2@gmail.com', 'secret' => '', 'first_days' => 30]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    private function eml(string $from, string $to, string $subject, string $body, string $id, string $date = 'Fri, 18 Dec 2026 11:00:00 +0530', string $extra = ''): string
    {
        return "From: {$from}\r\nTo: {$to}\r\nSubject: {$subject}\r\nDate: {$date}\r\nMessage-ID: <{$id}>\r\n{$extra}MIME-Version: 1.0\r\n"
            ."Content-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n"
            ."--b1\r\nContent-Type: application/pdf; name=\"bank.pdf\"\r\nContent-Disposition: attachment; filename=\"bank.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\nJVBERi0x\r\n--b1--\r\n";
    }

    private function boxes(): array
    {
        return [
            'INBOX' => [
                11 => $this->eml('"Mehul Shah" <accounts@shahtraders.in>', 'rajatlakhani2@gmail.com', 'Bank statements for Dec', 'Please find attached.', 'a1@shah'),
                12 => $this->eml('GST Portal <donotreply@gst.gov.in>', 'rajatlakhani2@gmail.com', 'Notice in Form GST ASMT-10 for GSTIN 24ABCPD7734E1Z3',
                    'Reply on or before 05-01-2027 failing which proceedings will be initiated.', 'n1@gst'),
                13 => $this->eml('Income Tax <intimations@cpc.incometax.gov.in>', 'rajatlakhani2@gmail.com', 'ITR-V acknowledgement received', 'Your return is verified.', 'i1@it'),
                14 => $this->eml('Offers <news@shop.com>', 'rajatlakhani2@gmail.com', 'Big sale', 'Buy now', 's1@shop', extra: "List-Unsubscribe: <mailto:u@shop.com>\r\n"),
                15 => $this->eml('Mehul Shah <accounts@shahtraders.in>', 'rajatlakhani2@gmail.com', 'Re: TDS query', 'Here are the details', 'a3@shah', 'Sat, 19 Dec 2026 10:00:00 +0530', "In-Reply-To: <s2@me>\r\nReferences: <s2@me>\r\n"),
            ],
            '[Gmail]/Sent Mail' => [
                21 => $this->eml('Rajat <rajatlakhani2@gmail.com>', 'accounts@shahtraders.in', 'Re: Bank statements for Dec', 'Received, thanks', 's1@me', 'Fri, 18 Dec 2026 12:00:00 +0530', "In-Reply-To: <a1@shah>\r\nReferences: <a1@shah>\r\n"),
                22 => $this->eml('Rajat <rajatlakhani2@gmail.com>', 'accounts@shahtraders.in', 'TDS query', 'Please send TDS details', 's2@me', 'Mon, 14 Dec 2026 10:00:00 +0530'),
                23 => $this->eml('Rajat <rajatlakhani2@gmail.com>', 'patel@patelco.in', 'Audit documents', 'Please send', 's3@me', 'Mon, 14 Dec 2026 10:00:00 +0530'),
            ],
        ];
    }

    public function test_mime_summary(): void
    {
        $m = MailMime::summarise($this->boxes()['INBOX'][11]);
        $this->assertSame(['accounts@shahtraders.in', 'Mehul Shah', 'Bank statements for Dec', ['bank.pdf']], [$m['from_email'], $m['from_name'], $m['subject'], $m['attachments']]);
        $this->assertSame('Please find attached.', $m['snippet']);
        $this->assertSame('2026-12-18 11:00:00', $m['date']);
    }

    public function test_sync_links_clients_makes_notice_task_and_tracks_replies(): void
    {
        $r = (new MailTracker)->sync($this->acc, new FakeImap($this->boxes()));
        $this->assertSame([8, null], [$r['new'], $r['error']]);

        $bank = MailMessage::where('message_id', 'a1@shah')->first();
        $this->assertSame([$this->client->id, 'client', 'done'], [$bank->client_id, $bank->category, $bank->status]);
        $this->assertNotNull($bank->replied_at);

        $notice = MailMessage::where('message_id', 'n1@gst')->first();
        $this->assertSame(['notice', 'GST', 'action', $this->client->id, '2027-01-05'], [$notice->category, $notice->notice_type, $notice->status, $notice->client_id, $notice->due_date->toDateString()]);
        $task = Task::find($notice->task_id);
        $this->assertSame([Task::PRIORITY_HIGH, $this->client->id, '2027-01-05'], [$task->priority, $task->client_id, $task->due_date->toDateString()]);

        $this->assertSame(['govt', 'new'], [MailMessage::where('message_id', 'i1@it')->value('category'), MailMessage::where('message_id', 'i1@it')->value('status')]);
        $this->assertSame(['bulk', 'ignored'], [MailMessage::where('message_id', 's1@shop')->value('category'), MailMessage::where('message_id', 's1@shop')->value('status')]);
        $this->assertSame(1, Task::count());

        // TDS query was answered by the client; audit documents still waiting
        $this->assertNotNull(MailMessage::where('message_id', 's2@me')->value('answered_at'));
        $this->assertSame(['s3@me'], MailTracker::awaiting()->pluck('message_id')->all());

        // second run reads nothing new
        $this->assertSame(0, (new MailTracker)->sync($this->acc->fresh(), new FakeImap($this->boxes()))['new']);
        $c = MailTracker::counts();
        $this->assertSame([1, 1, 1], [$c['notices'], $c['action'], $c['awaiting']]);
        $this->assertStringContainsString('📧 *Mail:*', app(AutomationService::class)->dailyDigest($this->org, $this->partner)['text']);
    }

    public function test_pages_and_partner_only(): void
    {
        (new MailTracker)->sync($this->acc, new FakeImap($this->boxes()));
        $notice = MailMessage::where('message_id', 'n1@gst')->first();
        foreach (['inbox', 'action', 'notices', 'awaiting', 'sent', 'done', 'all'] as $v) {
            $this->actingAs($this->partner)->get(route('mail.index', ['view' => $v]))->assertOk();
        }
        $this->actingAs($this->partner)->get(route('mail.index', ['view' => 'notices']))->assertSee('ASMT-10');
        $this->actingAs($this->partner)->get(route('mail.show', $notice))->assertOk()->assertSee('05-01-2027')->assertSee('Open in Gmail');
        $this->actingAs($this->partner)->get(route('mail.accounts'))->assertOk()->assertSee('rajatlakhani2@gmail.com');

        $other = MailMessage::where('message_id', 'i1@it')->first();
        $this->actingAs($this->partner)->post(route('mail.status', $other), ['status' => 'done'])->assertRedirect();
        $this->assertSame('done', $other->fresh()->status);
        $this->actingAs($this->partner)->put(route('mail.update', $other), ['client_id' => $this->client->id, 'note' => 'filed'])->assertRedirect();
        $this->assertSame([$this->client->id, 'filed'], [$other->fresh()->client_id, $other->fresh()->note]);
        $this->actingAs($this->partner)->post(route('mail.task', $other))->assertRedirect();
        $this->assertNotNull($other->fresh()->task_id);

        $staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->actingAs($staff)->get(route('mail.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('mail.show', $notice))->assertForbidden();

        $orgB = Organization::create(['name' => 'B', 'slug' => 'bfirm', 'plan' => 'professional', 'seat_limit' => 5, 'is_active' => true]);
        OrganizationContext::set($orgB->id);
        $this->assertSame(0, MailMessage::count());
    }

    public function test_due_date_rules(): void
    {
        $r = Carbon::parse('2026-12-20');
        $this->assertSame('2026-12-30', MailTracker::dueDate('reply within 10 days', $r)->toDateString());
        $this->assertSame('2026-12-27', MailTracker::dueDate('kindly reply', $r)->toDateString());
        $this->assertSame('2027-01-15', MailTracker::dueDate('on or before 15/01/2027', $r)->toDateString());
    }
}
