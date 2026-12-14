<?php

namespace App\Services\Intelligence;

use App\Models\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiAssistantService
{
    public function __construct(
        protected ClientContextBuilder $contextBuilder,
    ) {}

    /**
     * Which AI to use: the workspace's own key (Settings → Automations → AI writing assistant)
     * comes first; otherwise the server's .env (OpenAI).
     *
     * @return array{provider: string, key: string, model: string, base_url: string}|null
     */
    /** Gemini models to try, newest first (a retired model answers 404). */
    public const GEMINI_MODELS = ['gemini-3.5-flash', 'gemini-3.1-flash-lite', 'gemini-2.5-flash', 'gemini-2.5-flash-lite'];

    public function connection(): ?array
    {
        $key = trim((string) \App\Models\Setting::get('ai_api_key', ''));
        if ($key !== '') {
            $chosen = (string) \App\Models\Setting::get('ai_provider', 'gemini');
            $model = trim((string) \App\Models\Setting::get('ai_model', ''));
            // Google Gemini (free key from aistudio.google.com) speaks the OpenAI format.
            [$provider, $defaultModel, $base] = match ($chosen) {
                'anthropic' => ['anthropic', 'claude-haiku-5-5', 'https://api.anthropic.com/v1'],
                'openai' => ['openai', 'gpt-4o-mini', rtrim((string) config('ai.openai.base_url', 'https://api.openai.com/v1'), '/')],
                default => ['openai', self::GEMINI_MODELS[0], 'https://generativelanguage.googleapis.com/v1beta/openai'],
            };
            // Gemini models are retired every year or so: without a model chosen, use the one that last worked.
            $fallbacks = [];
            if ($chosen === 'gemini' && $model === '') {
                $defaultModel = (string) \Illuminate\Support\Facades\Cache::get('ai_gemini_model_ok', $defaultModel);
                $fallbacks = array_values(array_diff(self::GEMINI_MODELS, [$defaultModel]));
            }

            return ['provider' => $provider, 'key' => $key, 'model' => $model !== '' ? $model : $defaultModel, 'base_url' => $base, 'fallbacks' => $fallbacks];
        }
        if (config('ai.enabled') && filled(config('ai.openai.api_key'))) {
            return ['provider' => 'openai', 'key' => (string) config('ai.openai.api_key'), 'model' => (string) config('ai.openai.model'), 'base_url' => rtrim((string) config('ai.openai.base_url'), '/')];
        }

        return null;
    }

    public function isEnabled(): bool
    {
        return $this->connection() !== null;
    }

    /** Any short writing job (used for WhatsApp drafts). */
    public function write(string $systemPrompt, string $userPrompt): array
    {
        return $this->complete($systemPrompt, $userPrompt);
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string}
     */
    public function summarize(Client $client): array
    {
        $context = $this->contextBuilder->build($client);

        return $this->complete(
            'You are an operations assistant for a CA firm in India. Summarize the client snapshot in 5-8 bullet points. Cover compliance dues, tasks, and collections. Do not invent data. Do not give tax or legal advice.',
            "Summarize this client:\n" . $this->contextBuilder->toPromptText($context)
        );
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string}
     */
    public function explainOverdue(Client $client): array
    {
        $context = $this->contextBuilder->build($client);

        return $this->complete(
            'You explain overdue work for a CA firm operations team. List overdue/pending compliance dues, overdue invoices, and late tasks from the JSON only. Prioritize by urgency. Plain English. No tax advice.',
            "Explain the overdue stack:\n" . $this->contextBuilder->toPromptText($context)
        );
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string}
     */
    public function draftWhatsAppReminder(Client $client, string $tone = 'polite'): array
    {
        $context = $this->contextBuilder->build($client);

        return $this->complete(
            'Draft a short WhatsApp reminder message to the client primary contact. Use ₹ for amounts. Under 400 characters. Professional, ' . $tone . '. Mention specific open dues or invoices from JSON if present. End with firm sign-off placeholder [Firm Name]. No passwords or portal credentials.',
            "Draft WhatsApp reminder:\n" . $this->contextBuilder->toPromptText($context)
        );
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string}
     */
    public function answerHelp(string $systemPrompt, string $userPrompt): array
    {
        return $this->complete($systemPrompt, $userPrompt);
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string}
     */
    protected function complete(string $systemPrompt, string $userPrompt): array
    {
        $c = $this->connection();
        if ($c && ! empty($c['fallbacks'])) {
            foreach (array_merge([$c['model']], $c['fallbacks']) as $model) {
                $res = $this->completeWith(array_merge($c, ['model' => $model]), $systemPrompt, $userPrompt);
                if ($res['ok'] || ($res['status'] ?? 0) !== 404) {
                    if ($res['ok']) {
                        \Illuminate\Support\Facades\Cache::forever('ai_gemini_model_ok', $model);
                    }
                    unset($res['status']);

                    return $res;
                }
            }
            unset($res['status']);

            return $res;
        }
        $res = $this->completeWith($c, $systemPrompt, $userPrompt);
        unset($res['status']);

        return $res;
    }

    private function completeWith(?array $c, string $systemPrompt, string $userPrompt): array
    {
        if (! $c) {
            return [
                'ok' => false,
                'text' => null,
                'error' => 'AI is not connected. Add an API key in Settings → Automations → AI writing assistant.',
            ];
        }

        try {
            if ($c['provider'] === 'anthropic') {
                $response = Http::withHeaders(['x-api-key' => $c['key'], 'anthropic-version' => '2023-06-01'])
                    ->timeout(45)
                    ->post($c['base_url'].'/messages', [
                        'model' => $c['model'],
                        'max_tokens' => max(400, (int) config('ai.max_tokens', 800)),
                        'temperature' => 0.4,
                        'system' => $systemPrompt,
                        'messages' => [['role' => 'user', 'content' => $userPrompt]],
                    ]);
                $text = $response->successful() ? trim(collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode('')) : '';
            } else {
                $response = Http::withToken($c['key'])
                    ->timeout(45)
                    ->post($c['base_url'].'/chat/completions', [
                        'model' => $c['model'],
                        'max_tokens' => config('ai.max_tokens'),
                        'temperature' => 0.4,
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userPrompt],
                        ],
                    ]);
                $text = $response->successful() ? trim((string) $response->json('choices.0.message.content', '')) : '';
            }

            if (! $response->successful()) {
                Log::warning('AI API error', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

                return [
                    'ok' => false,
                    'text' => null,
                    'status' => $response->status(),
                    'error' => in_array($response->status(), [401, 403], true)
                        ? 'The AI key was refused. Check it in Settings → Automations → AI writing assistant.'
                        : 'The AI service returned an error ('.$response->status().'). Check the key, model and credit.',
                ];
            }

            return [
                'ok' => $text !== '',
                'text' => $text !== '' ? $text : null,
                'error' => $text !== '' ? null : 'Empty response from AI.',
            ];
        } catch (\Throwable $e) {
            Log::error('AI exception: '.$e->getMessage());

            return [
                'ok' => false,
                'text' => null,
                'error' => 'Could not reach the AI service.',
            ];
        }
    }
}
