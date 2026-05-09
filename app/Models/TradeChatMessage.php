<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TradeChatMessage extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'attachment_paths' => 'array',
        'market_data_from' => 'datetime',
        'market_data_to' => 'datetime',
        'market_data_intervals' => 'array',
        'market_data_counts' => 'array',
        'structured_data' => 'array',
    ];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function isFromUser(): bool
    {
        return $this->role === 'user';
    }

    public function isFromAssistant(): bool
    {
        return $this->role === 'assistant';
    }

    public function isPending(): bool
    {
        return \in_array($this->status, ['pending', 'analyzing'], true);
    }

    public function scopeForTrade(Builder $q, int $tradeId): Builder
    {
        return $q->where('trade_id', $tradeId);
    }
}
