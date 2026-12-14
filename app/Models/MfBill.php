<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One monthly brokerage bill (Prudent "Commission Deal Slip"). */
class MfBill extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['source', 'bill_ref', 'pay_month', 'amount', 'broker_code', 'payee', 'bank_name', 'cheque_no', 'trail_total',
        'clawback_total', 'avg_assets_total', 'line_count', 'period_from', 'period_to', 'content_hash', 'file_name', 'imported_by'];

    protected $casts = ['pay_month' => 'date', 'period_from' => 'date', 'period_to' => 'date', 'amount' => 'float', 'trail_total' => 'float',
        'clawback_total' => 'float', 'avg_assets_total' => 'float'];

    public function lines()
    {
        return $this->hasMany(MfTrailLine::class);
    }

    public function clawbacks()
    {
        return $this->hasMany(MfClawback::class);
    }

    public function net(): float
    {
        return round($this->trail_total - $this->clawback_total, 2);
    }

    public function label(): string
    {
        return $this->pay_month->format('M Y');
    }
}
