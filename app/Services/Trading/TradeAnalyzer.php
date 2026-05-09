<?php

namespace App\Services\Trading;

use App\Models\AgentResponse;
use App\Models\Trade;
use App\Services\Trading\Agents\AgentResult;
use App\Services\Trading\Agents\BaseAgent;
use App\Services\Trading\Agents\GeminiVisionAgent;
use App\Services\Trading\Agents\GptStrategistAgent;
use App\Services\Trading\Agents\OpenAiCriticAgent;
use Illuminate\Support\Facades\Log;

class TradeAnalyzer
{
    public function __construct(
        private readonly GeminiVisionAgent $vision,
        private readonly GptStrategistAgent $strategist,
        private readonly OpenAiCriticAgent $critic,
    ) {}

    public function analyze(Trade $trade): Trade
    {
        $trade->update(['status' => 'analyzing']);

        try {
            $this->runAgent($this->vision, $trade);
            $this->runAgent($this->strategist, $trade);
            $this->runAgent($this->critic, $trade);

            $fresh = $trade->fresh(['agentResponses']);
            $consensus = $this->computeConsensus($fresh);
            $decision = $this->buildFinalDecision($fresh, $consensus);

            $trade->update([
                'status' => 'completed',
                'analyzed_at' => now(),
                'consensus_score' => $consensus['score'],
                'verdict' => $consensus['verdict'],
                'verdict_summary' => $consensus,
                'probability_label' => $decision['probability'],
                'final_recommendation' => $decision['recommendation'],
                'attention_points' => $decision['attention_points'],
                'suggested_entry' => $decision['suggested_entry'],
                'suggested_stop_loss' => $decision['suggested_stop_loss'],
                'suggested_take_profit' => $decision['suggested_take_profit'],
            ]);
        } catch (\Throwable $e) {
            Log::error('TradeAnalyzer fatal', [
                'trade_id' => $trade->id,
                'err' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => substr($e->getTraceAsString(), 0, 1000),
            ]);
            $trade->update(['status' => 'failed']);
        }

        return $trade->fresh(['agentResponses', 'screenshots']);
    }

    private function runAgent(BaseAgent $agent, Trade $trade): AgentResponse
    {
        $record = AgentResponse::query()->updateOrCreate(
            ['trade_id' => $trade->id, 'agent_role' => $agent->role()],
            [
                'provider' => $agent->provider(),
                'model' => $agent->model(),
                'status' => 'running',
                'started_at' => now(),
                'error_message' => null,
            ]
        );

        $result = $agent->analyze($trade);

        if (! $result->success) {
            $record->update([
                'status' => 'failed',
                'error_message' => $result->errorMessage,
                'raw_response' => $result->rawResponse,
                'latency_ms' => $result->latencyMs,
                'completed_at' => now(),
            ]);

            return $record;
        }

        $parsed = $result->parsedResponse;

        $record->update([
            'status' => 'completed',
            'raw_response' => $result->rawResponse,
            'parsed_response' => $parsed,
            'score' => $parsed['score'] ?? null,
            'verdict' => $this->normalizeVerdict($parsed['verdict'] ?? null),
            'summary' => $parsed['summary'] ?? null,
            'rules_check' => $parsed['rules_check'] ?? null,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'latency_ms' => $result->latencyMs,
            'completed_at' => now(),
        ]);

        return $record;
    }

    private function normalizeVerdict(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = strtolower(trim($v));

        return \in_array($v, ['go', 'caution', 'no_go'], true) ? $v : null;
    }

    /**
     * @param  Trade  $trade  (fresh, with agentResponses)
     * @return array{score:int, verdict:string, weighted:array, fail_count:int, completed:int}
     */
    private function computeConsensus(Trade $trade): array
    {
        $weights = [
            'strategist' => 0.45,
            'critic' => 0.35,
            'vision' => 0.20,
        ];

        $scores = [];
        $verdicts = [];
        $criticRedFlagsCount = 0;
        $failures = 0;
        $completed = 0;

        foreach ($trade->agentResponses as $resp) {
            if ($resp->status !== 'completed') {
                $failures++;

                continue;
            }
            $completed++;
            $scores[$resp->agent_role] = (int) ($resp->score ?? 0);
            if ($resp->verdict) {
                $verdicts[$resp->agent_role] = $resp->verdict;
            }
            if ($resp->agent_role === 'critic' && \is_array($resp->parsed_response)) {
                $criticRedFlagsCount = \count($resp->parsed_response['red_flags'] ?? []);
            }
        }

        if ($completed === 0) {
            return ['score' => 0, 'verdict' => 'no_go', 'weighted' => [], 'fail_count' => $failures, 'completed' => 0];
        }

        $weighted = 0.0;
        $totalWeight = 0.0;
        foreach ($weights as $role => $w) {
            if (! isset($scores[$role])) {
                continue;
            }
            $weighted += $scores[$role] * $w;
            $totalWeight += $w;
        }
        $finalScore = $totalWeight > 0 ? (int) round($weighted / $totalWeight) : 0;

        $verdict = $this->voteVerdict($verdicts, $finalScore, $criticRedFlagsCount);

        return [
            'score' => $finalScore,
            'verdict' => $verdict,
            'weighted' => $scores,
            'critic_red_flags' => $criticRedFlagsCount,
            'fail_count' => $failures,
            'completed' => $completed,
        ];
    }

    private function voteVerdict(array $verdicts, int $score, int $criticRedFlagsCount = 0): string
    {
        $strategist = $verdicts['strategist'] ?? null;
        $critic = $verdicts['critic'] ?? null;

        // Stratège dit no_go = règle critique violée = on suit (l'expert)
        if ($strategist === 'no_go') {
            return 'no_go';
        }

        // Seul le Critique dit no_go avec des red_flags : danger réel
        if ($critic === 'no_go' && $criticRedFlagsCount > 0) {
            return $score >= 60 ? 'caution' : 'no_go';
        }

        // Critique dit caution mais SANS red_flags = juste de la prudence
        // Si le Stratège dit GO, on garde GO (on note juste les yellow flags)
        if ($strategist === 'go' && $critic === 'caution' && $criticRedFlagsCount === 0) {
            return 'go';
        }

        // Stratège dit GO et Critique dit GO : facile
        if ($strategist === 'go' && $critic === 'go') {
            return 'go';
        }

        // Cas avec des disagreements sans red flags : on suit le score
        if ($score >= 70) {
            return 'go';
        }
        if ($score >= 50) {
            return 'caution';
        }

        return 'no_go';
    }

    /**
     * Calcule la décision finale (probabilité + recommandation + prix suggérés)
     * à partir des réponses des 3 agents.
     *
     * @return array{
     *   probability: ?string,
     *   recommendation: ?string,
     *   attention_points: array,
     *   suggested_entry: ?float,
     *   suggested_stop_loss: ?float,
     *   suggested_take_profit: ?float
     * }
     */
    private function buildFinalDecision(Trade $trade, array $consensus): array
    {
        $strategist = $trade->agentResponse('strategist');
        $critic = $trade->agentResponse('critic');

        $stratParsed = $strategist?->parsed_response ?? [];
        $critParsed = $critic?->parsed_response ?? [];

        $probability = $this->computeFinalProbability(
            $stratParsed['probability'] ?? null,
            $critParsed['probability'] ?? null,
            $consensus['score'] ?? 0,
            $consensus['verdict'] ?? 'no_go',
        );

        $recommendation = $stratParsed['recommended_action']
            ?? $critParsed['recommended_action']
            ?? $stratParsed['summary']
            ?? null;

        // Priorise red_flags > weaknesses > yellow_flags
        $attentionPoints = array_values(array_unique(array_filter(array_merge(
            (array) ($critParsed['red_flags'] ?? []),
            (array) ($stratParsed['key_weaknesses'] ?? []),
            (array) ($critParsed['yellow_flags'] ?? []),
        ), fn ($v) => \is_string($v) && trim($v) !== '')));

        return [
            'probability' => $probability,
            'recommendation' => is_string($recommendation) ? $recommendation : null,
            'attention_points' => $attentionPoints,
            'suggested_entry' => $this->floatOrNull($stratParsed['suggested_entry'] ?? null),
            'suggested_stop_loss' => $this->floatOrNull($stratParsed['suggested_stop_loss'] ?? null),
            'suggested_take_profit' => $this->floatOrNull($stratParsed['suggested_take_profit'] ?? null),
        ];
    }

    private function computeFinalProbability(
        ?string $strategistProb,
        ?string $criticProb,
        int $score,
        string $verdict,
    ): ?string {
        $allowed = ['excellent', 'good', 'mediocre', 'bad', 'avoid'];
        $rank = ['excellent' => 5, 'good' => 4, 'mediocre' => 3, 'bad' => 2, 'avoid' => 1];

        // On utilise la moyenne des 2 agents plutôt que le minimum (qui était trop punitif)
        $picked = [];
        foreach ([$strategistProb, $criticProb] as $p) {
            $p = \is_string($p) ? strtolower(trim($p)) : null;
            if ($p && \in_array($p, $allowed, true)) {
                $picked[] = $p;
            }
        }

        if ($picked) {
            $avgRank = array_sum(array_map(fn ($p) => $rank[$p], $picked)) / \count($picked);
            $rounded = (int) round($avgRank);
            $label = array_search($rounded, $rank, true);
            if ($label) {
                // Si verdict no_go strict, plafonner à "bad" max
                if ($verdict === 'no_go' && $rank[$label] > $rank['bad']) {
                    return 'bad';
                }

                return $label;
            }
        }

        return match (true) {
            $score >= 85 => 'excellent',
            $score >= 70 => 'good',
            $score >= 55 => 'mediocre',
            $score >= 40 => 'bad',
            default => 'avoid',
        };
    }

    private function floatOrNull(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }

        return null;
    }
}
