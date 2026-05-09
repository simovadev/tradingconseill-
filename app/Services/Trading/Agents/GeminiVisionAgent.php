<?php

namespace App\Services\Trading\Agents;

use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Services\Trading\Prompts\PromptBuilder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GeminiVisionAgent extends BaseAgent
{
    public function __construct(
        private readonly PromptBuilder $prompts,
    ) {}

    public function role(): string
    {
        return 'vision';
    }

    public function provider(): string
    {
        return 'gemini';
    }

    public function model(): string
    {
        return (string) config('services.gemini.model');
    }

    public function analyze(Trade $trade): AgentResult
    {
        $start = microtime(true);

        try {
            $apiKey = (string) config('services.gemini.key');
            if ($apiKey === '') {
                return AgentResult::failure('Gemini API key manquante');
            }

            $screenshots = $trade->screenshots()
                ->orderByRaw("CASE timeframe_role WHEN 'high' THEN 1 WHEN 'mid' THEN 2 WHEN 'low' THEN 3 ELSE 4 END")
                ->get();

            if ($screenshots->count() < 3) {
                return AgentResult::failure('3 screenshots requis (high, mid, low)');
            }

            $parts = [
                ['text' => $this->prompts->visionSystemPrompt()],
                ['text' => "\n\n# Contexte du trade\n".$this->prompts->buildTradeContextPrompt($trade)],
            ];

            foreach ($screenshots as $sc) {
                /** @var TradeScreenshot $sc */
                $disk = Storage::disk('trading');
                if (! $disk->exists($sc->processed_path)) {
                    continue;
                }

                $bytes = $disk->get($sc->processed_path);
                $mime = mime_content_type($disk->path($sc->processed_path)) ?: 'image/png';

                $parts[] = ['text' => "## Screenshot {$sc->timeframe_label} (rôle: {$sc->timeframe_role})"];
                $parts[] = [
                    'inline_data' => [
                        'mime_type' => $mime,
                        'data' => base64_encode((string) $bytes),
                    ],
                ];
            }

            $baseUrl = rtrim((string) config('services.gemini.base_url'), '/');
            $model = $this->model();
            $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

            $response = Http::timeout((int) config('services.gemini.timeout', 120))
                ->retry(2, 1000, throw: false)
                ->acceptJson()
                ->post($url, [
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.2,
                        'maxOutputTokens' => 4096,
                    ],
                ]);

            $latency = (int) round((microtime(true) - $start) * 1000);

            if (! $response->successful()) {
                Log::warning('Gemini Vision failed', ['status' => $response->status(), 'body' => $response->body()]);

                return AgentResult::failure(
                    'Gemini error '.$response->status().' : '.$response->body(),
                    $latency,
                    ['status' => $response->status(), 'body' => $response->body()]
                );
            }

            $body = $response->json();
            $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $parsed = $this->extractJson($text) ?? ['raw_text' => $text];

            $inTok = $body['usageMetadata']['promptTokenCount'] ?? null;
            $outTok = $body['usageMetadata']['candidatesTokenCount'] ?? null;

            return AgentResult::success($body, $parsed, $inTok, $outTok, $latency);
        } catch (\Throwable $e) {
            $latency = (int) round((microtime(true) - $start) * 1000);
            Log::error('Gemini Vision exception', ['error' => $e->getMessage()]);

            return AgentResult::failure($e->getMessage(), $latency);
        }
    }
}
