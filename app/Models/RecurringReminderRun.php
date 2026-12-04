<?php

namespace App\Models;

use App\Services\WhatsAppService;
use App\Support\AutomationSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** One client's reminder for one month: WhatsApp sent or not, and the task created for it. */
class RecurringReminderRun extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    private const GU_MONTHS = ['જાન્યુઆરી', 'ફેબ્રુઆરી', 'માર્ચ', 'એપ્રિલ', 'મે', 'જૂન', 'જુલાઈ', 'ઓગસ્ટ', 'સપ્ટેમ્બર', 'ઓક્ટોબર', 'નવેમ્બર', 'ડિસેમ્બર'];

    protected $fillable = [
        'recurring_reminder_id', 'client_id', 'period', 'send_date', 'due_date', 'task_id',
        'wa_sent_at', 'wa_sent_by', 'wa_lang',
    ];

    protected $casts = [
        'send_date' => 'date',
        'due_date' => 'date',
        'wa_sent_at' => 'datetime',
    ];

    public function reminder()
    {
        return $this->belongsTo(RecurringReminder::class, 'recurring_reminder_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class)->withoutGlobalScopes();
    }

    public function task()
    {
        return $this->belongsTo(Task::class)->withoutGlobalScopes();
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'wa_sent_by');
    }

    public function phone(): ?string
    {
        return WhatsAppService::normalise($this->client?->primary_contact_phone);
    }

    public static function monthName(Carbon $d, string $lang, bool $withYear = true): string
    {
        $name = $lang === 'gu' ? self::GU_MONTHS[$d->month - 1] : $d->format('F');

        return $withYear ? $name.' '.$d->year : $name;
    }

    /** The calendar quarter before the given month, e.g. "April–June 2026". */
    public static function quarterBefore(Carbon $month, string $lang): string
    {
        $end = $month->copy()->startOfMonth()->subMonthNoOverflow();
        $end = $end->copy()->month((int) (ceil($end->month / 3) * 3));
        if ($end->gte($month->copy()->startOfMonth())) {
            $end->subMonthsNoOverflow(3);
        }
        $start = $end->copy()->subMonthsNoOverflow(2);

        return self::monthName($start, $lang, false).'–'.self::monthName($end, $lang);
    }

    public function message(string $lang = 'en'): string
    {
        $r = $this->reminder;
        $tpl = $lang === 'gu' ? ($r->message_gu ?: RecurringReminder::DEFAULT_GU) : ($r->message_en ?: RecurringReminder::DEFAULT_EN);
        $month = RecurringReminder::monthStart($this->period);
        $due = $this->due_date
            ? ($lang === 'gu' ? $this->due_date->day.' '.self::monthName($this->due_date, 'gu', false) : $this->due_date->format('j M Y'))
            : ($lang === 'gu' ? 'વહેલી તકે' : 'the earliest');

        return strtr($tpl, [
            '{client}' => $this->client?->primary_contact_name ?: ($this->client?->name ?? ''),
            '{title}' => $r->title,
            '{month}' => self::monthName($month, $lang),
            '{prev_month}' => self::monthName($month->copy()->subMonthNoOverflow(), $lang),
            '{prev_quarter}' => self::quarterBefore($month, $lang),
            '{due_date}' => $due,
            '{firm}' => AutomationSettings::firmName(),
        ]);
    }

    public function waLink(string $lang = 'en'): string
    {
        return 'https://wa.me/'.($this->phone() ?? '').'?text='.rawurlencode($this->message($lang));
    }
}
