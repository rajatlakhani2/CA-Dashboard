<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientService;
use App\Models\ServiceDue;
use App\Services\Compliance\CompliancePlanner;
use App\Support\Compliance\ComplianceCatalog;
use Illuminate\Http\Request;

/** Client → Compliance calendar: tick registrations, get every due date and the WhatsApp data reminders. */
class ClientComplianceController extends Controller
{
    public function edit(Client $client)
    {
        $this->authorize('update', $client);
        $profile = $client->compliance_profile ?? [];
        $regs = $profile['registrations'] ?? $this->guess($client);

        $upcoming = ServiceDue::query()->with('clientService.service:id,name,code')
            ->whereHas('clientService', fn ($q) => $q->where('client_id', $client->id)->where('status', ClientService::STATUS_ACTIVE)
                ->whereHas('service', fn ($s) => $s->where('code', 'like', ComplianceCatalog::CODE_PREFIX.'%')))
            ->whereIn('status', [ServiceDue::STATUS_PENDING, ServiceDue::STATUS_OVERDUE, ServiceDue::STATUS_EXTENDED])
            ->orderBy('due_date')->get();

        return view('clients.compliance', [
            'client' => $client,
            'groups' => ComplianceCatalog::GROUPS,
            'regs' => $regs,
            'stateGroup' => $profile['gst_state_group'] ?? 'X',
            'dataReminders' => $profile['data_reminders'] ?? true,
            'isNew' => empty($profile),
            'upcoming' => $upcoming,
        ]);
    }

    public function update(Request $request, Client $client, CompliancePlanner $planner)
    {
        $this->authorize('update', $client);
        $data = $request->validate([
            'regs' => ['array'],
            'regs.*' => ['nullable', 'string', 'in:'.implode(',', ComplianceCatalog::allRegistrationKeys())],
            'gst_state_group' => ['nullable', 'in:X,Y'],
        ]);
        $regs = array_values(array_filter($data['regs'] ?? []));
        $res = $planner->apply($client, $regs, [
            'gst_state_group' => $data['gst_state_group'] ?? 'X',
            'data_reminders' => $request->boolean('data_reminders'),
        ]);

        return redirect()->route('clients.compliance.edit', $client)->with('success',
            "Compliance calendar saved: {$res['filings']} filing".($res['filings'] === 1 ? '' : 's').", {$res['dues']} new due date".($res['dues'] === 1 ? '' : 's').' added'
            .($res['reminders'] ? ", {$res['reminders']} monthly WhatsApp reminder".($res['reminders'] === 1 ? '' : 's').' linked.' : '.'));
    }

    /** First visit: pre-tick what the client's details suggest (GSTIN → GST monthly, TAN → TDS, company/LLP → ROC). */
    private function guess(Client $client): array
    {
        $regs = [];
        if (filled($client->gstin)) {
            $regs[] = 'gst_monthly';
            $regs[] = 'gst_annual';
        }
        if (filled($client->tan)) {
            $regs[] = 'tds';
        }
        $type = strtolower((string) $client->entity_type);
        if (str_contains($type, 'llp')) {
            $regs[] = 'roc_llp';
        } elseif (str_contains($type, 'company') || str_contains($type, 'pvt') || str_contains($type, 'private') || filled($client->cin)) {
            $regs[] = 'roc_company';
        }

        return $regs;
    }
}
