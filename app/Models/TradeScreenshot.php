<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TradeScreenshot extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function servedUrl(): string
    {
        return route('trade.screenshot', ['screenshot' => $this->id]);
    }

    public function processedAbsolutePath(): string
    {
        return Storage::disk('trading')->path($this->processed_path);
    }

    public function processedBase64(): string
    {
        $contents = (string) Storage::disk('trading')->get($this->processed_path);
        $mime = mime_content_type($this->processedAbsolutePath()) ?: 'image/png';

        return "data:{$mime};base64,".base64_encode($contents);
    }
}
