<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentResponse extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'raw_response' => 'array',
        'parsed_response' => 'array',
        'rules_check' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['pending', 'running'], true);
    }
}
