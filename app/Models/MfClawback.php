<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Commission recovered by Prudent when units were redeemed early (deducted from a bill). */
class MfClawback extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['pay_month' => 'date', 'tran_date' => 'date', 'redeemed_on' => 'date', 'amount' => 'float', 'units' => 'float'];

    public function bill()
    {
        return $this->belongsTo(MfBill::class, 'mf_bill_id');
    }

    public function client()
    {
        return $this->belongsTo(MfClient::class, 'mf_client_id');
    }
}
