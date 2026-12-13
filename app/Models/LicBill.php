<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicBill extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['agent_code', 'bill_month', 'batch', 'processed_on', 'total_premium', 'total_commission', 'bonus', 'bonus_unallocated', 'tds',
        'net_payable', 'source', 'file_name', 'file_hash', 'issues'];

    protected $casts = ['bill_month' => 'date', 'processed_on' => 'date', 'issues' => 'array', 'total_premium' => 'float',
        'total_commission' => 'float', 'bonus' => 'float', 'bonus_unallocated' => 'float', 'tds' => 'float', 'net_payable' => 'float'];

    public function lines()
    {
        return $this->hasMany(LicBillLine::class);
    }

    public function label(): string
    {
        $n = $this->batch;
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $this->bill_month->format('M Y').' · '.$n.$suffix.' batch';
    }
}
