<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A mutual fund investor (as named on Prudent's deal slip). */
class MfClient extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['name', 'family', 'other_names', 'mobile', 'email', 'pan', 'lic_policyholder_id', 'notes'];

    protected $casts = ['other_names' => 'array'];

    public function lines()
    {
        return $this->hasMany(MfTrailLine::class);
    }

    public function clawbacks()
    {
        return $this->hasMany(MfClawback::class);
    }

    public function licHolder()
    {
        return $this->belongsTo(LicPolicyholder::class, 'lic_policyholder_id');
    }

    public function merges()
    {
        return $this->hasMany(MfClientMerge::class, 'kept_client_id')->latest('id');
    }

    public function displayName(): string
    {
        return \App\Services\Lic\LicPolicyholderName::readable($this->name);
    }
}
