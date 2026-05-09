<?php

namespace App\Console\Commands;

use App\Services\Trading\ExamplesLoader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trading:seed-examples')]
#[Description('Importe les exemples annotés depuis storage/app/trading/examples/exemple/* dans la table trade_examples')]
class SeedTradingExamples extends Command
{
    public function handle(ExamplesLoader $loader): int
    {
        $this->info('🌱 Import des exemples annotés...');

        $result = $loader->seedFromDisk();

        if (isset($result['message'])) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info("✅ {$result['created']} exemple(s) importé(s) ({$result['skipped']} ignoré(s)).");

        return self::SUCCESS;
    }
}
