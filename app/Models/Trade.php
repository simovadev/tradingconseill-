<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Trade extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'verdict', 'probability_label', 'consensus_score', 'execution_status', 'result'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $guarded = [];

    protected $casts = [
        'verdict_summary' => 'array',
        'attention_points' => 'array',
        'analyzed_at' => 'datetime',
        'entry_price' => 'decimal:5',
        'stop_loss' => 'decimal:5',
        'take_profit' => 'decimal:5',
        'suggested_entry' => 'decimal:5',
        'suggested_stop_loss' => 'decimal:5',
        'suggested_take_profit' => 'decimal:5',
        'risk_reward' => 'decimal:2',
        'actual_rr' => 'decimal:2',
        'market_data_from' => 'datetime',
        'market_data_to' => 'datetime',
        'market_data_intervals' => 'array',
        'market_data_counts' => 'array',
    ];

    public function screenshots(): HasMany
    {
        return $this->hasMany(TradeScreenshot::class);
    }

    public function agentResponses(): HasMany
    {
        return $this->hasMany(AgentResponse::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(TradeFollowup::class)->orderBy('created_at');
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(TradeChatMessage::class)->orderBy('created_at');
    }

    public function screenshot(string $role): ?TradeScreenshot
    {
        return $this->screenshots->firstWhere('timeframe_role', $role);
    }

    public function agentResponse(string $role): ?AgentResponse
    {
        return $this->agentResponses->firstWhere('agent_role', $role);
    }

    protected function computedRiskReward(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->entry_price || ! $this->stop_loss || ! $this->take_profit) {
                return null;
            }

            $risk = abs((float) $this->entry_price - (float) $this->stop_loss);
            $reward = abs((float) $this->take_profit - (float) $this->entry_price);

            return $risk > 0 ? round($reward / $risk, 2) : null;
        });
    }
}
