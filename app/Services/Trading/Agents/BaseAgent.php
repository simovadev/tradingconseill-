<?php

namespace App\Services\Trading\Agents;

use App\Models\Trade;

abstract class BaseAgent
{
    abstract public function role(): string;

    abstract public function provider(): string;

    abstract public function model(): string;

    abstract public function analyze(Trade $trade): AgentResult;

    protected function extractJson(string $content): ?array
    {
        $content = trim($content);

        $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = preg_replace('/\s*```$/', '', (string) $content);

        $decoded = json_decode((string) $content, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{(?:[^{}]|(?R))*\}/s', (string) $content, $m)) {
            $decoded = json_decode($m[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
