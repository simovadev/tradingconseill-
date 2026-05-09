<?php

namespace App\Services\Trading\MarketData;

use App\Services\Trading\MarketData\Providers\BinanceProvider;
use App\Services\Trading\MarketData\Providers\MarketDataProvider;
use App\Services\Trading\MarketData\Providers\TwelveDataProvider;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class MarketDataFetcher
{
    /** @var MarketDataProvider[] */
    private array $providers;

    public function __construct(
        BinanceProvider $binance,
        TwelveDataProvider $twelveData,
    ) {
        // Ordre prioritaire : Binance d'abord (gratuit illimité), puis Twelve Data
        $this->providers = [$binance, $twelveData];
    }

    /**
     * @return Candle[]
     */
    public function fetch(string $symbol, string $interval, CarbonInterface $from, CarbonInterface $to): array
    {
        $cacheKey = sprintf(
            'market:v2:%s:%s:%d:%d',
            strtolower($symbol),
            strtolower($interval),
            $from->getTimestamp(),
            $to->getTimestamp(),
        );

        // On stocke des arrays sérialisables (pas des objets Candle), évite les
        // bugs de désérialisation après cache:clear ou changement de namespace.
        $rawCandles = Cache::remember($cacheKey, now()->addMinutes(2), function () use ($symbol, $interval, $from, $to) {
            foreach ($this->providers as $provider) {
                if ($provider->supports($symbol)) {
                    $candles = $provider->fetch($symbol, $interval, $from, $to);
                    if (! empty($candles)) {
                        return array_map(fn (Candle $c) => [
                            't' => $c->time->getTimestamp(),
                            'o' => $c->open,
                            'h' => $c->high,
                            'l' => $c->low,
                            'c' => $c->close,
                            'v' => $c->volume,
                        ], $candles);
                    }
                }
            }

            return [];
        });

        if (empty($rawCandles)) {
            return [];
        }

        // Si jamais d'anciens objets Candle (incomplete class) traînent en cache → on flush et refetch
        if (! \is_array($rawCandles[0] ?? null)) {
            Cache::forget($cacheKey);

            return $this->fetch($symbol, $interval, $from, $to);
        }

        return array_map(fn (array $r) => new Candle(
            time: Carbon::createFromTimestamp($r['t']),
            open: (float) $r['o'],
            high: (float) $r['h'],
            low: (float) $r['l'],
            close: (float) $r['c'],
            volume: $r['v'] !== null ? (float) $r['v'] : null,
        ), $rawCandles);
    }

    public function providerFor(string $symbol): ?string
    {
        foreach ($this->providers as $provider) {
            if ($provider->supports($symbol)) {
                return $provider->name();
            }
        }

        return null;
    }
}
