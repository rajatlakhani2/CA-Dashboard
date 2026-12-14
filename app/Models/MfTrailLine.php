<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One trail-commission line: a purchase lot of a folio/scheme for a period, with average assets, rate and brokerage. */
class MfTrailLine extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['pay_month' => 'date', 'tran_date' => 'date', 'date_from' => 'date', 'date_to' => 'date',
        'avg_assets' => 'float', 'rate' => 'float', 'brokerage' => 'float', 'tran_amount' => 'float'];

    public function bill()
    {
        return $this->belongsTo(MfBill::class, 'mf_bill_id');
    }

    public function client()
    {
        return $this->belongsTo(MfClient::class, 'mf_client_id');
    }
}
