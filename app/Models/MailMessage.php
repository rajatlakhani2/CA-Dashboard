<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailMessage extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public const STATUSES = ['new' => 'New', 'action' => 'Action needed', 'waiting' => 'Waiting on client', 'done' => 'Done', 'ignored' => 'Ignored'];

    protected $guarded = ['id'];

    protected $casts = ['attachments' => 'array', 'sent_at' => 'datetime', 'due_date' => 'date', 'replied_at' => 'datetime', 'answered_at' => 'datetime'];

    public function account()
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    /** The other side of the conversation: sender for received mail, first recipient for sent mail. */
    public function counterpart(): string
    {
        return $this->folder === 'in' ? ($this->from_name ?: $this->from_email) : (string) (explode(',', (string) $this->to_emails)[0] ?? '');
    }

    /** Link that opens this email in Gmail (search by Message-ID). */
    public function webUrl(): ?string
    {
        if (! $this->message_id || ($this->account?->provider !== 'gmail')) {
            return null;
        }

        return 'https://mail.google.com/mail/u/?authuser='.urlencode((string) $this->account->email).'#search/rfc822msgid%3A'.rawurlencode($this->message_id);
    }
}
