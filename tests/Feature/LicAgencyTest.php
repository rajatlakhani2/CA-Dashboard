<?php

namespace Tests\Feature;

use App\Models\LicBill;
use App\Models\LicPolicy;
use App\Models\LicPolicyholder;
use App\Models\LicReminderLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\Lic\LicBillParser;
use App\Services\Lic\LicGmailClient;
use App\Services\Lic\LicGmailSync;
use App\Services\Lic\LicImporter;
use App\Services\Lic\LicMime;
use App\Services\Lic\LicPdfText;
use App\Services\Lic\LicSchedule;
use App\Support\ModuleAccess;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LicAgencyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00', 'Asia/Kolkata'));
        $this->org = Organization::create(['name' => 'LIC Firm', 'slug' => 'licfirm', 'plan' => 'professional', 'seat_limit' => 10, 'is_active' => true]);
        OrganizationContext::set($this->org->id);
        $this->partner = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'partner', 'name' => 'Rajat Lakhani',
            'module_access' => ModuleAccess::defaultsForRole('partner')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OrganizationContext::clear();
        parent::tearDown();
    }

    /**
     * A commission bill PDF laid out like LIC's (FPDF, Helvetica, one Tj per cell).
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: float, 7: float}>  $lines
     *                                                                                                                  name, policy, plan-term, due, risk, adj, premium, commission
     */
    public static function billPdf(int $month, int $year, int $batch, string $processed, array $lines, float $bonus = 0, float $tds = 0): string
    {
        $prem = array_sum(array_column($lines, 6));
        $comm = array_sum(array_column($lines, 7));
        $f = fn ($v) => number_format($v, 2, '.', ',');
        $ord = [1 => 'st', 2 => 'nd', 3 => 'rd'][$batch] ?? 'th';
        $rows = [
            [[110, 'Agent Code : LIC02495839']],
            [[50, "Summary of Premium and Commission of ".sprintf('%02d/%d', $month, $year)."({$batch}{$ord} batch) (see annexure-A for details)"]],
            [[40, '1'], [80, 'Subsequent Year Premium and Commission'], [300, $f($prem)], [400, $f($comm)]],
            [[40, '2'], [80, 'Bonus Commission'], [300, '0'], [400, $f($bonus)]],
            [[40, '3'], [80, 'Total Premium and Commission'], [300, $f($prem)], [400, $f($comm + $bonus)]],
            [[40, '4'], [80, 'Income Tax'], [300, '0'], [400, $f($tds)]],
            [[40, '5'], [80, 'Net Payable (From Comm. Suspense A/c)'], [300, '0'], [400, $f($comm + $bonus - $tds)]],
            [[150, "Commission Bill Voucher Processed on {$processed}"]],
        ];
        foreach ($lines as $i => $l) {
            $rows[] = [[20, (string) ($i + 1)], [40, $l[0]], [170, $l[1]], [220, $l[2]], [260, $l[3]], [310, $l[4]], [360, 'B083'], [400, $l[5]], [460, number_format($l[6], 2, '.', '')], [520, number_format($l[7], 2, '.', '')]];
        }
        $rows[] = [[40, 'Grand Total'], [200, 'Premium : '.$f($prem)], [400, 'Commission : '.$f($comm)]];
        $stream = '';
        $y = 800;
        foreach ($rows as $cells) {
            foreach ($cells as [$x, $t]) {
                $stream .= sprintf("BT %.2F %.2F Td (%s) Tj ET\n", $x, $y, str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t));
            }
            $y -= 14;
        }
        $z = gzcompress($stream);

        return "%PDF-1.3\n3 0 obj\n<</Type /Page /Parent 1 0 R /Contents 4 0 R>>\nendobj\n4 0 obj\n<</Filter /FlateDecode /Length ".strlen($z).">>\nstream\n{$z}\nendstream\nendobj\ntrailer <</Root 1 0 R>>\n%%EOF";
    }

    private function seedBills(): void
    {
        $imp = app(LicImporter::class);
        // yearly policy: 2024 paid on time, 2025 paid late (52 days), 2026 not paid
        $imp->importPdf(self::billPdf(9, 2024, 1, '16/09/2024', [['SHAH AMIT RAJNIKANT', '937707400', '945-15', '05/09/2024', '05/09/2024', '10/09/2024', 20000, 5000]]), 'a.pdf');
        $imp->importPdf(self::billPdf(10, 2025, 2, '31/10/2025', [['SHAH AMIT RAJNIKANT', '937707400', '945-15', '05/09/2025', '05/09/2024', '27/10/2025', 20000, 1500]], 900, 120), 'b.pdf');
        // quarterly policy of the same person (name printed in another order), billed every quarter to Oct 2026
        $imp->importPdf(self::billPdf(7, 2026, 1, '16/07/2026', [['AMIT RAJNIKANT SHAH', '837100001', '745-15', '07/07/2026', '07/04/2026', '10/07/2026', 4000, 800]]), 'c.pdf');
        $imp->importPdf(self::billPdf(10, 2026, 1, '16/10/2026', [['AMIT RAJNIKANT SHAH', '837100001', '745-15', '07/10/2026', '07/04/2026', '12/10/2026', 4000, 800]]), 'd.pdf');
        $imp->importPdf(self::billPdf(11, 2026, 2, '30/11/2026', [['VORA HARSHIT', '837100002', '936-16', '01/11/2026', '01/11/2026', '05/11/2026', 10000, 2500]]), 'e.pdf');
        $imp->finish(true);
    }

    public function test_pdf_text_and_parser_read_a_bill(): void
    {
        $pdf = self::billPdf(10, 2026, 2, '31/10/2026', [['KUHU/LA RAJAT/LP LAKHANI', '937712253', '734-17', '13/08/2026', '13/02/2026', '31/10/2026', 25515, 5103]], 2450.72, 246);
        $bill = LicBillParser::parse(LicPdfText::lines($pdf));
        $this->assertSame([10, 2026, 2], [$bill['month'], $bill['year'], $bill['batch']]);
        $this->assertSame('LIC02495839', $bill['agent_code']);
        $this->assertSame('2026-10-31', $bill['processed_on']->toDateString());
        $this->assertEqualsWithDelta(246.0, $bill['tds'], 0.001);
        $this->assertEqualsWithDelta(2450.72, $bill['bonus'], 0.001);
        $this->assertCount(1, $bill['lines']);
        $l = $bill['lines'][0];
        $this->assertSame(['937712253', '734', 17, 1, 'First Year'], [$l['policy_no'], $l['plan_no'], $l['term'], $l['policy_year'], $l['fy_ren']]);
        $this->assertSame([], $bill['issues']);
    }

    public function test_import_builds_policies_holders_and_instalment_statuses(): void
    {
        $this->seedBills();
        $this->assertSame(5, LicBill::count());
        $this->assertSame(3, LicPolicy::count());
        // "SHAH AMIT RAJNIKANT" and "AMIT RAJNIKANT SHAH" are one person
        $this->assertSame(2, LicPolicyholder::count());
        $yearly = LicPolicy::where('policy_no', '937707400')->first();
        $this->assertSame('Yearly', $yearly->mode);
        $this->assertSame('Jeevan Umang', $yearly->plan_name);
        $this->assertSame('Quarterly', LicPolicy::where('policy_no', '837100001')->first()->mode);

        $rows = (new LicSchedule)->forPolicy($yearly->load('lines.bill'));
        $byDue = $rows->keyBy(fn ($r) => $r['due']->toDateString());
        $this->assertSame(['Paid', 'Within grace'], [$byDue['2024-09-05']['status'], $byDue['2024-09-05']['timing']]);
        $this->assertSame(['Paid', 'Late'], [$byDue['2025-09-05']['status'], $byDue['2025-09-05']['timing']]);
        $this->assertSame(52, $byDue['2025-09-05']['delay']);
        $this->assertSame(7.5, $byDue['2025-09-05']['pct']);
        $this->assertSame('Not paid till date', $byDue['2026-09-05']['status']);

        // duplicate upload is skipped
        $res = app(LicImporter::class)->importPdf(self::billPdf(9, 2024, 1, '16/09/2024', [['SHAH AMIT RAJNIKANT', '937707400', '945-15', '05/09/2024', '05/09/2024', '10/09/2024', 20000, 5000]]), 'again.pdf');
        $this->assertSame('duplicate', $res['status']);
        $this->assertSame(5, LicBill::count());
    }

    public function test_pages_filters_reminders_and_export(): void
    {
        $this->seedBills();
        $holder = LicPolicyholder::where('name', 'like', '%RAJNIKANT%')->first();
        $holder->update(['mobile' => '98250 11111']);

        $this->actingAs($this->partner)->get(route('lic.index'))->assertOk()->assertSee('Client-wise')->assertSee('Shah Amit Rajnikant')->assertSee('Vora Harshit');
        $this->actingAs($this->partner)->get(route('lic.index', ['holder' => $holder->id]))->assertOk()->assertSee('937707400')->assertSee('7 shown');
        $this->actingAs($this->partner)->get(route('lic.index', ['status' => 'Not paid till date']))->assertOk()->assertSee('Not paid till date');
        $this->actingAs($this->partner)->get(route('lic.index', ['export' => 'xlsx']))->assertOk()->assertDownload();

        $this->actingAs($this->partner)->get(route('lic.holders.show', $holder))->assertOk()
            ->assertSee('Every instalment')->assertSee('Paid · late')->assertSee('Paid · within grace')->assertSee('Not paid till date')
            ->assertSee('Commission % by policy year')->assertSee('7.50%');

        $this->actingAs($this->partner)->get(route('lic.reminders'))->assertOk()->assertSee('937707400')->assertSee('919825011111');
        $this->actingAs($this->partner)->postJson(route('lic.reminders.sent'), ['policy_id' => LicPolicy::where('policy_no', '937707400')->value('id'),
            'due' => '2026-09-05', 'kind' => 'overdue', 'lang' => 'gu'])->assertOk()->assertJsonPath('sent_by', 'Rajat Lakhani');
        $this->assertSame(1, LicReminderLog::count());

        $this->actingAs($this->partner)->get(route('lic.holders', ['export' => 'xlsx']))->assertOk()->assertDownload();
        $this->actingAs($this->partner)->get(route('lic.settings'))->assertOk()->assertSee('Commission bills saved (5)');
    }

    public function test_upload_master_edit_and_policy_mode(): void
    {
        $file = UploadedFile::fake()->createWithContent('bill.pdf', self::billPdf(11, 2026, 2, '30/11/2026', [['VORA HARSHIT', '837100002', '936-16', '01/11/2026', '01/11/2026', '05/11/2026', 10000, 2500]]));
        $this->actingAs($this->partner)->post(route('lic.upload'), ['files' => [$file]])->assertRedirect()->assertSessionHas('success');
        $holder = LicPolicyholder::first();
        $this->actingAs($this->partner)->put(route('lic.holders.update', $holder), ['name' => 'VORA HARSHIT', 'mobile' => '9000000001', 'language' => 'gu',
            'reminders_enabled' => '1', 'greet_as' => 'Harshitbhai'])->assertRedirect(route('lic.holders.show', $holder));
        $this->assertSame('Harshitbhai', $holder->fresh()->greeting());
        $policy = LicPolicy::first();
        $this->assertSame('assumed', $policy->mode_source);
        $this->actingAs($this->partner)->put(route('lic.policies.update', $policy), ['lic_policyholder_id' => $holder->id, 'mode' => 'Yearly',
            'status' => 'active', 'reminders_enabled' => '1'])->assertRedirect();
        $this->assertSame(['Yearly', 'manual'], [$policy->fresh()->mode, $policy->fresh()->mode_source]);
    }

    public function test_gmail_sync_reads_new_bills_and_plan_names_once(): void
    {
        $pdf = self::billPdf(7, 2026, 2, '31/07/2026', [['LAKHANI HITESH MUKUNDLAL', '837195167', '760-10', '23/07/2026', '23/07/2026', '29/07/2026', 8554, 1710.8]]);
        $fake = new class('a@b.c', 'x', $pdf) extends LicGmailClient
        {
            public function __construct(string $u, string $p, private string $pdf)
            {
                parent::__construct($u, $p);
            }

            public function connect(): void {}

            public function close(): void {}

            public function search(string $q): array
            {
                return str_contains($q, 'Commission Bill') ? [11] : [21];
            }

            public function message(int $uid): array
            {
                return ['message_id' => 'x', 'subject' => 'Agency Commission Bill', 'date' => null, 'pdfs' => [['name' => 'CM-839-20260702-02495839.pdf', 'type' => 'application/pdf', 'data' => $this->pdf]]];
            }

            public function subject(int $uid): string
            {
                return "Policy Number 837195167 allotted forLIC's Bima Jyoti, ACCESS ID 10078599726";
            }
        };
        \App\Models\Setting::set('lic_gmail_user', 'a@b.c');
        $sync = app(LicGmailSync::class);
        $res = $sync->run(120, $fake);
        $this->assertTrue($res['ok']);
        $this->assertSame(1, $res['imported']);
        $this->assertSame('Bima Jyoti', LicPolicy::first()->plan_name);
        $again = $sync->run(120, $fake);
        $this->assertSame(0, $again['imported']);
        $this->assertSame(1, LicBill::count());
    }

    public function test_bonus_is_credited_to_first_year_participating_policies(): void
    {
        $imp = app(LicImporter::class);
        // 40% of first-year commission of Jeevan Umang (1023.80 + 857.00); Bima Jyoti (760) earns none
        $imp->importPdf(self::billPdf(7, 2026, 2, '31/07/2026', [
            ['AGRAWAL MIHIR', '837195159', '745-15', '26/07/2026', '26/07/2026', '28/07/2026', 5119, 1023.8],
            ['LAKHANI HITESH MUKUNDLAL', '837195167', '760-10', '23/07/2026', '23/07/2026', '29/07/2026', 8554, 1710.8],
            ['LAKHANI BANSI KAMLESHBHAI', '837195177', '715-15', '28/07/2026', '28/07/2026', '30/07/2026', 4285, 857.0],
        ], 752.32, 0), 'bonus.pdf');
        // a bill whose bonus has no first-year line stays unallocated
        $imp->importPdf(self::billPdf(10, 2025, 2, '31/10/2025', [['SHAH AMIT RAJNIKANT', '937707400', '945-15', '05/09/2025', '05/09/2024', '27/10/2025', 20000, 1500]], 900, 0), 'b.pdf');
        $imp->finish(true);

        $bonus = fn ($p) => \App\Models\LicBillLine::whereHas('policy', fn ($q) => $q->where('policy_no', $p))->sum('bonus');
        $this->assertEqualsWithDelta(409.52, $bonus('837195159'), 0.001);
        $this->assertEqualsWithDelta(0.0, $bonus('837195167'), 0.001);
        $this->assertEqualsWithDelta(342.80, $bonus('837195177'), 0.001);
        $this->assertEqualsWithDelta(900.0, LicBill::whereDate('bill_month', '2025-10-01')->value('bonus_unallocated'), 0.001);

        $holder = LicPolicyholder::where('name', 'AGRAWAL MIHIR')->first();
        $this->actingAs($this->partner)->get(route('lic.holders.show', $holder))->assertOk()->assertSee('Bonus commission')->assertSee('409.52')->assertSee('28.00%');
        $this->actingAs($this->partner)->get(route('lic.index'))->assertOk()->assertSee('Incl. bonus %')->assertSee('could not be tied to a policy');
    }

    public function test_mime_attachments_are_decoded(): void
    {
        $raw = "Subject: =?UTF-8?B?QmlsbA==?=\r\nContent-Type: multipart/mixed; boundary=\"XX\"\r\n\r\n--XX\r\nContent-Type: text/plain\r\n\r\nhello\r\n--XX\r\nContent-Type: application/pdf; name=\"CM.pdf\"\r\nContent-Disposition: attachment; filename=\"CM.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode('%PDF-1.3 test'))."--XX--\r\n";
        $a = LicMime::attachments($raw);
        $this->assertCount(1, $a);
        $this->assertSame(['CM.pdf', '%PDF-1.3 test'], [$a[0]['name'], $a[0]['data']]);
        $this->assertSame('Bill', LicGmailClient::header($raw, 'Subject'));
    }

    public function test_staff_and_other_firms_cannot_see_lic_data(): void
    {
        $this->seedBills();
        $holder = LicPolicyholder::first();
        $staff = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'staff', 'module_access' => ModuleAccess::defaultsForRole('staff')]);
        $this->actingAs($staff)->get(route('lic.index'))->assertForbidden();

        $other = Organization::create(['name' => 'Other', 'slug' => 'other-lic', 'is_active' => true]);
        $outsider = User::factory()->create(['organization_id' => $other->id, 'role' => 'partner', 'module_access' => ModuleAccess::defaultsForRole('partner')]);
        OrganizationContext::set($other->id);
        $this->actingAs($outsider)->get(route('lic.holders.show', $holder->id))->assertNotFound();
        $this->actingAs($outsider)->get(route('lic.index'))->assertOk()->assertDontSee('Rajnikant')->assertSee('No LIC commission bills yet');
    }
}
