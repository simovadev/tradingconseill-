<?php

namespace App\Services\Trading\Agents;

use App\Models\AgentResponse;
use App\Models\Trade;
use App\Services\Trading\Prompts\PromptBuilder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAiCriticAgent extends BaseAgent
{
    public function __construct(
        private readonly PromptBuilder $prompts,
    ) {}

    public function role(): string
    {
        return 'critic';
    }

    public function provider(): string
    {
        return 'openai';
    }

    public function model(): string
    {
        return (string) config('services.openai.critic_model', config('services.openai.model'));
    }

    public function analyze(Trade $trade): AgentResult
    {
        $start = microtime(true);

        try {
            $apiKey = (string) config('services.openai.key');
            if ($apiKey === '') {
                return AgentResult::failure('OpenAI API key manquante');
            }

            $visionContext = $this->loadVisionContext($trade);

            $userMessage = $this->prompts->buildTradeContextPrompt($trade);

            if ($visionContext !== null) {
                $userMessage .= "\n\n# Analyse de l'AGENT VISION\n\n";
                $userMessage .= "```json\n".json_encode($visionContext, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n```\n";
            }

            $url = rtrim((string) config('services.openai.base_url'), '/').'/chat/completions';

            $response = Http::timeout((int) config('services.openai.timeout', 120))
                ->retry(2, 1000, throw: false)
                ->withToken($apiKey)
                ->acceptJson()
                ->post($url, [
                    'model' => $this->model(),
                    'messages' => [
                        ['role' => 'system', 'content' => $this->prompts->criticSystemPrompt()],
                        ['role' => 'user', 'content' => $userMessage],
                    ],
                    'response_format' => ['type' => 'json_object'],
                ]);

            $latency = (int) round((microtime(true) - $start) * 1000);

            if (! $response->successful()) {
                Log::warning('OpenAI critic failed', ['status' => $response->status(), 'body' => $response->body()]);

                return AgentResult::failure(
                    'OpenAI critic error '.$response->status().' : '.$response->body(),
                    $latency,
                    ['status' => $response->status(), 'body' => $response->body()]
                );
            }

            $body = $response->json();
            $content = $body['choices'][0]['message']['content'] ?? '';
            $parsed = $this->extractJson($content) ?? ['raw_text' => $content];

            $inTok = $body['usage']['prompt_tokens'] ?? null;
            $outTok = $body['usage']['completion_tokens'] ?? null;

            return AgentResult::success($body, $parsed, $inTok, $outTok, $latency);
        } catch (\Throwable $e) {
            $latency = (int) round((microtime(true) - $start) * 1000);
            Log::error('OpenAI critic exception', ['error' => $e->getMessage()]);

            return AgentResult::failure($e->getMessage(), $latency);
        }
    }

    private function loadVisionContext(Trade $trade): ?array
    {
        $vision = AgentResponse::query()
            ->where('trade_id', $trade->id)
            ->where('agent_role', 'vision')
            ->where('status', 'completed')
            ->first();

        return $vision?->parsed_response;
    }
}
