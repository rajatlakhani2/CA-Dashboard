<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Two MF client records merged (same person, two spellings); kept so the merge can be undone. */
class MfClientMerge extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['kept_client_id', 'merged_name', 'merged_client', 'merged_by', 'undone_at', 'undone_by'];

    protected $casts = ['merged_client' => 'array', 'undone_at' => 'datetime'];

    public function kept()
    {
        return $this->belongsTo(MfClient::class, 'kept_client_id');
    }

    public function merger()
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
