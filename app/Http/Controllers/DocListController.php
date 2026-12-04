<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientDocList;
use App\Models\DocList;
use App\Support\DocListCatalog;
use Illuminate\Http\Request;

/** Clients → Checklists & notes: standard document lists and notes, sent to clients and ticked off. */
class DocListController extends Controller
{
    private function canEdit(): bool
    {
        return in_array(auth()->user()->role, ['partner', 'manager'], true);
    }

    public function index(Request $request)
    {
        DocList::seedDefaultsIfEmpty();
        $lists = DocList::query()->withCount(['tracked as open_count' => fn ($q) => $q->whereNull('completed_at')])
            ->orderByRaw("CASE WHEN category = 'Note' THEN 1 ELSE 0 END")->orderBy('category')->orderBy('title')->get();

        return view('doc-lists.index', ['lists' => $lists, 'canEdit' => $this->canEdit(), 'categories' => DocListCatalog::CATEGORIES]);
    }

    public function show(DocList $docList)
    {
        $tracked = $docList->tracked()->with('client:id,name,primary_contact_name,primary_contact_phone')->latest()->get();

        return view('doc-lists.show', [
            'list' => $docList, 'tracked' => $tracked, 'canEdit' => $this->canEdit(),
            'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create()
    {
        abort_unless($this->canEdit(), 403);

        return view('doc-lists.form', ['list' => new DocList(['category' => 'Other', 'items' => []]), 'categories' => DocListCatalog::CATEGORIES]);
    }

    public function edit(DocList $docList)
    {
        abort_unless($this->canEdit(), 403);

        return view('doc-lists.form', ['list' => $docList, 'categories' => DocListCatalog::CATEGORIES]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canEdit(), 403);
        $list = DocList::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('doc-lists.show', $list)->with('success', 'Saved.');
    }

    public function update(Request $request, DocList $docList)
    {
        abort_unless($this->canEdit(), 403);
        $docList->update($this->validated($request));

        return redirect()->route('doc-lists.show', $docList)->with('success', 'Saved.');
    }

    public function destroy(DocList $docList)
    {
        abort_unless($this->canEdit(), 403);
        $docList->delete();

        return redirect()->route('doc-lists.index')->with('success', 'Deleted. Copies already given to clients are kept.');
    }

    /** Start tracking a list for a client (JSON gives the WhatsApp window data). */
    public function assign(Request $request, DocList $docList)
    {
        $data = $request->validate(['client_id' => ['required', 'integer']]);
        $client = Client::query()->findOrFail($data['client_id']);
        $this->authorize('view', $client);
        abort_if(empty($docList->items), 422, 'This is a note without a document list.');

        $row = ClientDocList::query()->where('client_id', $client->id)->where('doc_list_id', $docList->id)->whereNull('completed_at')->first()
            ?? ClientDocList::create(['client_id' => $client->id, 'doc_list_id' => $docList->id, 'title' => $docList->title,
                'items' => $docList->items, 'received' => [], 'created_by' => $request->user()->id]);
        $row->setRelation('client', $client);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'id' => $row->id, 'whatsapp' => $row->whatsappPayload()])
            : redirect()->route('clients.show', $client)->with('success', 'List added to the client.');
    }

    public function toggle(Request $request, ClientDocList $clientDocList)
    {
        $this->authorize('view', $clientDocList->client);
        $i = (int) $request->input('index');
        abort_unless(array_key_exists($i, $clientDocList->items ?? []), 422);
        $got = $clientDocList->receivedIdx();
        $got = in_array($i, $got, true) ? array_values(array_diff($got, [$i])) : [...$got, $i];
        sort($got);
        $done = count($got) === count($clientDocList->items);
        $clientDocList->update(['received' => $got, 'completed_at' => $done ? ($clientDocList->completed_at ?? now()) : null]);

        return response()->json(['ok' => true, 'received' => $got, 'progress' => $clientDocList->progressLabel(), 'done' => $done,
            'whatsapp' => $clientDocList->load('client')->whatsappPayload()]);
    }

    public function sent(ClientDocList $clientDocList)
    {
        $this->authorize('view', $clientDocList->client);
        $clientDocList->update(['sent_at' => now(), 'sent_by' => auth()->id()]);

        return response()->json(['ok' => true, 'sent' => $clientDocList->sent_at->format('j M, g:i A')]);
    }

    public function remove(ClientDocList $clientDocList)
    {
        $this->authorize('view', $clientDocList->client);
        $clientDocList->delete();

        return back()->with('success', 'Removed from the client.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:'.implode(',', DocListCatalog::CATEGORIES)],
            'items_en' => ['nullable', 'string', 'max:6000'],
            'items_gu' => ['nullable', 'string', 'max:8000'],
            'notes' => ['nullable', 'string', 'max:6000'],
        ]);
        $en = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['items_en'] ?? ''))), 'strlen'));
        $gu = array_map('trim', preg_split('/\R/', (string) ($data['items_gu'] ?? '')));
        $gu = array_values(array_filter($gu, 'strlen'));

        return [
            'title' => $data['title'], 'category' => $data['category'], 'notes' => $data['notes'] ?? null,
            'items' => array_map(fn ($t, $k) => ['en' => mb_substr($t, 0, 300), 'gu' => mb_substr($gu[$k] ?? '', 0, 300)], $en, array_keys($en)),
        ];
    }
}
