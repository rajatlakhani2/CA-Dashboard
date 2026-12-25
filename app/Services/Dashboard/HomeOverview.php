<?php

namespace App\Services\Dashboard;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ServiceDue;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Numbers for the top of the dashboard: four task tiles, this month's statutory calendar,
 * tasks by status and (partners/managers) fees billed vs collected for the last 6 months.
 * Cached per user for 2 minutes so the home page stays quick.
 */
class HomeOverview
{
    public function for(User $user): array
    {
        return Cache::remember('home-overview:'.$user->organization_id.':'.$user->id, 120, fn () => $this->build($user));
    }

    private function tasks(User $user)
    {
        $q = Task::query();
        if (! $user->managesFirmModules()) {
            $q->where(fn ($w) => $w->where('assigned_to', $user->id)->orWhere('created_by', $user->id));
        }

        return $q;
    }

    private function build(User $user): array
    {
        $tz = 'Asia/Kolkata';
        $today = Carbon::now($tz)->startOfDay();
        $open = fn () => $this->tasks($user)->whereNotIn('status', Task::TERMINAL_STATUSES);

        $tiles = [
            'overdue' => (clone $open())->whereDate('due_date', '<', $today->toDateString())->count(),
            'today' => (clone $open())->whereDate('due_date', $today->toDateString())->count(),
            'week' => (clone $open())->whereDate('due_date', '>', $today->toDateString())->whereDate('due_date', '<=', $today->copy()->addDays(7)->toDateString())->count(),
            'done' => $this->tasks($user)->whereIn('status', Task::TERMINAL_STATUSES)->where('updated_at', '>=', $today->copy()->startOfMonth()->setTimezone('UTC'))->count(),
        ];

        $byStatus = $this->tasks($user)->whereNotIn('status', Task::TERMINAL_STATUSES)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->sortDesc()->all();

        // This month's statutory calendar (service dues), grouped by day
        $start = $today->copy()->startOfMonth();
        $end = $today->copy()->endOfMonth();
        $days = [];
        try {
            $dues = ServiceDue::query()->with('clientService.service:id,name')
                ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
                ->get(['id', 'client_service_id', 'due_date', 'status']);
            foreach ($dues as $d) {
                $day = (int) Carbon::parse($d->due_date)->format('j');
                $name = $d->clientService?->service?->name ?? 'Filing';
                $days[$day]['total'] = ($days[$day]['total'] ?? 0) + 1;
                $done = $d->status === ServiceDue::STATUS_COMPLETED;
                $days[$day]['open'] = ($days[$day]['open'] ?? 0) + ($done ? 0 : 1);
                $days[$day]['names'][$name] = ($days[$day]['names'][$name] ?? 0) + 1;
            }
        } catch (\Throwable $e) {
            report($e);
        }
        // fixed statutory dates, so the strip is useful even before services are set up
        $statutory = [7 => 'TDS/TCS payment', 11 => 'GSTR-1', 13 => 'IFF / GSTR-1 (QRMP)', 15 => 'PF / ESI', 20 => 'GSTR-3B'];

        $fees = null;
        if ($user->managesFirmModules()) {
            try {
                $months = collect(range(5, 0))->map(fn ($i) => $today->copy()->startOfMonth()->subMonths($i));
                $from = $months->first()->toDateString();
                $billed = Invoice::query()->where('date', '>=', $from)->where('status', '!=', 'Cancelled')->get(['date', 'total_amount'])
                    ->groupBy(fn ($i) => Carbon::parse($i->date)->format('Y-m'))->map(fn ($g) => (float) $g->sum('total_amount'));
                $collected = Payment::query()->whereHas('invoice')->where('payment_date', '>=', $from)->get(['payment_date', 'amount'])
                    ->groupBy(fn ($p) => Carbon::parse($p->payment_date)->format('Y-m'))->map(fn ($g) => (float) $g->sum('amount'));
                $fees = $months->map(fn ($m) => ['label' => $m->format('M'), 'billed' => $billed[$m->format('Y-m')] ?? 0, 'collected' => $collected[$m->format('Y-m')] ?? 0])->all();
                $outstanding = Invoice::query()->whereNotIn('status', ['Paid', 'Cancelled', 'Draft'])->with('payments:id,invoice_id,amount')->get(['id', 'total_amount', 'status'])
                    ->sum(fn ($i) => max(0, (float) $i->total_amount - (float) $i->payments->sum('amount')));
                $fees = ['months' => $fees, 'outstanding' => $outstanding,
                    'billed_month' => end($fees)['billed'], 'collected_month' => end($fees)['collected']];
            } catch (\Throwable $e) {
                report($e);
                $fees = null;
            }
        }

        return [
            'today' => $today,
            'tiles' => $tiles,
            'by_status' => $byStatus,
            'calendar' => ['days' => $days, 'statutory' => $statutory, 'count' => (int) $end->format('j'), 'first_dow' => (int) $start->format('N')],
            'fees' => $fees,
        ];
    }
}
