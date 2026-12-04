<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A meeting with a client, booked from the calendar or the quick + button. */
class Meeting extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_DONE = 'done';

    public const STATUS_CANCELLED = 'cancelled';

    /** Reminder choices (minutes before the start). */
    public const REMIND_OPTIONS = [0 => 'No reminder', 15 => '15 minutes before', 30 => '30 minutes before', 60 => '1 hour before', 120 => '2 hours before', 1440 => '1 day before'];

    protected $fillable = [
        'client_id', 'user_id', 'created_by', 'title', 'starts_at', 'ends_at', 'location', 'notes',
        'remind_minutes', 'reminded_at', 'status', 'client_whatsapp_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'reminded_at' => 'datetime',
        'client_whatsapp_at' => 'datetime',
        'remind_minutes' => 'integer',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Partners and managers see every meeting in the firm; others see meetings they attend or booked. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->hasRole('partner', 'manager')) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('user_id', $user->id)->orWhere('created_by', $user->id));
    }

    public function scopeUpcoming(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_SCHEDULED)->where(function ($w) {
            $w->where('ends_at', '>=', now())->orWhere(fn ($x) => $x->whereNull('ends_at')->where('starts_at', '>=', now()->subHour()));
        });
    }

    public function canBeManagedBy(User $user): bool
    {
        return $user->hasRole('partner', 'manager') || (int) $this->user_id === (int) $user->id || (int) $this->created_by === (int) $user->id;
    }

    public function timeLabel(): string
    {
        $s = $this->starts_at->format('g:i A');

        return $this->ends_at ? $s.' – '.$this->ends_at->format('g:i A') : $s;
    }

    public function isOnlineLink(): bool
    {
        return (bool) preg_match('#^https?://#i', (string) $this->location);
    }

    public function clientPhone(): ?string
    {
        return \App\Services\WhatsAppService::normalise($this->client?->primary_contact_phone);
    }

    /** WhatsApp message telling the client about this meeting. */
    public function clientMessage(string $lang = 'en'): string
    {
        $firm = \App\Support\AutomationSettings::firmName();
        $name = $this->client?->primary_contact_name ?: ($this->client?->name ?? '');
        $time = $this->starts_at->format('g:i A').($this->ends_at ? ' – '.$this->ends_at->format('g:i A') : '');
        if ($lang === 'gu') {
            $date = $this->starts_at->day.' '.\App\Models\RecurringReminderRun::monthName($this->starts_at, 'gu', false).' '.$this->starts_at->year;

            return "નમસ્તે {$name},\n\nઆપણી મીટિંગની યાદી:\n*{$this->title}*\n📅 {$date}, {$time}"
                .($this->location ? ($this->isOnlineLink() ? "\n🔗 {$this->location}" : "\n📍 {$this->location}") : '')
                ."\n\nકૃપા કરીને સમયની પુષ્ટિ કરશો.\n\nઆભાર,\n{$firm}";
        }

        return "Dear {$name},\n\nThis is a reminder of our meeting:\n*{$this->title}*\n📅 {$this->starts_at->format('l, j M Y')}, {$time}"
            .($this->location ? ($this->isOnlineLink() ? "\n🔗 Join: {$this->location}" : "\n📍 {$this->location}") : '')
            ."\n\nKindly confirm the time.\n\nRegards,\n{$firm}";
    }

    /** Data for the shared WhatsApp compose window. */
    public function whatsappPayload(): array
    {
        return [
            'title' => 'WhatsApp '.($this->client?->name ?? 'client'),
            'phone' => $this->clientPhone(),
            'en' => $this->clientMessage('en'),
            'gu' => $this->clientMessage('gu'),
            'mark_url' => route('meetings.client-whatsapp', $this),
            'ai' => ['purpose' => 'meeting', 'meeting_id' => $this->id],
        ];
    }
}
