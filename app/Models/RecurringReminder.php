<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A monthly reminder: on a fixed day each month it lists the chosen clients so their
 * WhatsApp reminder can be sent one by one (wa.me, like IPO Manager), creates a task per
 * client, and tells the assigned staff member and the partner.
 */
class RecurringReminder extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public const PLACEHOLDERS = ['{client}', '{title}', '{month}', '{prev_month}', '{prev_quarter}', '{due_date}', '{firm}'];

    public const DEFAULT_QUARTER_EN = "Dear {client},\n\nGentle reminder for *{title}* ({prev_quarter}). Kindly send the required details by {due_date}.\n\nThank you,\n{firm}";

    public const DEFAULT_QUARTER_GU = "નમસ્તે {client},\n\n*{title}* ({prev_quarter}) માટે યાદી. કૃપા કરીને જરૂરી વિગતો {due_date} સુધીમાં મોકલશો.\n\nઆભાર,\n{firm}";

    public const DEFAULT_EN = "Dear {client},\n\nGentle reminder for *{title}* ({prev_month}). Kindly send the required details by {due_date}.\n\nThank you,\n{firm}";

    public const DEFAULT_GU = "નમસ્તે {client},\n\n*{title}* ({prev_month}) માટે યાદી. કૃપા કરીને જરૂરી વિગતો {due_date} સુધીમાં મોકલશો.\n\nઆભાર,\n{firm}";

    protected $fillable = [
        'title', 'message_en', 'message_gu', 'send_day', 'due_day', 'assigned_to',
        'create_task', 'notify_staff', 'notify_me', 'is_active', 'created_by', 'months', 'auto_key',
    ];

    protected $casts = [
        'send_day' => 'integer',
        'due_day' => 'integer',
        'create_task' => 'boolean',
        'notify_staff' => 'boolean',
        'notify_me' => 'boolean',
        'is_active' => 'boolean',
        'months' => 'array',
    ];

    public function clients()
    {
        return $this->belongsToMany(Client::class, 'recurring_reminder_clients')->withoutGlobalScopes();
    }

    public function runs()
    {
        return $this->hasMany(RecurringReminderRun::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Partners and managers see every reminder; others only the ones assigned to them. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return in_array($user->role, ['partner', 'manager'], true) ? $q : $q->where('assigned_to', $user->id);
    }

    public static function monthStart(?string $period = null): Carbon
    {
        $tz = \App\Support\AutomationSettings::TIMEZONE;
        if ($period && preg_match('/^\d{4}-\d{2}$/', $period)) {
            return Carbon::createFromFormat('Y-m-d', $period.'-01', $tz)->startOfDay();
        }

        return Carbon::now($tz)->startOfMonth();
    }

    public function sendDateFor(Carbon $month): Carbon
    {
        $m = $month->copy()->startOfMonth();

        return $m->day(min($this->send_day, $m->daysInMonth));
    }

    public function dueDateFor(Carbon $month): ?Carbon
    {
        if (! $this->due_day) {
            return null;
        }
        $m = $month->copy()->startOfMonth();
        if ($this->due_day < $this->send_day) {
            $m->addMonthNoOverflow();
        }

        return $m->day(min($this->due_day, $m->daysInMonth));
    }

    public static function dayLabel(int $d): string
    {
        $suffix = ($d % 100 >= 11 && $d % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$d % 10] ?? 'th');

        return $d.$suffix;
    }

    /** Does this reminder run in the given calendar month (1–12)? Empty = every month. */
    public function runsInMonth(int $month): bool
    {
        return empty($this->months) || in_array($month, array_map('intval', $this->months), true);
    }

    public function scheduleLabel(): string
    {
        $when = empty($this->months) ? 'Every month' : collect($this->months)->map('intval')->sort()->map(fn ($m) => Carbon::create(2000, $m, 1)->format('M'))->implode(', ');

        return $when.' on the '.self::dayLabel($this->send_day).($this->send_day >= 29 ? ' (or last day)' : '')
            .($this->due_day ? ' · deadline '.self::dayLabel($this->due_day) : '');
    }
}
