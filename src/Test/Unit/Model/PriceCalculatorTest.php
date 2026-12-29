<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Test\Unit\Model;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Stores;
use Infrangible\GoogleProductFeed\Model\Config;
use Infrangible\GoogleProductFeed\Model\PriceCalculator;
use Magento\Directory\Model\Currency;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\Config as TaxConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the prices of the Google feed: with and without tax, and in the currency of the store view.
 */
class PriceCalculatorTest extends TestCase
{
    /**
     * Creates the calculator for a shop in Germany.
     *
     * @param bool $isEnteredWithTax
     * @param bool $isExportedWithTax
     * @param float $rate the tax rate of the customer
     * @param bool $isCrossBorderTrade
     * @param string $currencyCode the currency that the store view shows
     * @param float|null $exchangeRate
     *
     * @return PriceCalculator
     */
    private function createCalculator(
        bool $isEnteredWithTax,
        bool $isExportedWithTax,
        float $rate = 19.0,
        bool $isCrossBorderTrade = false,
        string $currencyCode = 'EUR',
        ?float $exchangeRate = null
    ): PriceCalculator {
        $currency = $this->createStub(Currency::class);
        $currency->method('convert')->willReturnCallback(
            static fn(float $price): float => $exchangeRate !== null ? $price * $exchangeRate :
                throw new Exception('Undefined rate')
        );

        $store = $this->createStub(Store::class);
        $store->method('getBaseCurrencyCode')->willReturn('EUR');
        $store->method('getDefaultCurrencyCode')->willReturn($currencyCode);
        $store->method('getBaseCurrency')->willReturn($currency);

        $storeHelper = $this->createStub(Stores::class);
        $storeHelper->method('getStore')->willReturn($store);

        $config = $this->createStub(Config::class);
        $config->method('isPriceWithTax')->willReturn($isExportedWithTax);

        $taxCalculation = $this->createStub(Calculation::class);
        $taxCalculation->method('getRateRequest')->willReturn(new DataObject());
        $taxCalculation->method('getRate')->willReturn($rate);
        $taxCalculation->method('getStoreRate')->willReturn(19.0);

        $taxConfig = $this->createStub(TaxConfig::class);
        $taxConfig->method('priceIncludesTax')->willReturn($isEnteredWithTax);
        $taxConfig->method('crossBorderTradeEnabled')->willReturn($isCrossBorderTrade);

        return new PriceCalculator($storeHelper, new Variables(), $config, $taxCalculation, $taxConfig);
    }

    /**
     * Returns the ways to enter and to export prices, the tax rate of the customer and the expected price.
     *
     * @return array<string, array{bool, bool, float, bool, string}>
     */
    public static function getTaxCases(): array
    {
        return [
            'net to gross'                  => [false, true, 19.0, false, '119.00 EUR'],
            'net to net'                    => [false, false, 19.0, false, '100.00 EUR'],
            'gross to gross'                => [true, true, 19.0, false, '100.00 EUR'],
            'gross to net'                  => [true, false, 19.0, false, '84.03 EUR'],
            'gross to gross abroad'         => [true, true, 20.0, false, '100.84 EUR'],
            'the same gross price abroad'   => [true, true, 20.0, true, '100.00 EUR'],
            'net to gross abroad'           => [false, true, 20.0, false, '120.00 EUR']
        ];
    }

    /**
     * Prices are exported with or without tax, no matter how the shop enters them.
     *
     * @param bool $isEnteredWithTax
     * @param bool $isExportedWithTax
     * @param float $rate
     * @param bool $isCrossBorderTrade
     * @param string $expected
     *
     * @throws Exception
     *
     * @dataProvider getTaxCases
     */
    #[DataProvider('getTaxCases')]
    public function testAppliesTheTax(
        bool $isEnteredWithTax,
        bool $isExportedWithTax,
        float $rate,
        bool $isCrossBorderTrade,
        string $expected
    ): void {
        $calculator = $this->createCalculator($isEnteredWithTax, $isExportedWithTax, $rate, $isCrossBorderTrade);

        $this->assertSame($expected, $calculator->calculate(1, 100.0, 2));
    }

    /**
     * Products without tax class have no tax.
     *
     * @throws Exception
     */
    public function testKeepsPricesWithoutTaxClass(): void
    {
        $this->assertSame('100.00 EUR', $this->createCalculator(false, true)->calculate(1, 100.0, 0));
    }

    /**
     * Prices are converted into the currency of the store view, and stay in the base currency without exchange rate.
     *
     * @throws Exception
     */
    public function testConvertsTheCurrency(): void
    {
        $this->assertSame(
            '113.05 CHF',
            $this->createCalculator(false, true, 19.0, false, 'CHF', 0.95)->calculate(1, 100.0, 2)
        );
        $this->assertSame(
            '119.00 EUR',
            $this->createCalculator(false, true, 19.0, false, 'CHF')->calculate(1, 100.0, 2)
        );
    }
}
