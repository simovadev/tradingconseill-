<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TradeExample extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'rules_respected' => 'array',
        'rules_violated' => 'array',
        'image_paths' => 'array',
        'is_seed' => 'boolean',
        'active' => 'boolean',
    ];

    public function sourceTrade(): BelongsTo
    {
        return $this->belongsTo(Trade::class, 'source_trade_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->where('category', 'valid');
    }

    public function scopeInvalid(Builder $query): Builder
    {
        return $query->where('category', 'invalid');
    }

    public function scopePedagogical(Builder $query): Builder
    {
        return $query->where('category', 'pedagogical');
    }

    public function imagesAsBase64(): array
    {
        return collect($this->image_paths)
            ->map(function (string $path) {
                $disk = Storage::disk('trading');
                if (! $disk->exists($path)) {
                    return null;
                }
                $mime = mime_content_type($disk->path($path)) ?: 'image/png';

                return [
                    'path' => $path,
                    'mime' => $mime,
                    'base64' => base64_encode((string) $disk->get($path)),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
