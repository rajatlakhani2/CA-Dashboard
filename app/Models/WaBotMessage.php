<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaBotMessage extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['user_id', 'direction', 'chat_id', 'wa_message_id', 'text', 'intent', 'status', 'subject_type', 'subject_id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Link to what the bot created (task, meeting…), for the conversation page. */
    public function subjectUrl(): ?string
    {
        if (! $this->subject_id) {
            return null;
        }

        return match ($this->subject_type) {
            'task' => route('tasks.edit', $this->subject_id),
            'meeting' => \Illuminate\Support\Facades\Route::has('meetings.index') ? route('meetings.index') : null,
            'client' => route('clients.show', $this->subject_id),
            'renewal' => \Illuminate\Support\Facades\Route::has('personal-renewals.index') ? route('personal-renewals.index') : null,
            'worksheet' => \Illuminate\Support\Facades\Route::has('billing.index') ? route('billing.index') : null,
            default => null,
        };
    }
}
