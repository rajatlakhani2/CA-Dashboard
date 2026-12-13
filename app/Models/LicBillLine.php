<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicBillLine extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['lic_bill_id', 'lic_policy_id', 'holder_name', 'due_date', 'risk_date', 'adj_date', 'premium', 'commission', 'bonus',
        'policy_year', 'premium_type', 'fy_ren'];

    protected $casts = ['due_date' => 'date', 'risk_date' => 'date', 'adj_date' => 'date', 'premium' => 'float', 'commission' => 'float', 'bonus' => 'float'];

    public function bill()
    {
        return $this->belongsTo(LicBill::class, 'lic_bill_id');
    }

    public function policy()
    {
        return $this->belongsTo(LicPolicy::class, 'lic_policy_id');
    }
}
