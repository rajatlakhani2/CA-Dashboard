<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Meeting;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;

/** Lists for the quick-add panel (+ button / calendar day): what this person may add, clients, team. */
class QuickAddController extends Controller
{
    public function options(Request $request)
    {
        $user = $request->user();
        $team = $user->managesFirmModules() ? User::query()->where('organization_id', $user->organization_id)->orderBy('name')->get(['id', 'name']) : collect([$user->only(['id', 'name'])]);

        return response()->json([
            'me' => $user->id,
            'types' => array_values(array_filter([
                $user->can('create', Task::class) && $user->canAccessModule('tasks') ? 'task' : null,
                'meeting',
                $user->canAccessModule('personal_renewals') ? 'reminder' : null,
                'leave',
            ])),
            'clients' => Client::where('status', Client::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name']),
            'team' => $team->values(),
            'remind' => collect(Meeting::REMIND_OPTIONS)->map(fn ($label, $min) => ['value' => $min, 'label' => $label])->values(),
        ]);
    }
}
