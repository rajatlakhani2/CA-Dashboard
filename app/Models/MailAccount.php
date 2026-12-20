<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** A mailbox the mail tracker reads (Gmail with App Password, or a hosting mailbox over IMAP). */
class MailAccount extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['email', 'provider', 'host', 'port', 'username', 'secret', 'sent_folder', 'state', 'first_days', 'is_active', 'last_synced_at', 'last_error'];

    protected $hidden = ['secret'];

    protected $casts = ['state' => 'array', 'is_active' => 'boolean', 'last_synced_at' => 'datetime'];

    public function setPassword(string $plain): void
    {
        $this->secret = Crypt::encryptString($plain);
    }

    public function password(): string
    {
        try {
            return Crypt::decryptString((string) $this->secret);
        } catch (\Throwable) {
            return '';
        }
    }

    public function messages()
    {
        return $this->hasMany(MailMessage::class);
    }
}
