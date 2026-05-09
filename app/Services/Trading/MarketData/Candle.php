<?php

namespace App\Services\Trading\MarketData;

use Carbon\Carbon;

final class Candle
{
    public function __construct(
        public readonly Carbon $time,
        public readonly float $open,
        public readonly float $high,
        public readonly float $low,
        public readonly float $close,
        public readonly ?float $volume = null,
    ) {}

    public function toCompact(int $precision = 5): string
    {
        $t = $this->time->format('H:i');
        $o = number_format($this->open, $precision, '.', '');
        $h = number_format($this->high, $precision, '.', '');
        $l = number_format($this->low, $precision, '.', '');
        $c = number_format($this->close, $precision, '.', '');
        $v = $this->volume !== null ? ' v='.number_format($this->volume, 0, '.', '') : '';

        return "[{$t}] O={$o} H={$h} L={$l} C={$c}{$v}";
    }

    public function isBullish(): bool
    {
        return $this->close > $this->open;
    }

    public function bodySize(): float
    {
        return abs($this->close - $this->open);
    }

    public function range(): float
    {
        return $this->high - $this->low;
    }

    public function upperWick(): float
    {
        return $this->high - max($this->open, $this->close);
    }

    public function lowerWick(): float
    {
        return min($this->open, $this->close) - $this->low;
    }
}
