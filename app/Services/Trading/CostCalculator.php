<?php

namespace App\Services\Trading;

use App\Models\AgentResponse;
use App\Models\Trade;

class CostCalculator
{
    /**
     * Tarifs USD pour 1M de tokens (input / output).
     * À jour 2026-05.
     *
     * @var array<string, array{input:float, output:float}>
     */
    private const PRICING = [
        // OpenAI
        'gpt-5' => ['input' => 1.25, 'output' => 10.00],
        'gpt-5-mini' => ['input' => 0.25, 'output' => 2.00],
        'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
        'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
        // Gemini
        'gemini-3.1-pro-preview' => ['input' => 1.25, 'output' => 10.00],
        'gemini-3-pro' => ['input' => 1.25, 'output' => 10.00],
        'gemini-2.5-pro' => ['input' => 1.25, 'output' => 10.00],
        'gemini-2.5-flash' => ['input' => 0.075, 'output' => 0.30],
        // Groq (très bas)
        'openai/gpt-oss-120b' => ['input' => 0.15, 'output' => 0.75],
        'gpt-oss-120b' => ['input' => 0.15, 'output' => 0.75],
        'llama-3.3-70b-versatile' => ['input' => 0.59, 'output' => 0.79],
    ];

    public function costFor(string $model, int $inputTokens, int $outputTokens): float
    {
        $rate = self::PRICING[$model] ?? null;
        if (! $rate) {
            return 0.0;
        }

        return ($inputTokens * $rate['input'] + $outputTokens * $rate['output']) / 1_000_000;
    }

    public function costForResponse(AgentResponse $response): float
    {
        return $this->costFor(
            (string) $response->model,
            (int) ($response->input_tokens ?? 0),
            (int) ($response->output_tokens ?? 0),
        );
    }

    /**
     * Coût total d'un trade (somme des 3 agents + suivis).
     *
     * @return array{trade:float, followups:float, total:float, breakdown:array<string,float>}
     */
    public function costForTrade(Trade $trade): array
    {
        $tradeCost = 0.0;
        $breakdown = [];

        foreach ($trade->agentResponses as $resp) {
            $c = $this->costForResponse($resp);
            $tradeCost += $c;
            $breakdown[$resp->agent_role] = round($c, 4);
        }

        $followupsCost = 0.0;
        foreach ($trade->followups ?? [] as $f) {
            $c = $this->costFor(
                (string) config('services.gemini.model'),
                (int) ($f->input_tokens ?? 0),
                (int) ($f->output_tokens ?? 0),
            );
            $followupsCost += $c;
        }
        $breakdown['followups'] = round($followupsCost, 4);

        return [
            'trade' => round($tradeCost, 4),
            'followups' => round($followupsCost, 4),
            'total' => round($tradeCost + $followupsCost, 4),
            'breakdown' => $breakdown,
        ];
    }
}
