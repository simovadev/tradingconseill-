<?php

use App\Models\Trade;
use App\Models\TradeScreenshot;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

Route::get('/', function () {
    return view('home');
})->name('home');

Route::get('/trades', function () {
    return view('trades-index');
})->name('trades.index');

Route::get('/stats', function () {
    return view('stats');
})->name('stats');

Route::get('/trades/{trade}', function (Trade $trade) {
    return view('trade-show', ['tradeId' => $trade->id]);
})->name('trade.show');

Route::get('/screenshots/{screenshot}', function (TradeScreenshot $screenshot): BinaryFileResponse {
    return response()->file($screenshot->processedAbsolutePath());
})->name('trade.screenshot');

Route::get('/followup-screenshots/{path}', function (string $path) {
    $decoded = base64_decode($path, true);
    if (! $decoded || ! Illuminate\Support\Facades\Storage::disk('trading')->exists($decoded)) {
        abort(404);
    }

    return response()->file(Illuminate\Support\Facades\Storage::disk('trading')->path($decoded));
})->where('path', '.*')->name('trade.followup.screenshot');
