<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicPolicy extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public const MODES = ['Monthly' => 1, 'Quarterly' => 3, 'Half-yearly' => 6, 'Yearly' => 12];

    protected $fillable = ['lic_policyholder_id', 'policy_no', 'holder_name', 'plan_no', 'plan_name', 'term', 'commencement_date',
        'premium', 'mode', 'mode_source', 'agent_code', 'status', 'reminders_enabled', 'notes'];

    protected $casts = ['commencement_date' => 'date', 'premium' => 'float', 'reminders_enabled' => 'boolean', 'term' => 'integer'];

    public function holder()
    {
        return $this->belongsTo(LicPolicyholder::class, 'lic_policyholder_id');
    }

    public function lines()
    {
        return $this->hasMany(LicBillLine::class)->orderBy('due_date');
    }

    public function clientPayments()
    {
        return $this->hasMany(LicClientPayment::class);
    }

    public function reminderLogs()
    {
        return $this->hasMany(LicReminderLog::class);
    }

    public function planLabel(): string
    {
        return trim(($this->plan_no ?? '').' '.($this->plan_name ?? ''));
    }

    public function modeMonths(): ?int
    {
        return self::MODES[$this->mode] ?? null;
    }
}
