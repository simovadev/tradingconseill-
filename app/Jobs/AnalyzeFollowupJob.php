<?php

namespace App\Jobs;

use App\Models\TradeFollowup;
use App\Services\Trading\FollowupAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeFollowupJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public int $tries = 1;

    public function __construct(public int $followupId) {}

    public function handle(FollowupAnalyzer $analyzer): void
    {
        $followup = TradeFollowup::query()->with('trade')->findOrFail($this->followupId);
        $analyzer->analyze($followup);
    }
}
