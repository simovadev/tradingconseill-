<?php

namespace Tests\Unit;

use App\Services\Trading\MarketData\SymbolMapper;
use PHPUnit\Framework\TestCase;

class SymbolMapperTest extends TestCase
{
    public function test_classifies_crypto(): void
    {
        $this->assertSame('crypto', SymbolMapper::classOf('BTCUSD'));
        $this->assertSame('crypto', SymbolMapper::classOf('ETHUSDT'));
        $this->assertSame('crypto', SymbolMapper::classOf('SOLUSD'));
    }

    public function test_classifies_metal(): void
    {
        $this->assertSame('metal', SymbolMapper::classOf('XAUUSD'));
        $this->assertSame('metal', SymbolMapper::classOf('GOLD'));
        $this->assertSame('metal', SymbolMapper::classOf('XAGUSD'));
    }

    public function test_classifies_index(): void
    {
        $this->assertSame('index', SymbolMapper::classOf('NAS100'));
        $this->assertSame('index', SymbolMapper::classOf('US30'));
        $this->assertSame('index', SymbolMapper::classOf('GER40'));
    }

    public function test_classifies_forex(): void
    {
        $this->assertSame('forex', SymbolMapper::classOf('EURUSD'));
        $this->assertSame('forex', SymbolMapper::classOf('GBPJPY'));
    }

    public function test_to_binance_appends_t(): void
    {
        $this->assertSame('BTCUSDT', SymbolMapper::toBinance('BTCUSD'));
        $this->assertSame('ETHUSDT', SymbolMapper::toBinance('ETHUSDT'));
    }

    public function test_to_twelve_data_metals(): void
    {
        $this->assertSame('XAU/USD', SymbolMapper::toTwelveData('XAUUSD'));
        $this->assertSame('XAG/USD', SymbolMapper::toTwelveData('XAGUSD'));
    }

    public function test_to_twelve_data_indices(): void
    {
        $this->assertSame('NDX', SymbolMapper::toTwelveData('NAS100'));
        $this->assertSame('SPX', SymbolMapper::toTwelveData('US500'));
        $this->assertSame('DJI', SymbolMapper::toTwelveData('US30'));
    }

    public function test_to_twelve_data_forex(): void
    {
        $this->assertSame('EUR/USD', SymbolMapper::toTwelveData('EURUSD'));
    }

    public function test_to_twelve_data_crypto(): void
    {
        $this->assertSame('BTC/USD', SymbolMapper::toTwelveData('BTCUSD'));
        $this->assertSame('BTC/USD', SymbolMapper::toTwelveData('BTCUSDT'));
    }

    public function test_price_precision(): void
    {
        $this->assertSame(2, SymbolMapper::pricePrecision('BTCUSD'));
        $this->assertSame(2, SymbolMapper::pricePrecision('XAUUSD'));
        $this->assertSame(5, SymbolMapper::pricePrecision('EURUSD'));
        $this->assertSame(3, SymbolMapper::pricePrecision('USDJPY'));
    }
}
