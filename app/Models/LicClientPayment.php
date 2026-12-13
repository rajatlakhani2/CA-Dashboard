<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A premium the client says they have paid, recorded before LIC's commission bill shows it. */
class LicClientPayment extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['lic_policy_id', 'due_date', 'paid_on', 'amount', 'note', 'marked_by'];

    protected $casts = ['due_date' => 'date', 'paid_on' => 'date', 'amount' => 'float'];

    public function policy()
    {
        return $this->belongsTo(LicPolicy::class, 'lic_policy_id');
    }

    public function marker()
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
