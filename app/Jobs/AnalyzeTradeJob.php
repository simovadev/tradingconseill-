<?php

namespace App\Jobs;

use App\Models\Trade;
use App\Services\Trading\TradeAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeTradeJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $tradeId) {}

    public function handle(TradeAnalyzer $analyzer): void
    {
        $trade = Trade::query()->with(['screenshots', 'agentResponses'])->findOrFail($this->tradeId);
        $analyzer->analyze($trade);
    }
}
