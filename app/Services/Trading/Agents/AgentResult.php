<?php

namespace App\Services\Trading\Agents;

class AgentResult
{
    public function __construct(
        public readonly bool $success,
        public readonly array $rawResponse = [],
        public readonly array $parsedResponse = [],
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public readonly ?int $latencyMs = null,
        public readonly ?string $errorMessage = null,
    ) {}

    public static function success(array $raw, array $parsed, ?int $in, ?int $out, int $latency): self
    {
        return new self(
            success: true,
            rawResponse: $raw,
            parsedResponse: $parsed,
            inputTokens: $in,
            outputTokens: $out,
            latencyMs: $latency,
        );
    }

    public static function failure(string $error, int $latencyMs = 0, array $raw = []): self
    {
        return new self(
            success: false,
            rawResponse: $raw,
            errorMessage: $error,
            latencyMs: $latencyMs,
        );
    }
}
