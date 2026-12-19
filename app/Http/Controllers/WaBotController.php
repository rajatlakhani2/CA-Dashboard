<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Models\WaBotMessage;
use App\Services\WhatsApp\PersonalWhatsApp;
use App\Services\WhatsApp\WaBotSettings;
use Illuminate\Http\Request;

/** Settings → WhatsApp bot: switch on/off and see the conversation (what was typed, what was saved). */
class WaBotController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('updateFirm', Setting::class);
        $org = $request->user()->organization_id;
        $messages = WaBotMessage::query()->with('user:id,name')->latest('id')->paginate(60);
        $users = User::query()->where('organization_id', $org)->orderBy('name')->get(['id', 'name', 'role', 'mobile']);

        return view('settings.whatsapp-bot', [
            'enabled' => WaBotSettings::enabled(), 'gatewayReady' => PersonalWhatsApp::gateway($org) !== null,
            'aiReady' => filled(Setting::get('ai_api_key')), 'messages' => $messages, 'users' => $users,
        ]);
    }

    public function connect(Request $request)
    {
        $this->authorize('updateFirm', Setting::class);
        $res = WaBotSettings::connect($request->user()->organization_id);

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function disconnect(Request $request)
    {
        $this->authorize('updateFirm', Setting::class);
        WaBotSettings::disconnect($request->user()->organization_id);

        return back()->with('success', 'WhatsApp bot switched off.');
    }
}
