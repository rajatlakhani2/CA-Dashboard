<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Two policyholder records found to be the same person, merged; kept so the merge can be undone. */
class LicHolderMerge extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['kept_holder_id', 'merged_name', 'merged_holder', 'policy_ids', 'merged_by', 'undone_at', 'undone_by'];

    protected $casts = ['merged_holder' => 'array', 'policy_ids' => 'array', 'undone_at' => 'datetime'];

    public function kept()
    {
        return $this->belongsTo(LicPolicyholder::class, 'kept_holder_id');
    }

    public function merger()
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
