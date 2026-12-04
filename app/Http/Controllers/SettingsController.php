<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Setting;
use App\Models\User;
use App\Support\Branding;
use App\Support\DashboardLayout;
use App\Support\InvoicePdfData;
use App\Support\ModuleAccess;
use App\Support\ModuleGate;
use App\Support\WorkspaceProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index()
    {
        $this->authorize('view', Setting::class);

        return view('settings.profile', array_merge(
            [
                'user' => auth()->user(),
                'firmModules' => ModuleGate::firmModules(),
                'moduleGroups' => ModuleGate::groups(),
                'workspaceType' => WorkspaceProfile::current(),
                'workspaceTypes' => WorkspaceProfile::types(),
                'workspaceDescriptions' => WorkspaceProfile::descriptions(),
                'workspaceRoles' => WorkspaceProfile::roles(),
                'bankAccounts' => BankAccount::ordered()->get(),
                'dashboardLayouts' => DashboardLayout::options(),
                'dashboardLayoutChoice' => DashboardLayout::userChoice(auth()->user()),
                'dashboardLayoutFirmDefault' => DashboardLayout::firmDefault(),
            ],
            $this->firmSettingDefaults()
        ));
    }

    public function update(Request $request)
    {
        $this->authorize('updateProfile', Setting::class);

        $user = auth()->user();

        $profileData = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->where(fn ($q) => $q->where('organization_id', $user->organization_id))
                    ->ignore($user->id),
            ],
            'theme' => 'required|in:firm,modern,executive,dense',
            'ui_theme_default' => 'nullable|in:modern,executive,dense',
            'dashboard_layout' => ['nullable', 'string', Rule::in(DashboardLayout::availableKeys())],
            'timezone' => ['nullable', 'string', 'max:64', Rule::in(timezone_identifiers_list())],
            'current_password' => 'nullable|required_with:new_password|current_password',
            'new_password' => 'nullable|min:8|confirmed',
            'mobile' => 'required|string|max:20',
        ]);

        $user->name = $profileData['name'];
        $user->email = $profileData['email'];
        $user->theme = $profileData['theme'];
        if (filled($profileData['ui_theme_default'] ?? null) && $user->role === 'partner') {
            \App\Models\Setting::set('ui_theme_default', $profileData['ui_theme_default']);
        }
        if ($request->has('dashboard_layout')) {
            $user->dashboard_layout = $profileData['dashboard_layout'] ?: null;
        }
        $user->timezone = $profileData['timezone'] ?? null;
        $user->mobile = $profileData['mobile'];

        // Phone app notifications (Settings → Notifications). Only saved when that section was on the form.
        if ($request->boolean('push_prefs_present') && \Illuminate\Support\Facades\Schema::hasColumn('users', 'notification_preferences')) {
            $allowed = array_keys(\App\Services\PushNotificationService::TYPES);
            $chosen = array_values(array_intersect((array) $request->input('push_prefs', []), $allowed));
            $prefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];
            $prefs['push'] = $chosen;
            $prefs['push_known'] = $allowed; // types offered when saved; newer types start switched on
            $user->notification_preferences = $prefs;
        }

        if ($request->filled('new_password')) {
            $user->password = Hash::make($profileData['new_password']);
        }

        $user->save();

        if ($request->user()->can('updateFirm', Setting::class)) {
            $firmRules = $this->firmValidationRules();
            if ($request->hasFile('company_logo')) {
                $firmRules['company_logo'] = 'nullable|image|max:2048';
            }
            $firmData = $request->validate($firmRules);
            if ($request->hasFile('company_logo')) {
                $stored = $request->file('company_logo')->store('firm-logos', 'public');
                $firmData['company_logo_path'] = 'storage/'.$stored;
            }
            $this->updateFirmSettings($firmData);

            if ($request->has(DashboardLayout::FIRM_SETTING_KEY)) {
                $layoutData = $request->validate([
                    DashboardLayout::FIRM_SETTING_KEY => ['required', 'string', Rule::in(DashboardLayout::availableKeys())],
                ]);
                Setting::set(DashboardLayout::FIRM_SETTING_KEY, $layoutData[DashboardLayout::FIRM_SETTING_KEY]);
            }

            if ($request->boolean('bank_accounts_submitted')) {
                $this->syncBankAccounts($request);
            }

            if ($request->has('workspace_type')) {
                $workspaceData = $request->validate([
                    'workspace_type' => 'required|in:ca_firm,executive',
                    'apply_workspace_preset' => 'nullable|boolean',
                ]);
                WorkspaceProfile::saveType($workspaceData['workspace_type']);
                if ($request->boolean('apply_workspace_preset')) {
                    WorkspaceProfile::applyModulePreset($workspaceData['workspace_type']);
                }
            }

            if ($request->has('firm_modules')) {
                ModuleGate::saveFirmModules($request->input('firm_modules', []));
            }
        }

        return back()->with('success', 'Settings updated successfully.');
    }

    public function users()
    {
        $this->authorize('manageUsers', Setting::class);

        $users = User::query()
            ->inOrganization(auth()->user()->organization_id)
            ->orderBy('name')
            ->get();

        return view('settings.users', [
            'users' => $users,
            'dashboardLayouts' => DashboardLayout::options(),
            'dashboardLayoutFirmDefault' => DashboardLayout::firmDefault(),
            'modules' => ModuleAccess::MODULES,
            'workspaceType' => WorkspaceProfile::current(),
            'workspaceTypes' => WorkspaceProfile::types(),
            'workspaceRoles' => WorkspaceProfile::roles(),
            'workspaceRoleHints' => WorkspaceProfile::roleHints(),
        ]);
    }

    public function storeUser(Request $request)
    {
        $this->authorize('manageUsers', Setting::class);

        $organizationId = $request->user()->organization_id;

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->where(
                    fn ($q) => $q->where('organization_id', $organizationId)
                ),
            ],
            'mobile' => 'required|string|max:20',
            'password' => 'required|string|min:8|confirmed',
            'role' => ['required', Rule::in(array_keys(WorkspaceProfile::roles()))],
            'branch_id' => 'nullable|exists:branches,id',
        ], [
            'email.unique' => 'This email is already used in your firm. Check the Staff Directory tab — or use a different address.',
        ]);

        $organization = $request->user()->organization;
        if ($organization && ! $organization->hasSeatAvailable()) {
            return back()
                ->withInput()
                ->withErrors(['email' => 'Seat limit reached (' . $organization->seat_limit . '). Remove a user or upgrade your plan.']);
        }

        User::create([
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'mobile' => $data['mobile'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'branch_id' => $data['branch_id'] ?? null,
            'module_access' => ModuleAccess::defaultsForRole($data['role']),
        ]);

        return back()->with('success', 'User account created. They can sign in with email and password.');
    }

    public function updateRole(\App\Http\Requests\UpdateUserRoleRequest $request, User $user, \App\Services\SensitiveActionLogger $audit)
    {
        $this->authorize('manageUsers', Setting::class);

        $previousRole = $user->role;
        $user->role = $request->role;
        $user->mobile = $request->mobile;
        $user->save();

        if ($previousRole !== $user->role) {
            $audit->userRoleChanged($user, $previousRole, $user->role);
        }

        return back()->with('success', 'User updated successfully.');
    }

    public function updateDashboardLayout(Request $request, User $user)
    {
        $this->authorize('manageUsers', Setting::class);
        abort_unless((int) $user->organization_id === (int) $request->user()->organization_id, 404);

        $data = $request->validate([
            'dashboard_layout' => ['nullable', 'string', Rule::in(DashboardLayout::availableKeys())],
        ]);

        $user->dashboard_layout = ($data['dashboard_layout'] ?? null) ?: null;
        $user->save();

        return back()->with('success', "Dashboard layout updated for {$user->name}.");
    }

    public function updateModuleAccess(Request $request, User $user, \App\Services\SensitiveActionLogger $audit)
    {
        $this->authorize('manageUsers', Setting::class);

        if ($user->isWorkspaceOwner()) {
            return back()->with('error', 'Workspace owner access cannot be restricted.');
        }

        $previous = $user->module_access ?? [];

        $firmModules = ModuleGate::firmModules();
        $access = [];
        foreach (array_keys(ModuleAccess::MODULES) as $key) {
            $access[$key] = ($firmModules[$key] ?? false) && $request->boolean("modules.{$key}");
        }

        $user->module_access = $access;
        $user->save();

        $audit->moduleAccessChanged($user, $previous, $access);

        return back()->with('success', "Module access updated for {$user->name}.");
    }

    private function firmSettingDefaults(): array
    {
        $keys = [
            'dashboard_name' => Branding::dashboardName(),
            'dashboard_tagline' => '',
            'company_name' => 'RAJAT LAKHANI & ASSOCIATES',
            'company_tagline' => 'Chartered Accountants',
            'company_address' => "Ahmedabad, Gujarat",
            'company_email' => 'info@rlassociates.in',
            'company_phone' => '',
            'company_website' => '',
            'firm_gstin' => '',
            'firm_pan' => '',
            'firm_state_name' => 'Gujarat',
            'firm_state_code' => '24',
            'default_sac_code' => '998221',
            'default_gst_rate' => '18',
            'reminder_time_1' => '10:00',
            'reminder_time_2' => '18:00',
            'invoice_title' => 'TAX INVOICE',
            'invoice_footer' => '',
            'invoice_terms' => InvoicePdfData::defaultTerms(),
            'invoice_show_gst_breakup' => '1',
            'invoice_number_prefix' => 'RLA/25-26/',
            'invoice_payment_days' => '15',
            'invoice_jurisdiction' => 'Ahmedabad',
            'company_logo_path' => '',
            'invoice_signatory_name' => '',
            'auto_backup_enabled' => '1',
            'auto_logout_minutes' => (string) \App\Support\SessionIdle::DEFAULT_MINUTES,
        ];

        $out = [];
        foreach ($keys as $key => $default) {
            $out[$key] = Setting::get($key, $default);
        }

        return $out;
    }

    private function firmValidationRules(): array
    {
        return [
            'dashboard_name' => 'nullable|string|max:80',
            'dashboard_tagline' => 'nullable|string|max:120',
            'company_name' => 'nullable|string|max:255',
            'company_tagline' => 'nullable|string|max:255',
            'company_address' => 'nullable|string',
            'company_email' => 'nullable|email',
            'company_phone' => 'nullable|string|max:30',
            'company_website' => 'nullable|string|max:255',
            'firm_gstin' => 'nullable|string|max:15',
            'firm_pan' => 'nullable|string|max:10',
            'firm_state_name' => 'nullable|string|max:100',
            'firm_state_code' => 'nullable|string|max:2',
            'default_sac_code' => 'nullable|string|max:10',
            'default_gst_rate' => 'nullable|numeric|min:0|max:28',
            'reminder_time_1' => 'nullable|date_format:H:i',
            'reminder_time_2' => 'nullable|date_format:H:i',
            'invoice_title' => 'nullable|string|max:100',
            'invoice_footer' => 'nullable|string|max:500',
            'invoice_terms' => 'nullable|string|max:2000',
            'invoice_show_gst_breakup' => 'nullable|in:0,1',
            'invoice_number_prefix' => 'nullable|string|max:30',
            'invoice_payment_days' => 'nullable|string|max:10',
            'invoice_jurisdiction' => 'nullable|string|max:100',
            'company_logo_path' => 'nullable|string|max:255',
            'invoice_signatory_name' => 'nullable|string|max:255',
            'auto_backup_enabled' => 'nullable|in:0,1',
            'auto_logout_minutes' => 'nullable|integer|min:0|max:120',
        ];
    }

    /**
     * Save the "Bank accounts" rows from the Company & invoices tab:
     * new rows are created, changed rows updated, rows removed from the form
     * are archived (soft-deleted, so old invoices still print them).
     */
    private function syncBankAccounts(Request $request): void
    {
        $request->merge([
            'bank_accounts' => collect($request->input('bank_accounts', []))
                ->map(function ($row) {
                    $row = is_array($row) ? $row : [];
                    foreach (['label', 'bank_name', 'account_name', 'account_number', 'ifsc', 'branch', 'upi_id'] as $f) {
                        $row[$f] = isset($row[$f]) ? trim((string) $row[$f]) : null;
                        if ($row[$f] === '') {
                            $row[$f] = null;
                        }
                    }
                    if ($row['ifsc']) {
                        $row['ifsc'] = strtoupper($row['ifsc']);
                    }
                    if ($row['account_number']) {
                        $row['account_number'] = preg_replace('/\s+/', '', $row['account_number']);
                    }

                    return $row;
                })
                // An untouched blank row isn't an account.
                ->reject(fn ($row) => empty($row['id']) && ! array_filter(\Illuminate\Support\Arr::except($row, ['id'])))
                ->all(),
        ]);

        $data = $request->validate([
            'bank_accounts' => 'array|max:20',
            'bank_accounts.*.id' => 'nullable|integer',
            'bank_accounts.*.label' => 'nullable|string|max:60',
            'bank_accounts.*.bank_name' => 'nullable|string|max:100',
            'bank_accounts.*.account_name' => 'nullable|string|max:255',
            'bank_accounts.*.account_number' => ['nullable', 'regex:/^[0-9A-Za-z]{6,30}$/', 'required_without:bank_accounts.*.upi_id'],
            'bank_accounts.*.ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank_accounts.*.branch' => 'nullable|string|max:100',
            'bank_accounts.*.upi_id' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[A-Za-z][A-Za-z0-9.\-]*$/'],
            'bank_default' => 'nullable|string|max:20',
        ], [
            'bank_accounts.*.account_number.required_without' => 'Each bank account needs an account number or a UPI ID.',
            'bank_accounts.*.account_number.regex' => 'Account number should be 6–30 letters or digits.',
            'bank_accounts.*.ifsc.regex' => 'IFSC should look like HDFC0001234 (4 letters, 0, then 6 letters/digits).',
            'bank_accounts.*.upi_id.regex' => 'UPI ID should look like name@bank.',
        ]);

        $rows = $data['bank_accounts'] ?? [];
        $defaultKey = (string) ($data['bank_default'] ?? '');
        $orgId = BankAccount::currentFirmId();

        DB::transaction(function () use ($rows, $defaultKey, $orgId) {
            // Only this firm's accounts can be edited or removed, whatever ids are posted.
            $existing = BankAccount::forCurrentFirm()->get()->keyBy('id');
            $keptIds = [];
            $defaultId = null;
            $order = 0;

            foreach ($rows as $key => $row) {
                $fields = \Illuminate\Support\Arr::only($row, ['label', 'bank_name', 'account_name', 'account_number', 'ifsc', 'branch', 'upi_id']);
                $fields['sort_order'] = $order++;

                $account = ! empty($row['id']) ? $existing->get((int) $row['id']) : null;
                if (! empty($row['id']) && ! $account) {
                    continue; // not this firm's account
                }
                if ($account) {
                    $account->update($fields);
                } else {
                    $account = new BankAccount($fields);
                    $account->forceFill(['organization_id' => $orgId])->save();
                }

                $keptIds[] = $account->id;
                if ((string) $key === $defaultKey) {
                    $defaultId = $account->id;
                }
            }

            $existing->except($keptIds)->each->delete();

            // Exactly one default whenever there is at least one account.
            $defaultId ??= $keptIds[0] ?? null;
            BankAccount::forCurrentFirm()->update(['is_default' => false]);
            if ($defaultId) {
                BankAccount::forCurrentFirm()->whereKey($defaultId)->update(['is_default' => true]);
            }
        });
    }

    private function updateFirmSettings(array $firmData): void
    {
        foreach (array_keys($this->firmValidationRules()) as $key) {
            if (array_key_exists($key, $firmData)) {
                Setting::set($key, $firmData[$key] ?? '');
            }
        }
    }
}
