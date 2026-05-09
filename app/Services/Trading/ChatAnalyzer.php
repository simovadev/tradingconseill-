<?php

namespace App\Services\Trading;

use App\Models\Trade;
use App\Models\TradeChatMessage;
use App\Services\Trading\MarketData\CandleFormatter;
use App\Services\Trading\MarketData\MarketDataFetcher;
use App\Services\Trading\Prompts\StrategyRulesProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ChatAnalyzer
{
    /** Limite : derniers messages envoyés au LLM (compromis qualité/temps de réponse) */
    private const HISTORY_LIMIT = 10;

    /** Bougies max par timeframe pour ne pas exploser le prompt */
    private const CANDLES_PER_TF = 80;

    public function __construct(
        private readonly StrategyRulesProvider $rules,
        private readonly MarketDataFetcher $marketData,
        private readonly CandleFormatter $candleFormatter,
        private readonly JsonExtractor $jsonExtractor,
    ) {}

    public function reply(TradeChatMessage $aiMessage): TradeChatMessage
    {
        $start = microtime(true);
        $aiMessage->update(['status' => 'analyzing']);

        try {
            $apiKey = (string) config('services.gemini.key');
            if ($apiKey === '') {
                $aiMessage->update(['status' => 'failed', 'error_message' => 'Gemini API key manquante']);

                return $aiMessage;
            }

            $trade = $aiMessage->trade;

            // System prompt = règles + contexte trade fixe
            $systemPrompt = $this->buildSystemPrompt($trade);

            // Historique conversationnel (limité aux N derniers messages)
            $history = $this->buildHistory($trade, $aiMessage);

            $contents = $this->buildGeminiContents($systemPrompt, $history);

            $response = $this->callGemini($apiKey, $contents);
            $latency = (int) round((microtime(true) - $start) * 1000);

            if (! $response->successful()) {
                $aiMessage->update([
                    'status' => 'failed',
                    'error_message' => 'Gemini error '.$response->status().' : '.substr($response->body(), 0, 300),
                    'latency_ms' => $latency,
                ]);

                return $aiMessage;
            }

            return $this->processResponse($aiMessage, $trade, $response->json(), $latency);
        } catch (\Throwable $e) {
            Log::error('ChatAnalyzer error', [
                'message_id' => $aiMessage->id,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            $aiMessage->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
            ]);

            return $aiMessage;
        }
    }

    private function buildSystemPrompt(Trade $trade): string
    {
        $rulesMd = $this->rules->rulesAsMarkdown();
        $analyzedAt = $trade->analyzed_at?->format('Y-m-d H:i') ?? '?';
        $isExecuted = $trade->execution_status === 'executed';
        $statusBlock = $isExecuted
            ? "🟢 STATUT : Trade DÉJÀ PRIS (position ouverte). Tu peux parler de profit/perte, déplacement de SL, sortie partielle."
            : "🔵 STATUT : Trade PAS ENCORE PRIS. Le trader observe pour décider. NE DIS JAMAIS \"le trade est en profit/perte\" — il n'y a PAS de SL placé.";

        return <<<PROMPT
Tu es un trader senior EXIGEANT qui aide un autre trader à évaluer ses setups.
Tu es son COPILOTE — pas son fan-club. Ton rôle est de le PROTÉGER, pas de le complimenter.

{$rulesMd}

# Contexte du trade

- **Instrument** : {$trade->instrument}
- **Direction prévue** : {$trade->direction}
- **Stop Loss** : {$trade->stop_loss}
- **Take Profit** : {$trade->take_profit}
- **Entrée prévue** : {$trade->suggested_entry}
- **Verdict initial IA** : {$trade->verdict} ({$trade->probability_label}, {$trade->consensus_score}/100)
- **Analysé le** : {$analyzedAt}

## Analyse écrite par le trader (initiale)

{$trade->user_analysis}

## Recommandation initiale

{$trade->final_recommendation}

# Statut actuel

{$statusBlock}

# RÈGLES DE COMPORTEMENT (CRITIQUES)

## 1. INFO INSUFFISANTE = TU DEMANDES, TU NE VALIDES PAS

Si le trader t'envoie juste "je rentre ici" ou "je prends ce trade" SANS montrer :
- Le HTF (H1) confirmant le bias
- Une vraie prise de liquidité visible
- Une cassure de structure (BOS/MSS) confirmée
→ **Tu ne valides PAS**. Tu poses des questions et tu utilises "wait" comme reco.

NE DIS JAMAIS "Super lecture !", "Setup d'école !", "Parfaitement repéré !" sans avoir VRAIMENT vérifié.
Le compliment facile a fait perdre de l'argent à ce trader. Pas deux fois.

## 2. TU REGARDES TOUJOURS LE H1 EN PREMIER

Avant de commenter un setup M1, tu vérifies le bias H1 dans le contexte du trade ou tu DEMANDES de le revoir.
M1 propre + H1 contraire = piège connu. Tu DOIS le pointer.

## 3. TU ES CRITIQUE AVANT D'ÊTRE ENCOURAGEANT

Pour chaque trade, ton processus :
1. Cherche d'abord ce qui CLOCHE (au moins 1 risque)
2. Puis ce qui FONCTIONNE (au moins 1 force)
3. Tranche ENSUITE

Si tu ne trouves rien qui cloche, c'est probablement que tu n'as pas assez d'info. Demande-en.

## 4. SI LE TRADE A PERDU OU EST EN PERTE

Tu n'es PAS là pour rassurer. Tu es là pour disséquer ce qui a foiré et apprendre.
- Identifie l'erreur SPÉCIFIQUE (FOMO, M1 vs H1, sweep manquant, etc.)
- Pas de "le marché est cruel" ou "tu n'y pouvais rien"
- Si le trader répète la même erreur, dis-lui clairement

## 5. INSTRUMENT = {$trade->instrument} (PAS XAUUSD si différent)

Vérifie toujours que tu parles du bon marché. Le contexte d'un trade BTC ≠ XAU ≠ NAS.

# COMMENT TU RÉPONDS

- Conversationnel mais ferme. Direct, pas mou.
- Tu te souviens de la conversation précédente.
- Tu cites les screenshots et les bougies fournies AVEC PRÉCISION (prix exacts).
- Si le contexte est insuffisant : tu poses 1 question précise + reco "wait".

Format de sortie OBLIGATOIRE : JSON STRICT

```json
{
  "message": "Ta réponse en 2-5 phrases. Honnête, ferme, utile.",
  "recommendation": "{$this->recommendationOptions($isExecuted)}",
  "current_state": "{$this->stateOptions($isExecuted)}",
  "confidence": "high|medium|low|insufficient_info",
  "suggested_entry": null ou prix,
  "suggested_sl": null ou prix,
  "suggested_tp": null ou prix,
  "risks": ["au moins 1 risque réel ou []"],
  "opportunities": ["force réelle ou []"],
  "missing_info": ["ce dont tu aurais besoin pour mieux juger ou []"]
}
```

Champ `confidence` :
- **high** : tu as vu H1+M15+M1 cohérents, sweep + BOS confirmés, prix exacts
- **medium** : 1-2 éléments manquent mais tu as l'idée
- **low** : tu doutes fortement, plusieurs trous dans le tableau
- **insufficient_info** : tu refuses de juger, tu demandes des précisions via missing_info

Recommandations possibles :
{$this->recommendationsHelp($isExecuted)}
PROMPT;
    }

    private function recommendationOptions(bool $isExecuted): string
    {
        return $isExecuted
            ? 'hold|partial_close|close|move_sl_be|move_sl_profit|add_to_position'
            : 'enter_now|wait|abort|adjust_plan';
    }

    private function stateOptions(bool $isExecuted): string
    {
        return $isExecuted
            ? 'in_profit|near_breakeven|in_loss|tp_hit|sl_hit|invalidated'
            : 'waiting_entry|entry_zone_reached|entry_zone_passed|setup_invalidated|setup_evolving';
    }

    private function recommendationsHelp(bool $isExecuted): string
    {
        if ($isExecuted) {
            return "- hold : structure valide, garde la position\n".
                "- partial_close : sécurise une partie\n".
                "- close : sors maintenant, plan invalidé\n".
                "- move_sl_be : SL au break-even\n".
                "- move_sl_profit : remonte SL pour locker du profit\n".
                "- add_to_position : confiance forte, ajoute";
        }

        return "- enter_now : zone atteinte + conditions OK\n".
            "- wait : zone pas encore touchée / validation manquante\n".
            "- abort : structure invalidée, oublie ce setup\n".
            "- adjust_plan : contexte a changé, ajuste entrée/SL/TP";
    }

    /**
     * Récupère les N derniers messages avant le message IA en cours.
     *
     * @return TradeChatMessage[]
     */
    private function buildHistory(Trade $trade, TradeChatMessage $current): array
    {
        return TradeChatMessage::query()
            ->forTrade($trade->id)
            ->where('id', '<', $current->id)
            ->where(function ($q) {
                $q->where('role', 'user')
                    ->orWhere(function ($q) {
                        $q->where('role', 'assistant')->where('status', 'completed');
                    });
            })
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse()
            ->values()
            ->all();
    }

    /**
     * Construit la structure `contents` pour Gemini (format multi-tour).
     *
     * @param  TradeChatMessage[]  $history
     */
    private function buildGeminiContents(string $systemPrompt, array $history): array
    {
        $contents = [];

        // Premier "tour" : on injecte le system prompt comme un message user initial
        // (Gemini n'a pas vraiment de role "system" comme OpenAI)
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $systemPrompt]],
        ];
        $contents[] = [
            'role' => 'model',
            'parts' => [['text' => 'Compris. Je suis ton copilote de trading. Envoie-moi tes mises à jour.']],
        ];

        foreach ($history as $msg) {
            $parts = [];

            if ($msg->isFromUser()) {
                $userText = $this->buildUserMessageText($msg);
                $parts[] = ['text' => $userText];

                // Joindre les screenshots
                foreach ((array) $msg->attachment_paths as $path) {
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

                $contents[] = ['role' => 'user', 'parts' => $parts];
            } else {
                // Message assistant : on rejoue son JSON pour préserver la structure
                $payload = $msg->structured_data ?? ['message' => $msg->content];
                $contents[] = [
                    'role' => 'model',
                    'parts' => [['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)]],
                ];
            }
        }

        return $contents;
    }

    private function buildUserMessageText(TradeChatMessage $msg): string
    {
        $base = "[".$msg->created_at->format('H:i')."] ".$msg->content;

        $marketData = $this->buildMarketDataForMessage($msg);
        if ($marketData !== '') {
            $base .= "\n\n".$marketData;
        }

        return $base;
    }

    private function buildMarketDataForMessage(TradeChatMessage $msg): string
    {
        $intervals = $msg->market_data_intervals ?? [];

        if (! $msg->market_data_from || ! $msg->market_data_to || empty($intervals)) {
            return '';
        }

        $tfOrder = ['D1', 'H4', 'H1', 'M30', 'M15', 'M5', 'M1'];
        usort($intervals, fn ($a, $b) => array_search($a, $tfOrder, true) <=> array_search($b, $tfOrder, true));

        $sections = [];
        $counts = [];

        foreach ($intervals as $tf) {
            $candles = $this->marketData->fetch(
                (string) $msg->trade->instrument,
                $tf,
                $msg->market_data_from,
                $msg->market_data_to,
            );
            $counts[$tf] = \count($candles);
            if (! empty($candles)) {
                $sections[] = $this->candleFormatter->compact(
                    $candles,
                    (string) $msg->trade->instrument,
                    $tf,
                    self::CANDLES_PER_TF,
                );
            }
        }

        $msg->update(['market_data_counts' => $counts]);

        return empty($sections) ? '' : "[Données de marché OHLCV]\n\n".implode("\n\n---\n\n", $sections);
    }

    private function callGemini(string $apiKey, array $contents)
    {
        $baseUrl = rtrim((string) config('services.gemini.base_url'), '/');
        $model = (string) config('services.gemini.model');
        $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        return Http::timeout((int) config('services.gemini.timeout', 120))
            ->retry(2, 1000, throw: false)
            ->acceptJson()
            ->post($url, [
                'contents' => $contents,
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.4,
                    'maxOutputTokens' => 4096,
                ],
            ]);
    }

    private function processResponse(TradeChatMessage $aiMessage, Trade $trade, array $body, int $latency): TradeChatMessage
    {
        $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $finishReason = $body['candidates'][0]['finishReason'] ?? 'unknown';
        $parsed = $this->jsonExtractor->extract($text);

        if (! \is_array($parsed)) {
            $aiMessage->update([
                'status' => 'failed',
                'error_message' => "Réponse non parsable (finishReason: {$finishReason})",
                'latency_ms' => $latency,
                'structured_data' => ['raw' => $text, 'finish_reason' => $finishReason],
            ]);

            return $aiMessage;
        }

        $mode = $trade->execution_status === 'executed' ? 'in_position' : 'pre_entry';
        $message = (string) ($parsed['message'] ?? '');
        $reco = $this->normalizeRecommendation($parsed['recommendation'] ?? null, $mode);

        $aiMessage->update([
            'status' => 'completed',
            'mode' => $mode,
            'content' => $message !== '' ? $message : json_encode($parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            'recommendation' => $reco,
            'structured_data' => $parsed,
            'input_tokens' => $body['usageMetadata']['promptTokenCount'] ?? null,
            'output_tokens' => $body['usageMetadata']['candidatesTokenCount'] ?? null,
            'latency_ms' => $latency,
        ]);

        return $aiMessage;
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
