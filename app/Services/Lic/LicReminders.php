<?php

namespace App\Services\Lic;

use App\Models\LicPolicy;
use App\Models\LicReminderLog;
use App\Services\WhatsApp\PersonalWhatsApp;
use App\Support\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Premium reminders: who to remind today, the WhatsApp text (English / Gujarati), and the daily list to the firm owner. */
class LicReminders
{
    public static function inr(?float $v, int $dec = 0): string
    {
        if ($v === null) {
            return '';
        }
        $neg = $v < 0;
        $v = abs($v);
        $int = (string) floor($v);
        $frac = $dec ? '.'.str_pad((string) round(($v - floor($v)) * 10 ** $dec), $dec, '0', STR_PAD_LEFT) : '';
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest.','.$last3;
        }

        return ($neg ? '-' : '').$int.$frac;
    }

    /** @return Collection<int, array<string, mixed>> instalments to remind about, soonest first */
    public static function candidates(?Carbon $asOf = null): Collection
    {
        $schedule = new LicSchedule($asOf, 2);
        $asOf = $schedule->asOf();
        $before = LicSettings::int('lic_remind_days_before');
        $policies = LicPolicy::query()->where('status', 'active')->where('reminders_enabled', true)
            ->with(['holder', 'lines.bill'])->get()
            ->filter(fn ($p) => ! $p->holder || $p->holder->reminders_enabled);

        $logs = LicReminderLog::query()->with('sender')->where('due_date', '>=', $asOf->copy()->subMonths(7))->get()
            ->groupBy(fn ($l) => $l->lic_policy_id.'|'.$l->due_date->format('Y-m-d'));

        return $schedule->forPolicies($policies)->filter(function ($r) use ($asOf, $before) {
            return ($r['status'] === LicSchedule::UPCOMING && $r['due']->lte($asOf->copy()->addDays($before)))
                || $r['status'] === LicSchedule::DUE
                || ($r['status'] === LicSchedule::NOT_PAID && $r['due']->gte($asOf->copy()->subMonths(6)));
        })->map(function ($r) use ($policies, $logs) {
            $p = $policies->firstWhere('id', $r['policy_id']);
            $kind = $r['status'] === LicSchedule::UPCOMING ? 'before' : ($r['status'] === LicSchedule::DUE ? 'grace' : 'overdue');
            $last = ($logs[$r['policy_id'].'|'.$r['due']->format('Y-m-d')] ?? collect())->sortByDesc('sent_at')->first();

            return $r + [
                'kind' => $kind,
                'phone' => $p->holder?->whatsappNumber(),
                'holder_lang' => $p->holder?->language === 'gu' ? 'gu' : 'en',
                'en' => self::message($r, $p, 'en', $kind),
                'gu' => self::message($r, $p, 'gu', $kind),
                'sent' => $last?->sent_at?->timezone('Asia/Kolkata')->format('j M, g:i A'),
                'sent_by' => $last?->sender?->name,
            ];
        })->sortBy(fn ($r) => $r['due']->format('Ymd'))->values();
    }

    /** Plain rows for the WhatsApp buttons on the page. */
    public static function forView(Collection $candidates): Collection
    {
        return $candidates->map(fn ($r) => [
            'key' => $r['policy_id'].'|'.$r['due']->toDateString(), 'policy_id' => $r['policy_id'], 'due' => $r['due']->toDateString(),
            'due_label' => $r['due']->format('d M Y'), 'holder' => LicPolicyholderName::readable($r['holder']),
            'holder_url' => $r['holder_id'] ? route('lic.holders.show', $r['holder_id']) : null,
            'policy_no' => $r['policy_no'], 'plan' => $r['plan'], 'premium' => self::inr($r['premium']), 'kind' => $r['kind'],
            'phone' => $r['phone'], 'en' => $r['en'], 'gu' => $r['gu'], 'sent' => $r['sent'], 'sent_by' => $r['sent_by'],
        ])->values();
    }

    public static function message(array $r, LicPolicy $p, string $lang, string $kind): string
    {
        $first = $p->holder?->greeting() ?? LicPolicyholderName::greeting($p->holder_name);
        $sender = LicSettings::senderName();
        $plan = $p->plan_name ? "LIC {$p->plan_name}" : 'LIC';
        $amt = '₹'.self::inr($r['premium']);
        $due = $r['due']->format('d-m-Y');
        $graceEnd = $r['due']->copy()->addDays(LicSettings::graceDays($p->mode))->format('d-m-Y');

        if ($lang === 'gu') {
            return match ($kind) {
                'before' => "નમસ્તે {$first},\nઆપની {$plan} પોલિસી નં. {$p->policy_no} નું {$amt} નું પ્રીમિયમ {$due} ના રોજ ભરવાનું છે. કૃપા કરીને સમયસર ભરી દેશો.\n– {$sender}",
                'grace' => "નમસ્તે {$first},\nઆપની {$plan} પોલિસી નં. {$p->policy_no} નું {$amt} નું પ્રીમિયમ {$due} ના રોજ ભરવાનું હતું. પોલિસી ચાલુ રાખવા કૃપા કરીને {$graceEnd} પહેલાં ભરી દેશો.\n– {$sender}",
                default => "નમસ્તે {$first},\nઆપની {$plan} પોલિસી નં. {$p->policy_no} નું {$amt} નું પ્રીમિયમ {$due} ના રોજ ભરવાનું હતું, જે હજુ બાકી છે. પોલિસી લેપ્સ ન થાય તે માટે કૃપા કરીને વહેલી તકે ભરી દેશો.\n– {$sender}",
            };
        }

        return match ($kind) {
            'before' => "Dear {$first},\nThe premium of {$amt} for your {$plan} policy no. {$p->policy_no} is due on {$due}. Kindly pay it on time.\n– {$sender}",
            'grace' => "Dear {$first},\nThe premium of {$amt} for your {$plan} policy no. {$p->policy_no} was due on {$due}. Please pay it before {$graceEnd} to keep the policy in force.\n– {$sender}",
            default => "Dear {$first},\nThe premium of {$amt} for your {$plan} policy no. {$p->policy_no} was due on {$due} and is still unpaid. Please pay it at the earliest so that the policy does not lapse.\n– {$sender}",
        };
    }

    /** The daily list sent to the firm owner's own WhatsApp. Returns null when there is nothing to say. */
    public static function digestText(?Carbon $asOf = null): ?string
    {
        $rows = self::candidates($asOf);
        if ($rows->isEmpty()) {
            return null;
        }
        $fmt = fn ($r) => '• '.$r['holder'].' – '.$r['policy_no'].' – ₹'.self::inr($r['premium']).' – '.$r['due']->format('d M').($r['sent'] ? ' (reminded '.$r['sent'].')' : '');
        $parts = ['*LIC premiums – '.Carbon::now('Asia/Kolkata')->format('d M Y').'*'];
        foreach (['before' => 'Due soon', 'grace' => 'Due, in grace period', 'overdue' => 'Not paid till date'] as $kind => $title) {
            $list = $rows->where('kind', $kind);
            if ($list->isNotEmpty()) {
                $parts[] = "\n{$title} ({$list->count()}):\n".$list->map($fmt)->implode("\n");
            }
        }
        $parts[] = "\nSend reminders: ".route('lic.reminders');

        return implode("\n", $parts);
    }

    /** @return array{sent: bool, message: string} */
    public static function sendDigest(?Carbon $asOf = null): array
    {
        $text = self::digestText($asOf);
        if (! $text) {
            return ['sent' => false, 'message' => 'Nothing due.'];
        }
        $res = PersonalWhatsApp::send(OrganizationContext::id(), $text);

        return ['sent' => (bool) ($res['success'] ?? false), 'message' => (string) ($res['message'] ?? '')];
    }
}
