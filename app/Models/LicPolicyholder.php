<?php

namespace App\Models;

use App\Services\WhatsAppService;
use Illuminate\Database\Eloquent\Model;

class LicPolicyholder extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['name', 'mobile', 'email', 'dob', 'address', 'city', 'pan', 'language', 'reminders_enabled', 'notes', 'greet_as'];

    protected $casts = ['dob' => 'date', 'reminders_enabled' => 'boolean'];

    public function policies()
    {
        return $this->hasMany(LicPolicy::class)->orderBy('commencement_date');
    }

    public function greeting(): string
    {
        return filled($this->greet_as) ? $this->greet_as : \App\Services\Lic\LicPolicyholderName::greeting($this->name);
    }

    public function displayName(): string
    {
        return \App\Services\Lic\LicPolicyholderName::readable($this->name);
    }

    public function whatsappNumber(): ?string
    {
        return WhatsAppService::normalise($this->mobile);
    }
}
