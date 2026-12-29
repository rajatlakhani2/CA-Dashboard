<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Quotation;
use App\Models\Setting;
use App\Support\QuotationCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class QuotationController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');
        $quotations = Quotation::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('client_name', 'like', "%{$q}%")->orWhere('quotation_number', 'like', "%{$q}%")))
            ->when(isset(Quotation::STATUSES[$status]), fn ($w) => $w->where('status', $status))
            ->latest('quote_date')->latest('id')->paginate(25)->withQueryString();

        $all = Quotation::query()->get(['status', 'total_amount']);
        $summary = collect(Quotation::STATUSES)->map(fn ($label, $k) => ['label' => $label, 'count' => $all->where('status', $k)->count(),
            'amount' => $all->where('status', $k)->sum('total_amount')]);

        return view('quotations.index', compact('quotations', 'summary', 'q', 'status'));
    }

    public function create(Request $request)
    {
        $firm = QuotationCatalog::firm();
        $quotation = new Quotation([
            'quotation_number' => Quotation::nextNumber(),
            'quote_date' => Carbon::today(),
            'valid_days' => $firm['valid_days'],
            'fy' => Quotation::fyFor(Carbon::today()),
            'amount_mode' => 'both',
            'terms' => $firm['terms'],
            'status' => 'draft',
            'items' => [],
        ]);

        if ($from = $request->query('copy')) {
            $src = Quotation::query()->findOrFail($from);
            $quotation->fill($src->only(['client_id', 'client_name', 'address', 'gstin_pan', 'attention', 'fy', 'intro', 'items', 'amount_mode', 'total_amount', 'total_overridden', 'terms']));
        } elseif ($cid = $request->query('client_id')) {
            $this->fillClient($quotation, Client::query()->find($cid));
        }

        return $this->form($quotation);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['quotation_number'] = ($data['quotation_number'] ?? null) ?: Quotation::nextNumber($data['quote_date']);
        $data['created_by'] = $request->user()->id;
        $data['status'] = 'draft';
        $quotation = Quotation::create($data);

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation '.$quotation->quotation_number.' saved.');
    }

    public function show(Quotation $quotation)
    {
        return view('quotations.show', ['quotation' => $quotation, 'firm' => QuotationCatalog::firm()]);
    }

    public function edit(Quotation $quotation)
    {
        return $this->form($quotation);
    }

    public function update(Request $request, Quotation $quotation)
    {
        $quotation->update($this->validated($request, $quotation));

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function destroy(Quotation $quotation)
    {
        $quotation->delete();

        return redirect()->route('quotations.index')->with('success', 'Quotation deleted.');
    }

    public function status(Request $request, Quotation $quotation)
    {
        $request->validate(['status' => ['required', Rule::in(array_keys(Quotation::STATUSES))]]);
        $quotation->update(['status' => $request->status]);

        return back()->with('success', 'Marked as '.Quotation::STATUSES[$request->status].'.');
    }

    public function pdf(Quotation $quotation)
    {
        $pdf = Pdf::loadView('quotations.pdf', ['quotation' => $quotation, 'firm' => QuotationCatalog::firm()])->setPaper('a4');
        $name = 'Quotation_'.preg_replace('/[^A-Za-z0-9]+/', '_', $quotation->client_name).'_'.preg_replace('/[^A-Za-z0-9]+/', '-', $quotation->quotation_number).'.pdf';

        return request()->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'quotation_firm_name' => 'nullable|string|max:150', 'quotation_tagline' => 'nullable|string|max:100',
            'quotation_address' => 'nullable|string|max:400', 'quotation_email' => 'nullable|string|max:150',
            'quotation_phone' => 'nullable|string|max:40', 'quotation_frn' => 'nullable|string|max:30',
            'quotation_signatory' => 'nullable|string|max:100', 'quotation_designation' => 'nullable|string|max:60',
            'quotation_membership_no' => 'nullable|string|max:30', 'quotation_terms' => 'nullable|string|max:3000',
            'quotation_valid_days' => 'nullable|integer|min:1|max:365',
        ]);
        foreach (array_diff(QuotationCatalog::SETTING_KEYS, ['quotation_valid_days']) as $k) {
            Setting::set($k, (string) ($data[$k] ?? ''));
        }
        Setting::flushCache();

        return back()->with('success', 'Quotation letterhead saved.');
    }

    /* ---------- helpers ---------- */

    private function form(Quotation $quotation)
    {
        $clients = Client::query()->orderBy('name')->get(['id', 'name', 'pan', 'gstin', 'billing_address', 'registered_address']);

        return view('quotations.form', [
            'quotation' => $quotation,
            'clients' => $clients,
            'catalog' => QuotationCatalog::services(),
            'defaults' => QuotationCatalog::defaults(),
            'billing' => QuotationCatalog::BILLING,
        ]);
    }

    private function fillClient(Quotation $q, ?Client $c): void
    {
        if (! $c) {
            return;
        }
        $q->client_id = $c->id;
        $q->client_name = $c->name;
        $q->address = $c->billing_address ?: $c->registered_address;
        $q->gstin_pan = $c->gstin ?: $c->pan;
    }

    private function validated(Request $request, ?Quotation $existing = null): array
    {
        $data = $request->validate([
            'quotation_number' => ['nullable', 'string', 'max:40', Rule::unique('quotations')->where('organization_id', $request->user()->organization_id)->ignore($existing?->id)],
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')->where('organization_id', $request->user()->organization_id)],
            'client_name' => 'required|string|max:255',
            'address' => 'nullable|string|max:1000',
            'gstin_pan' => 'nullable|string|max:40',
            'attention' => 'nullable|string|max:120',
            'quote_date' => 'required|date',
            'valid_days' => 'nullable|integer|min:1|max:365',
            'fy' => 'nullable|string|max:10',
            'intro' => 'nullable|string|max:1000',
            'amount_mode' => ['required', Rule::in(array_keys(Quotation::AMOUNT_MODES))],
            'items' => 'required|array|min:1',
            'items.*.service' => 'required|string|max:200',
            'items.*.description' => 'nullable|string|max:500',
            'items.*.billing' => 'nullable|string|max:30',
            'items.*.amount' => 'nullable|numeric|min:0|max:999999999',
            'total_amount' => 'nullable|numeric|min:0|max:9999999999',
            'terms' => 'nullable|string|max:3000',
            'notes' => 'nullable|string|max:2000',
        ], ['items.required' => 'Tick at least one service.', 'items.min' => 'Tick at least one service.']);
        $data['valid_days'] = $data['valid_days'] ?? ($existing?->valid_days ?: QuotationCatalog::firm()['valid_days']);

        $items = array_values(array_map(fn ($i) => [
            'service' => trim($i['service']),
            'description' => trim((string) ($i['description'] ?? '')),
            'billing' => trim((string) ($i['billing'] ?? '')),
            'amount' => isset($i['amount']) && $i['amount'] !== '' ? round((float) $i['amount'], 2) : null,
        ], $data['items']));
        $sum = round(array_sum(array_map(fn ($i) => (float) ($i['amount'] ?? 0), $items)), 2);

        // Total: the typed figure if given, otherwise the sum of the service fees.
        $typed = isset($data['total_amount']) && $data['total_amount'] !== '' && $data['total_amount'] !== null ? round((float) $data['total_amount'], 2) : null;
        $total = $typed ?? $sum;
        if ($data['amount_mode'] === 'total' && $typed === null && $sum <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['total_amount' => 'Enter the total fee.']);
        }

        return array_merge($data, [
            'items' => $items,
            'total_amount' => $data['amount_mode'] === 'items' ? $sum : $total,
            'total_overridden' => $typed !== null && abs($typed - $sum) > 0.009,
            'quote_date' => Carbon::parse($data['quote_date']),
        ]);
    }
}
