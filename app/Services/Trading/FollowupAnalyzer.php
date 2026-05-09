<?php

namespace App\Services\Trading;

use App\Models\TradeFollowup;
use App\Services\Trading\MarketData\CandleFormatter;
use App\Services\Trading\MarketData\MarketDataFetcher;
use App\Services\Trading\Prompts\FollowupContextBuilder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FollowupAnalyzer
{
    public function __construct(
        private readonly FollowupContextBuilder $context,
        private readonly MarketDataFetcher $marketData,
        private readonly CandleFormatter $candleFormatter,
        private readonly JsonExtractor $jsonExtractor,
    ) {}

    public function analyze(TradeFollowup $followup): TradeFollowup
    {
        $start = microtime(true);
        $followup->update(['status' => 'analyzing']);

        try {
            $apiKey = (string) config('services.gemini.key');
            if ($apiKey === '') {
                $followup->update(['status' => 'failed', 'error_message' => 'Gemini API key manquante']);

                return $followup;
            }

            $trade = $followup->trade;

            $contextText = $this->buildPrompt($followup, $trade);
            $parts = $this->buildRequestParts($followup, $contextText);

            $response = $this->callGemini($apiKey, $parts);
            $latency = (int) round((microtime(true) - $start) * 1000);

            if (! $response->successful()) {
                $followup->update([
                    'status' => 'failed',
                    'error_message' => 'Gemini error '.$response->status().' : '.$response->body(),
                    'latency_ms' => $latency,
                ]);

                return $followup;
            }

            return $this->processResponse($followup, $trade, $response->json(), $latency);
        } catch (\Throwable $e) {
            Log::error('FollowupAnalyzer error', [
                'followup_id' => $followup->id,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            $followup->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
            ]);

            return $followup;
        }
    }

    private function buildPrompt(TradeFollowup $followup, $trade): string
    {
        $header = $this->context->buildHeader($followup, $trade);
        $marketData = $this->buildMarketDataSection($followup, $trade);
        $task = $this->context->buildTask();

        return $header."\n# Screenshots fournis\n\nLe trader t'envoie {$this->screenshotCountText($followup)} pour te montrer l'évolution.\n".$marketData.$task;
    }

    private function buildRequestParts(TradeFollowup $followup, string $contextText): array
    {
        $parts = [['text' => $contextText]];

        foreach ((array) $followup->screenshot_paths as $path) {
            $disk = Storage::disk('trading');
            if (! $disk->exists($path)) {
                continue;
            }
            $bytes = (string) $disk->get($path);
            $mime = mime_content_type($disk->path($path)) ?: 'image/png';

            $parts[] = [
                'inline_data' => [
                    'mime_type' => $mime,
                    'data' => base64_encode($bytes),
                ],
            ];
        }

        return $parts;
    }

    private function callGemini(string $apiKey, array $parts)
    {
        $baseUrl = rtrim((string) config('services.gemini.base_url'), '/');
        $model = (string) config('services.gemini.model');
        $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        return Http::timeout((int) config('services.gemini.timeout', 120))
            ->retry(2, 1000, throw: false)
            ->acceptJson()
            ->post($url, [
                'contents' => [['role' => 'user', 'parts' => $parts]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.3,
                    'maxOutputTokens' => 8192,
                ],
            ]);
    }

    private function processResponse(TradeFollowup $followup, $trade, array $body, int $latency): TradeFollowup
    {
        $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $finishReason = $body['candidates'][0]['finishReason'] ?? 'unknown';
        $parsed = $this->jsonExtractor->extract($text);

        if (! \is_array($parsed)) {
            $errMsg = 'Réponse non parsable (finishReason: '.$finishReason.')';
            if ($finishReason === 'MAX_TOKENS') {
                $errMsg .= ' — réponse coupée par limite de tokens';
            }

            $followup->update([
                'status' => 'failed',
                'error_message' => $errMsg,
                'latency_ms' => $latency,
                'ai_analysis' => ['raw' => $text, 'finish_reason' => $finishReason],
            ]);

            return $followup;
        }

        $mode = $trade->execution_status === 'executed' ? 'in_position' : 'pre_entry';

        $followup->update([
            'status' => 'completed',
            'mode' => $mode,
            'ai_analysis' => $parsed,
            'summary' => $parsed['summary'] ?? null,
            'recommendation' => $this->normalizeRecommendation($parsed['recommendation'] ?? null, $mode),
            'recommendation_reason' => $parsed['reason'] ?? null,
            'input_tokens' => $body['usageMetadata']['promptTokenCount'] ?? null,
            'output_tokens' => $body['usageMetadata']['candidatesTokenCount'] ?? null,
            'latency_ms' => $latency,
            'analyzed_at' => now(),
        ]);

        return $followup;
    }

    private function buildMarketDataSection(TradeFollowup $followup, $trade): string
    {
        $intervals = $followup->market_data_intervals ?? [];

        if (! $followup->market_data_from || ! $followup->market_data_to || empty($intervals)) {
            return '';
        }

        $tfOrder = ['D1', 'H4', 'H1', 'M30', 'M15', 'M5', 'M1'];
        usort($intervals, fn ($a, $b) => array_search($a, $tfOrder, true) <=> array_search($b, $tfOrder, true));

        $sections = [];
        $counts = [];

        foreach ($intervals as $tf) {
            $candles = $this->marketData->fetch(
                (string) $trade->instrument,
                $tf,
                $followup->market_data_from,
                $followup->market_data_to,
            );

            $counts[$tf] = \count($candles);

            if (empty($candles)) {
                $sections[] = "## Bougies {$tf} ({$trade->instrument})\n(récupération impossible)\n";

                continue;
            }

            $sections[] = $this->candleFormatter->compact(
                $candles,
                (string) $trade->instrument,
                $tf,
                150,
            );
        }

        $followup->update(['market_data_counts' => $counts]);

        if (empty($sections)) {
            return "\n# Données de marché\n\n(aucune bougie récupérée)\n";
        }

        $body = implode("\n\n---\n\n", $sections);

        return "\n# Données de marché (OHLCV brutes multi-timeframe)\n\n".
            "En complément des screenshots, voici les bougies réelles fetchées via API.\n".
            "Analyse-les **top-down** : du plus grand timeframe au plus petit.\n".
            "Utilise ces données pour vérifier les prix EXACTS, calculer les vrais pips/points,\n".
            "et confirmer ce que tu vois sur les screenshots.\n\n".
            "{$body}\n";
    }

    private function screenshotCountText(TradeFollowup $followup): string
    {
        $count = \count($followup->screenshot_paths ?? []);

        return $count === 1 ? '1 screenshot' : "{$count} screenshots";
    }

    private function normalizeRecommendation(?string $r, string $mode): ?string
    {
        if ($r === null) {
            return null;
        }

        $allowed = $mode === 'in_position'
            ? ['hold', 'partial_close', 'close', 'move_sl_be', 'move_sl_profit', 'add_to_position']
            : ['enter_now', 'wait', 'abort', 'adjust_plan'];

        return \in_array($r, $allowed, true) ? $r : null;
    }
}
