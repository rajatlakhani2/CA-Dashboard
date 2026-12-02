<?php

namespace App\Mail;

use App\Models\Meeting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MeetingReminderMail extends Mailable
{
    public function __construct(public Meeting $meeting)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Meeting at '.$this->meeting->starts_at->format('g:i A').': '.$this->meeting->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.meetings.reminder');
    }
}
