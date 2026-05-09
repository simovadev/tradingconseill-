<?php

namespace Tests\Unit;

use App\Services\Trading\MarketData\Candle;
use App\Services\Trading\MarketData\CandleFormatter;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CandleFormatterTest extends TestCase
{
    public function test_returns_message_when_empty(): void
    {
        $formatter = new CandleFormatter;
        $output = $formatter->compact([], 'BTCUSD', 'M15');
        $this->assertStringContainsString('aucune bougie', $output);
    }

    public function test_formats_simple_candles(): void
    {
        $formatter = new CandleFormatter;
        $candles = [
            new Candle(Carbon::parse('2026-05-09 10:00'), 100.10, 100.50, 99.80, 100.30, 1500),
            new Candle(Carbon::parse('2026-05-09 10:15'), 100.30, 100.70, 100.20, 100.60, 2100),
        ];

        $output = $formatter->compact($candles, 'BTCUSD', 'M15');

        $this->assertStringContainsString('Bougies M15 (BTCUSD)', $output);
        $this->assertStringContainsString('Total : 2 bougies', $output);
        $this->assertStringContainsString('[10:00]', $output);
        $this->assertStringContainsString('[10:15]', $output);
        $this->assertStringContainsString('100.10', $output);
    }

    public function test_samples_when_too_many_candles(): void
    {
        $formatter = new CandleFormatter;
        $candles = [];
        for ($i = 0; $i < 500; $i++) {
            $candles[] = new Candle(
                Carbon::parse('2026-05-09 09:00')->addMinutes($i),
                100, 101, 99, 100.5, 100
            );
        }

        $output = $formatter->compact($candles, 'BTCUSD', 'M1', 50);
        $this->assertStringContainsString('Total : 500 bougies', $output);
        // Doit avoir échantillonné
        $lines = substr_count($output, '[');
        $this->assertLessThan(100, $lines);
    }

    public function test_candle_compact_includes_volume(): void
    {
        $candle = new Candle(Carbon::parse('2026-05-09 10:00'), 4715.30, 4715.60, 4715.20, 4715.50, 250);
        $compact = $candle->toCompact(2);
        $this->assertStringContainsString('v=250', $compact);
    }

    public function test_candle_compact_no_volume(): void
    {
        $candle = new Candle(Carbon::parse('2026-05-09 10:00'), 4715.30, 4715.60, 4715.20, 4715.50);
        $compact = $candle->toCompact(2);
        $this->assertStringNotContainsString('v=', $compact);
    }

    public function test_candle_bullish_detection(): void
    {
        $bull = new Candle(Carbon::parse('now'), 100, 102, 99, 101);
        $bear = new Candle(Carbon::parse('now'), 100, 102, 99, 99.5);

        $this->assertTrue($bull->isBullish());
        $this->assertFalse($bear->isBullish());
    }
}
