<?php

namespace App\Console\Commands;

use App\Services\Trading\MarketData\CandleFormatter;
use App\Services\Trading\MarketData\MarketDataFetcher;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trading:fetch-candles {symbol} {--interval=M15} {--from=} {--to=} {--max=50}')]
#[Description('Récupère et affiche les bougies pour un symbole. Ex: php artisan trading:fetch-candles BTCUSD --interval=M15 --from="2026-05-09 09:00" --to="2026-05-09 12:00"')]
class FetchCandles extends Command
{
    public function handle(MarketDataFetcher $fetcher, CandleFormatter $formatter): int
    {
        $symbol = (string) $this->argument('symbol');
        $interval = (string) $this->option('interval');
        $from = $this->option('from')
            ? Carbon::parse((string) $this->option('from'))
            : Carbon::now()->subHours(3);
        $to = $this->option('to')
            ? Carbon::parse((string) $this->option('to'))
            : Carbon::now();
        $max = (int) $this->option('max');

        $provider = $fetcher->providerFor($symbol);

        $this->line("Symbol:   <info>{$symbol}</info>");
        $this->line("Interval: <info>{$interval}</info>");
        $this->line("From:     <info>{$from->format('Y-m-d H:i')}</info>");
        $this->line("To:       <info>{$to->format('Y-m-d H:i')}</info>");
        $this->line('Provider: '.($provider ? "<info>{$provider}</info>" : '<error>aucun provider compatible</error>'));
        $this->line('');

        if (! $provider) {
            $this->error('Aucun provider ne supporte ce symbole. Vérifie le SymbolMapper et tes clés API.');

            return self::FAILURE;
        }

        $candles = $fetcher->fetch($symbol, $interval, $from, $to);

        if (empty($candles)) {
            $this->error('Aucune bougie reçue. Vérifie la clé API ou les paramètres.');

            return self::FAILURE;
        }

        $this->info('✓ '.\count($candles).' bougies récupérées');
        $this->line('');
        $this->line($formatter->compact($candles, $symbol, $interval, $max));

        return self::SUCCESS;
    }
}
