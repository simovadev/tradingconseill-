<?php

namespace Tests\Unit;

use App\Services\Trading\CostCalculator;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    private CostCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new CostCalculator;
    }

    public function test_gpt_5_pricing(): void
    {
        // GPT-5 : input $1.25, output $10.00 / 1M tokens
        $cost = $this->calc->costFor('gpt-5', 1_000_000, 1_000_000);
        $this->assertEqualsWithDelta(11.25, $cost, 0.01);
    }

    public function test_gpt_5_small_request(): void
    {
        $cost = $this->calc->costFor('gpt-5', 5000, 1000);
        // 5000 * 1.25/1M + 1000 * 10/1M = 0.00625 + 0.01 = 0.01625
        $this->assertEqualsWithDelta(0.01625, $cost, 0.0001);
    }

    public function test_gemini_pro_pricing(): void
    {
        $cost = $this->calc->costFor('gemini-3.1-pro-preview', 10_000, 2_000);
        // 10k * 1.25/1M + 2k * 10/1M = 0.0125 + 0.02 = 0.0325
        $this->assertEqualsWithDelta(0.0325, $cost, 0.001);
    }

    public function test_unknown_model_returns_zero(): void
    {
        $cost = $this->calc->costFor('unknown-model-xyz', 1000, 1000);
        $this->assertSame(0.0, $cost);
    }

    public function test_zero_tokens_returns_zero(): void
    {
        $cost = $this->calc->costFor('gpt-5', 0, 0);
        $this->assertSame(0.0, $cost);
    }

    public function test_groq_is_cheaper_than_gpt5(): void
    {
        $groqCost = $this->calc->costFor('openai/gpt-oss-120b', 10_000, 5_000);
        $gpt5Cost = $this->calc->costFor('gpt-5', 10_000, 5_000);
        $this->assertLessThan($gpt5Cost, $groqCost);
    }
}
