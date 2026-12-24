<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCalendarDateRequest;
use App\Models\Client;
use App\Models\PersonalRenewal;
use App\Models\ServiceDue;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use App\Services\DashboardCalendarBuilder;
use App\Services\DashboardCalendarFilters;
use App\Services\DashboardMetricsService;
use App\Services\DashboardLayoutDataService;
use App\Services\DashboardMissionControlService;
use App\Services\NotificationSummaryService;
use App\Services\OrganizationWorkspaceService;
use App\Services\PartnerFirmOverviewService;
use App\Services\WorkspaceOnboardingService;
use App\Support\DashboardLayout;
use App\Support\ExecutiveSummaryWidgets;
use App\Support\UserTimezone;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        DashboardMetricsService $metrics,
        DashboardMissionControlService $missionControl,
        OrganizationWorkspaceService $workspaceService,
        NotificationSummaryService $notificationSummary,
        WorkspaceOnboardingService $onboarding,
    ) {
        \App\Models\Task::refreshAutoPrioritiesOncePerDay();
        app(\App\Services\Meetings\MeetingReminderService::class)->sendDueThrottled();
        app(\App\Services\Reminders\PersonalReminderService::class)->sendDueThrottled();
        \App\Services\Reminders\RecurringReminderService::generateDueThrottled(auth()->user()?->organization_id);
        \App\Services\AutomationService::sendDailyDigestIfDue(auth()->user()?->organization_id);
        $user = $request->user();

        $layout = DashboardLayout::forUser($user);
        if ($layout !== DashboardLayout::CLASSIC) {
            return $this->renderLayout($request, $layout);
        }

        $data = $metrics->build($user);
        $workspace = $workspaceService->forUser($user);

        $calendarBuilder = app(DashboardCalendarBuilder::class);
        $calendarFilters = DashboardCalendarFilters::fromRequest($request);
        $calendarEvents = $calendarBuilder->buildEvents($request->user(), $calendarFilters);
        $calendarFilterOptions = $calendarBuilder->filterOptions($request->user());

        $showWelcomeModal = ! session()->has('welcome_shown');
        if ($showWelcomeModal) {
            session(['welcome_shown' => true]);
        }

        $isPartner = $user?->isWorkspaceOwner() ?? false;
        $myDay = $this->myDayTasksFor($user);
        $dueTomorrow = $this->dueTomorrowFor($user);

        return view('dashboard', array_merge($data, [
            'myDayTasksToday' => $myDay['today'],
            'myDayTasksUpcoming' => $myDay['upcoming'],
            'dueTomorrowTasks' => $dueTomorrow['tasks'],
            'dueTomorrowDues' => $dueTomorrow['dues'],
            'calendarEvents' => $calendarEvents,
            'calendarFilters' => $calendarFilters,
            'calendarFilterOptions' => $calendarFilterOptions,
            'showWelcomeModal' => $showWelcomeModal,
            'positiveThought' => $metrics->randomPositiveThought(),
            'workspace' => $workspace,
            'missionControl' => $missionControl->build($user),
            'notificationGroups' => $notificationSummary->groups(),
            'onboarding' => $onboarding->forUser($user),
            'initialDashboardTab' => $this->initialDashboardTab($request, $isPartner),
            'firmOverview' => $isPartner ? app(PartnerFirmOverviewService::class)->build($user) : null,
            'showFirmOverviewTab' => $isPartner,
            'allowedExecutiveWidgets' => ExecutiveSummaryWidgets::allowed($user),
            'dashboardBuildId' => $this->dashboardBuildId(),
            'dashboardLayout' => DashboardLayout::forUser($user),
            'dashboardLayoutChoice' => DashboardLayout::userChoice($user),
            'dashboardLayouts' => DashboardLayout::options(),
        ]));
    }

    /** Action inbox / Work board / Client first layouts. */
    private function renderLayout(Request $request, string $layout)
    {
        $user = $request->user();
        $svc = app(DashboardLayoutDataService::class);
        $filters = $svc->filters($request, $user);

        $common = [
            'dashboardLayout' => $layout,
            'dashboardLayoutChoice' => DashboardLayout::userChoice($user),
            'dashboardLayouts' => DashboardLayout::options(),
            'filters' => $filters,
            'filterOptions' => $filters['can_see_firm'] ? $svc->filterOptions($user) : ['branches' => [], 'staff' => []],
            'canSeeMoney' => $svc->canSeeMoney($user),
        ];

        if ($layout === DashboardLayout::CLIENT) {
            $sort = $request->query('sort') === 'az' ? 'az' : 'risk';
            $search = trim((string) $request->query('q', ''));
            $clients = $svc->clientList($user, $filters, $sort, $search !== '' ? $search : null);

            $selected = null;
            $selectedId = (int) $request->query('client', $clients->first()['id'] ?? 0);
            if ($selectedId) {
                $client = $svc->clientScope($user, $filters)->whereKey($selectedId)->first()
                    ?? \App\Models\Client::query()->visibleTo($user)->whereKey($selectedId)->first();
                if ($client) {
                    $selected = $svc->clientDetail($user, $client);
                    // Keep the headline score identical to the one shown in the list.
                    $listed = $clients->firstWhere('id', $client->id);
                    if ($listed) {
                        $score = $listed['score'];
                        $selected['health']['score'] = $score;
                        $selected['health']['label'] = $score >= 75 ? 'Healthy' : ($score >= 50 ? 'Watch' : 'At risk');
                    }
                }
            }

            return view('dashboard.layouts.client', $common + [
                'clients' => $clients,
                'selected' => $selected,
                'sort' => $sort,
                'search' => $search,
            ]);
        }

        $items = $svc->actionItems($user, $filters);

        $data = $common + [
            'items' => $items,
            'kpis' => $svc->kpis($user, $filters, $items),
            'workload' => $svc->workload($user, $filters),
        ];

        if ($layout === DashboardLayout::BOARD) {
            return view('dashboard.layouts.board', $data + [
                'weekLoad' => $svc->weekLoad($items),
            ]);
        }

        // Only offer sections this person can actually see.
        $sectionOptions = array_filter(
            DashboardLayout::INBOX_SECTIONS,
            fn ($key) => match ($key) {
                'revenue', 'ageing' => $common['canSeeMoney'],
                'workload', 'attention' => $filters['can_see_firm'],
                default => true,
            },
            ARRAY_FILTER_USE_KEY
        );

        return view('dashboard.layouts.inbox', $data + [
            'sections' => array_values(array_intersect(DashboardLayout::inboxSections($user), array_keys($sectionOptions))),
            'sectionOptions' => $sectionOptions,
            'revenue' => $svc->revenueSeries($user, $filters),
            'ageing' => $svc->ageing($user, $filters),
            'calendar' => $svc->calendar($user, $filters, $request->query('month')),
            'filingStatus' => $svc->filingStatus($user, $filters),
        ]);
    }

    /** Save which Action inbox sections the user sees, and in what order. */
    public function saveSections(Request $request)
    {
        $data = $request->validate([
            'sections' => ['nullable', 'array'],
            'sections.*' => ['string', \Illuminate\Validation\Rule::in(array_keys(DashboardLayout::INBOX_SECTIONS))],
            'reset' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $prefs = is_array($user->dashboard_preferences) ? $user->dashboard_preferences : [];

        if ($request->boolean('reset') || empty($data['sections'])) {
            unset($prefs['inbox_sections']);
        } else {
            $prefs['inbox_sections'] = array_values(array_unique($data['sections']));
        }

        $user->dashboard_preferences = $prefs ?: null;
        $user->save();

        return $request->expectsJson()
            ? response()->json(['success' => true])
            : redirect()->route('dashboard')->with('success', 'Dashboard sections saved.');
    }

    /** Hide an inbox item for 24 hours (per user). */
    public function snoozeItem(Request $request)
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80', 'regex:/^(due|invoice|dsc|doc|task):[0-9-]+$/'],
            'undo' => ['nullable', 'boolean'],
        ]);

        $svc = app(DashboardLayoutDataService::class);
        $request->boolean('undo')
            ? $svc->unsnooze($request->user(), $data['key'])
            : $svc->snooze($request->user(), $data['key']);

        return $request->expectsJson()
            ? response()->json(['success' => true])
            : back()->with('success', $request->boolean('undo') ? 'Item restored.' : 'Snoozed until tomorrow.');
    }

    /** Save the signed-in user's own dashboard layout (empty = follow firm default). */
    public function switchLayout(Request $request)
    {
        $data = $request->validate([
            'dashboard_layout' => ['nullable', 'string', \Illuminate\Validation\Rule::in(DashboardLayout::availableKeys())],
        ]);

        $user = $request->user();
        $user->dashboard_layout = ($data['dashboard_layout'] ?? null) ?: null;
        $user->save();

        return redirect()->route('dashboard')->with('success', 'Dashboard layout updated.');
    }

    /** Live deploy stamp (public/dashboard-build.txt) or code fallback. */
    private function dashboardBuildId(): string
    {
        $file = public_path('dashboard-build.txt');
        if (is_readable($file)) {
            $stamp = trim((string) file_get_contents($file));
            if ($stamp !== '') {
                return $stamp;
            }
        }

        return 'executive-summary-v5-hardening-20260612';
    }

    /** JSON finance figures for executive summary tap-to-reveal (not embedded in HTML). */
    public function financeSnapshot(Request $request, DashboardMissionControlService $missionControl)
    {
        $user = $request->user();
        abort_unless($user?->canAccessModule('dashboard'), 403);
        abort_unless(\App\Support\ModuleGate::hasFinanceModule($user), 403);

        return response()->json($missionControl->executiveFinanceSnapshot($user));
    }

    /** JSON probe for live deploy verification (partner/manager only). */
    public function deployProbe()
    {
        abort_unless(auth()->user()?->hasRole('partner', 'manager'), 403);

        $path = resource_path('views/dashboard.blade.php');
        $content = is_readable($path) ? (string) file_get_contents($path) : '';

        $buildFile = public_path('dashboard-build.txt');
        $buildStamp = is_readable($buildFile) ? trim((string) file_get_contents($buildFile)) : null;

        return response()->json([
            'build' => $this->dashboardBuildId(),
            'deploy_stamp' => $buildStamp,
            'view_mtime' => is_readable($path) ? date('c', filemtime($path)) : null,
            'tabs_v2_marker' => str_contains($content, 'dashboard-tabs-v2'),
            'workspace_header_in_view' => str_contains($content, 'workspace-header'),
            'tab_root_marker' => str_contains($content, 'dashboard-tab-root'),
            'controller_deploy_probe' => true,
        ]);
    }

    /** @return array{today: \Illuminate\Support\Collection, upcoming: \Illuminate\Support\Collection} */
    private function myDayTasksFor(?\App\Models\User $user): array
    {
        if (! $user) {
            return ['today' => collect(), 'upcoming' => collect()];
        }

        $query = Task::with(['client'])
            ->whereNotIn('status', Task::TERMINAL_STATUSES)
            ->where('assigned_to', $user->id);

        $today = now(UserTimezone::for($user))->startOfDay();

        return [
            'today' => (clone $query)->whereDate('due_date', '<=', $today)->orderBy('due_date')->get(),
            'upcoming' => (clone $query)->whereDate('due_date', '>', $today)->orderBy('due_date')->limit(10)->get(),
        ];
    }

    /** @return array{tasks: \Illuminate\Support\Collection, dues: \Illuminate\Support\Collection<int, array<string, mixed>>} */
    private function dueTomorrowFor(?\App\Models\User $user): array
    {
        if (! $user) {
            return ['tasks' => collect(), 'dues' => collect()];
        }

        $tomorrow = now(UserTimezone::for($user))->addDay()->startOfDay();
        $managesFirm = $user->managesFirmModules();
        $tasks = collect();
        $dues = collect();

        if ($user->canAccessModule('tasks')) {
            $tasks = Task::with(['client'])
                ->whereNotIn('status', Task::TERMINAL_STATUSES)
                ->when(! $managesFirm, fn ($q) => $q->where('assigned_to', $user->id))
                ->whereDate('due_date', $tomorrow)
                ->orderBy('title')
                ->get();
        }

        if ($user->canAccessModule('service_dues')) {
            $dueQuery = ServiceDue::query()
                ->with(['clientService.client', 'clientService.service'])
                ->whereDate('due_date', $tomorrow)
                ->where('status', ServiceDue::STATUS_PENDING);

            if ($user->isManager() && $user->branch_id) {
                $dueQuery->whereHas('clientService.client', fn (Builder $c) => $c->where('branch_id', $user->branch_id));
            } elseif (! $user->hasRole('partner', 'manager')) {
                $visibleIds = Client::visibleTo($user)->pluck('id');
                $dueQuery->whereHas('clientService', fn (Builder $q) => $q->whereIn('client_id', $visibleIds));
            }

            $dues = $dueQuery->get()->map(fn (ServiceDue $due) => [
                'id' => $due->id,
                'client_name' => $due->clientService?->client?->name ?? 'Client',
                'service_name' => $due->clientService?->service?->name ?? 'Service',
                'url' => $due->clientService?->client
                    ? route('clients.show', $due->clientService->client_id)
                    : route('service-dues.index'),
            ])->values();
        }

        return ['tasks' => $tasks, 'dues' => $dues];
    }

    private function initialDashboardTab(Request $request, bool $isPartner): string
    {
        $tab = $request->query('tab');

        if ($tab === 'firm' && $isPartner) {
            return 'firm';
        }

        if (in_array($tab, ['calendar', 'schedule'], true)) {
            return 'overview';
        }

        if (in_array($tab, ['workload', 'financials', 'overview'], true)) {
            return $tab;
        }

        return 'overview';
    }

    public function calendarEvents(Request $request, DashboardCalendarBuilder $builder)
    {
        $filters = DashboardCalendarFilters::fromRequest($request);

        return response()->json([
            'events' => $builder->buildEvents($request->user(), $filters),
        ]);
    }

    public function updateDate(UpdateCalendarDateRequest $request)
    {
        $validated = $request->validated();

        try {
            if ($validated['type'] == 'task') {
                $item = Task::find($validated['id']);
                $user = auth()->user();
                if ($item && ($item->assigned_to == $user->id || $user->hasRole('partner', 'manager'))) {
                    $this->authorize('update', $item);
                    $item->due_date = $validated['new_date'];
                    $item->save();

                    return response()->json(['success' => true]);
                }
            } elseif ($validated['type'] == 'due') {
                $item = ServiceDue::find($validated['id']);
                if ($item && auth()->user()->hasRole('partner', 'manager')) {
                    $item->due_date = $validated['new_date'];
                    $item->save();

                    return response()->json(['success' => true]);
                }
            } elseif ($validated['type'] == 'renewal') {
                $item = PersonalRenewal::find($validated['id']);
                if ($item
                    && $item->user_id == auth()->id()
                    && $item->status !== PersonalRenewal::STATUS_PAID) {
                    $item->due_date = $validated['new_date'];
                    $item->save();

                    return response()->json(['success' => true]);
                }
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }

        return response()->json(['success' => false, 'message' => 'Item not found']);
    }
}
