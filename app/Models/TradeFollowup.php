<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TradeFollowup extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'screenshot_paths' => 'array',
        'ai_analysis' => 'array',
        'analyzed_at' => 'datetime',
        'market_data_from' => 'datetime',
        'market_data_to' => 'datetime',
        'market_data_intervals' => 'array',
        'market_data_counts' => 'array',
    ];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function screenshotUrls(): array
    {
        return collect($this->screenshot_paths ?? [])
            ->map(fn (string $path) => route('trade.followup.screenshot', ['path' => base64_encode($path)]))
            ->all();
    }

    public function isRunning(): bool
    {
        return \in_array($this->status, ['pending', 'analyzing'], true);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }
}
