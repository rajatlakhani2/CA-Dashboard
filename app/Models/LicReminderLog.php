<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicReminderLog extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['lic_policy_id', 'due_date', 'kind', 'lang', 'sent_by', 'sent_at'];

    protected $casts = ['due_date' => 'date', 'sent_at' => 'datetime'];

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
