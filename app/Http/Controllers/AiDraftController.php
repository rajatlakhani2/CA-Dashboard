<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Meeting;
use App\Models\RecurringReminder;
use App\Services\Intelligence\AiAssistantService;
use App\Support\AutomationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** "✨ Write with AI" for WhatsApp messages: monthly reminder templates, rewrites, meeting messages. */
class AiDraftController extends Controller
{
    private const TONES = [
        'polite' => 'polite and warm',
        'firm' => 'polite but firm, making the deadline clear',
        'friendly' => 'friendly and informal',
        'short' => 'very short and to the point',
    ];

    public function draft(Request $request, AiAssistantService $ai)
    {
        $data = $request->validate([
            'purpose' => ['required', 'in:template,rewrite,meeting'],
            'tone' => ['nullable', 'in:'.implode(',', array_keys(self::TONES))],
            'lang' => ['nullable', 'in:en,gu'],
            'title' => ['nullable', 'string', 'max:150'],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'quarterly' => ['nullable', 'boolean'],
            'text' => ['nullable', 'string', 'max:3000'],
            'meeting_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:300'],
            'prompt_only' => ['nullable', 'boolean'],
        ]);
        $promptOnly = (bool) ($data['prompt_only'] ?? false);
        $tone = self::TONES[$data['tone'] ?? 'polite'];
        $lang = ($data['lang'] ?? 'en') === 'gu' ? 'Gujarati (Gujarati script)' : 'English (Indian business English)';
        $firm = AutomationSettings::firmName();
        $rules = 'You write WhatsApp messages for an Indian Chartered Accountant firm called "'.$firm.'" to its clients. '
            .'Keep it under 450 characters, use *bold* WhatsApp style only for the key item, at most one emoji, no hashtags, '
            .'never invent amounts, dates, penalties or legal claims that were not given, and sign off with the firm name. '
            .'Reply with the message only, no explanation.';
        $extra = filled($data['note'] ?? null) ? "\nExtra instruction from the CA: ".$data['note'] : '';

        if ($data['purpose'] === 'template' && $promptOnly) {
            $title = $data['title'] ?? 'monthly data';
            $period = ($data['quarterly'] ?? false) ? '{prev_quarter}' : '{prev_month}';

            return response()->json(['ok' => true, 'prompt' => $rules.' Write a reusable template and keep these placeholders exactly as written, with the curly braces: {client} = contact name, '
                .$period.' = period, {due_date} = deadline, {firm} = firm name. Purpose: monthly reminder asking the client to send "'.$title.'" for '.$period.' by {due_date}. Tone: '.$tone.'.'.$extra
                ."\n\nReply in exactly this format and nothing else:\nENGLISH:\n<the English message>\n\nGUJARATI:\n<the same message in Gujarati script>"]);
        }

        if ($data['purpose'] === 'template') {
            $title = $data['title'] ?? 'monthly data';
            $period = ($data['quarterly'] ?? false) ? '{prev_quarter}' : '{prev_month}';
            $res = $ai->write(
                $rules.' Write a reusable template. You MUST keep these placeholders exactly as written (curly braces): {client} for the contact name, '
                .$period.' for the period, {due_date} for the deadline, {firm} for the firm name. Return strict JSON only: {"en": "...", "gu": "..."} '
                .'where en is English and gu is the same message in natural Gujarati script.',
                "Purpose: monthly reminder asking the client to send \"{$title}\" for {$period} by {due_date}. Tone: {$tone}.".$extra
            );
            if (! $res['ok']) {
                return $this->fallbackTemplate($data, $res['error']);
            }
            $json = json_decode(Str::of($res['text'])->after('{')->beforeLast('}')->prepend('{')->append('}')->toString(), true);
            if (! is_array($json) || blank($json['en'] ?? null)) {
                return $this->fallbackTemplate($data, 'The AI reply could not be read.');
            }

            return response()->json(['ok' => true, 'en' => trim($json['en']), 'gu' => trim((string) ($json['gu'] ?? ''))]);
        }

        if ($data['purpose'] === 'meeting') {
            $m = Meeting::query()->with('client')->findOrFail($data['meeting_id'] ?? 0);
            abort_unless($m->canBeManagedBy($request->user()), 403);
            [$sys, $usr] = [$rules, "Write a meeting reminder in {$lang}, tone {$tone}. Contact name: ".($m->client?->primary_contact_name ?: $m->client?->name)
                .". Meeting: {$m->title}. When: ".$m->starts_at->format('l, j M Y, g:i A').($m->ends_at ? ' to '.$m->ends_at->format('g:i A') : '')
                .($m->location ? ". Where: {$m->location}" : '').'. Ask them to confirm.'.$extra];
        } else {
            abort_if(blank($data['text'] ?? null), 422, 'Nothing to rewrite.');
            [$sys, $usr] = [$rules.' Rewrite the given message. Keep every fact, name, date, period and link exactly; improve wording only.',
                "Rewrite in {$lang}, tone {$tone}:\n\n".$data['text'].$extra];
        }
        if ($promptOnly) {
            return response()->json(['ok' => true, 'prompt' => $sys."\n\n".$usr]);
        }
        $res = $ai->write($sys, $usr);

        return $res['ok']
            ? response()->json(['ok' => true, 'text' => $res['text']])
            : response()->json(['ok' => false, 'error' => $res['error']], 200);
    }

    /** Without AI: a ready template in the chosen tone, so the button still helps. */
    private function fallbackTemplate(array $data, ?string $why)
    {
        $q = ($data['quarterly'] ?? false) ? '{prev_quarter}' : '{prev_month}';
        $t = '{title}';
        [$en, $gu] = match ($data['tone'] ?? 'polite') {
            'firm' => ["Dear {client},\n\nThis is a reminder that *{$t}* for {$q} is still pending. Please send it by *{due_date}* so we can file on time and avoid late fees.\n\nRegards,\n{firm}",
                "નમસ્તે {client},\n\n{$q} માટે *{$t}* હજુ બાકી છે. સમયસર ફાઇલિંગ માટે કૃપા કરીને *{due_date}* સુધીમાં મોકલશો, જેથી લેટ ફી ન લાગે.\n\nઆભાર,\n{firm}"],
            'friendly' => ["Hi {client} 👋\n\nQuick reminder – could you share *{$t}* for {$q} by {due_date}? Thanks a lot!\n\n{firm}",
                "નમસ્તે {client} 👋\n\n{$q} માટે *{$t}* {due_date} સુધીમાં મોકલી આપશો? ખૂબ આભાર!\n\n{firm}"],
            'short' => ["{client}, please send *{$t}* ({$q}) by {due_date}. – {firm}",
                "{client}, કૃપા કરીને *{$t}* ({$q}) {due_date} સુધીમાં મોકલશો. – {firm}"],
            default => [RecurringReminder::DEFAULT_EN, RecurringReminder::DEFAULT_GU],
        };

        return response()->json(['ok' => true, 'en' => $en, 'gu' => $gu, 'fallback' => true,
            'notice' => str_starts_with((string) $why, 'AI is not connected')
                ? 'AI isn’t connected yet, so a ready template was used. Add a key in Settings → Automations → AI writing assistant.'
                : 'AI couldn’t write this ('.rtrim((string) $why, '.').'), so a ready template was used.']);
    }
}
