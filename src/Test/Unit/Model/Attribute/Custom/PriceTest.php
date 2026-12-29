<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Test\Unit\Model\Attribute\Custom;

use Exception;
use FeWeDev\Base\Arrays;
use FeWeDev\Base\Variables;
use Infrangible\CatalogProductFeed\Helper\Custom;
use Infrangible\CatalogProductFeed\Helper\Data;
use Infrangible\Core\Helper\Database;
use Infrangible\Core\Helper\Stores;
use Infrangible\Core\Helper\Url;
use Infrangible\GoogleProductFeed\Model\Attribute\Custom\Price;
use Infrangible\GoogleProductFeed\Model\Attribute\Custom\SalePrice;
use Infrangible\GoogleProductFeed\Model\PriceCalculator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests which price and tax class of a product the Google feed uses.
 */
class PriceTest extends TestCase
{
    /**
     * Runs the custom field; the result has the price and the tax class.
     *
     * @param class-string<Price> $className
     * @param array<string, mixed> $productData
     * @param array<string, mixed> $indexedPrices
     * @param list<array<string, mixed>> $grouped
     *
     * @return string|null
     * @throws Exception
     */
    private function process(
        string $className,
        array $productData,
        array $indexedPrices,
        array $grouped = []
    ): ?string {
        $priceCalculator = $this->createStub(PriceCalculator::class);
        $priceCalculator->method('calculate')->willReturnCallback(
            static fn(int $storeId, float $price, int $taxClassId): string => "$price tax class $taxClassId"
        );

        $variables = new Variables();
        $customField = new $className(
            $variables,
            new Arrays($variables),
            $this->createStub(Database::class),
            $this->createStub(Url::class),
            $this->createStub(Stores::class),
            $this->createStub(Data::class),
            $this->createStub(Custom::class),
            new NullLogger(),
            $priceCalculator
        );

        return $customField->process(1, $productData, false, [], [], [], $indexedPrices, [], [], [], $grouped);
    }

    /**
     * Simple products have their price and the final price of the index.
     *
     * @throws Exception
     */
    public function testReturnsThePricesOfSimpleProducts(): void
    {
        $productData = [
            'type_id'      => 'simple',
            'price'        => '45.000000',
            'tax_class_id' => ['id' => '2', 'value' => 'Taxable Goods']
        ];
        $indexedPrices = ['final_price' => '40.500000', 'min_price' => '40.500000'];

        $this->assertSame('45 tax class 2', $this->process(Price::class, $productData, $indexedPrices));
        $this->assertSame('40.5 tax class 2', $this->process(SalePrice::class, $productData, $indexedPrices));
    }

    /**
     * Grouped and bundle products have the lowest price and the tax class of their products, but no sale price.
     *
     * @throws Exception
     */
    public function testReturnsTheLowestPriceOfCompositeProducts(): void
    {
        $productData = ['type_id' => 'grouped', 'price' => null, 'tax_class_id' => '0'];
        $indexedPrices = ['final_price' => null, 'min_price' => '14.000000'];
        $grouped = [['type_id' => 'simple', 'tax_class_id' => '2']];

        $this->assertSame('14 tax class 2', $this->process(Price::class, $productData, $indexedPrices, $grouped));
        $this->assertNull($this->process(SalePrice::class, $productData, $indexedPrices, $grouped));
    }

    /**
     * Products without price are left out by the feed.
     *
     * @throws Exception
     */
    public function testReturnsNoPriceOfFreeProducts(): void
    {
        $this->assertNull($this->process(Price::class, ['type_id' => 'simple', 'price' => '0.000000'], []));
        $this->assertNull($this->process(Price::class, ['type_id' => 'simple'], []));
    }
}
