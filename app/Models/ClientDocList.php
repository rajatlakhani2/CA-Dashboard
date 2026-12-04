<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One client's copy of a list: which documents they have given. */
class ClientDocList extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['client_id', 'doc_list_id', 'title', 'items', 'received', 'sent_at', 'sent_by', 'completed_at', 'created_by'];

    protected $casts = ['items' => 'array', 'received' => 'array', 'sent_at' => 'datetime', 'completed_at' => 'datetime'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function receivedIdx(): array
    {
        return array_values(array_map('intval', $this->received ?? []));
    }

    public function pendingIdx(): array
    {
        return array_values(array_diff(array_keys($this->items ?? []), $this->receivedIdx()));
    }

    public function progressLabel(): string
    {
        return count($this->receivedIdx()).' of '.count($this->items ?? []).' received';
    }

    /** Data for the shared WhatsApp window: full list first time, only pending items later. */
    public function whatsappPayload(): array
    {
        $reminder = $this->sent_at !== null && count($this->receivedIdx()) > 0;
        $only = $reminder ? $this->pendingIdx() : null;

        return [
            'title' => 'WhatsApp '.($this->client?->name ?? 'client').' · '.$this->title,
            'phone' => \App\Services\WhatsAppService::normalise($this->client?->primary_contact_phone),
            'en' => DocList::message($this->title, $this->items, $this->client, 'en', $only, $reminder),
            'gu' => DocList::message($this->title, $this->items, $this->client, 'gu', $only, $reminder),
            'mark_url' => route('client-doc-lists.sent', $this),
            'ai' => null,
        ];
    }
}
