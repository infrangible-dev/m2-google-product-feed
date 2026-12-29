<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model\Attribute\Custom;

use FeWeDev\Base\Arrays;
use FeWeDev\Base\Variables;
use Infrangible\CatalogProductFeed\Helper\Custom;
use Infrangible\CatalogProductFeed\Helper\Data;
use Infrangible\CatalogProductFeed\Model\Attribute\Custom\AbstractCustom;
use Infrangible\Core\Helper\Database;
use Infrangible\Core\Helper\Stores;
use Infrangible\Core\Helper\Url;
use Infrangible\GoogleProductFeed\Model\PriceCalculator;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

/**
 * The price of the product as Google wants it: for configurable, bundle and grouped products their minimal price.
 */
class Price extends AbstractCustom
{
    /**
     * @param Variables $variables
     * @param Arrays $arrays
     * @param Database $databaseHelper
     * @param Url $urlHelper
     * @param Stores $storeHelper
     * @param Data $productFeedHelper
     * @param Custom $customHelper
     * @param LoggerInterface $logging
     * @param PriceCalculator $priceCalculator
     */
    public function __construct(
        Variables $variables,
        Arrays $arrays,
        Database $databaseHelper,
        Url $urlHelper,
        Stores $storeHelper,
        Data $productFeedHelper,
        Custom $customHelper,
        LoggerInterface $logging,
        protected PriceCalculator $priceCalculator
    ) {
        parent::__construct(
            $variables,
            $arrays,
            $databaseHelper,
            $urlHelper,
            $storeHelper,
            $productFeedHelper,
            $customHelper,
            $logging
        );
    }

    /**
     * Returns the value of the field.
     *
     * @param int $storeId
     * @param array $productData
     * @param bool $isChild
     * @param array $categoryPaths
     * @param array $urlRewrites
     * @param array $galleryImages
     * @param array $indexedPrices
     * @param array $stockItem
     * @param array $children
     * @param array $bundled
     * @param array $grouped
     * @phpstan-param array<string, mixed> $productData
     * @phpstan-param array<int|string, array<string, mixed>> $categoryPaths
     * @phpstan-param array<int|string, mixed> $urlRewrites
     * @phpstan-param array<int|string, mixed> $galleryImages
     * @phpstan-param array<string, mixed> $indexedPrices
     * @phpstan-param array<string, mixed> $stockItem
     * @phpstan-param array<int|string, array<string, mixed>> $children
     * @phpstan-param array<int|string, array<string, mixed>> $bundled
     * @phpstan-param array<int|string, array<string, mixed>> $grouped
     *
     * @return string|null
     * @throws NoSuchEntityException
     */
    public function process(
        int $storeId,
        array $productData,
        bool $isChild,
        array $categoryPaths,
        array $urlRewrites,
        array $galleryImages,
        array $indexedPrices,
        array $stockItem,
        array $children,
        array $bundled,
        array $grouped
    ): ?string {
        $price = $this->getPrice($productData, $indexedPrices);

        if (! is_numeric($price) || (float)$price <= 0) {
            return null;
        }

        return $this->priceCalculator->calculate(
            $storeId,
            (float)$price,
            $this->getTaxClassId(array_values([$productData, ...$children, ...$bundled, ...$grouped]))
        );
    }

    /**
     * Returns the price in the base currency, as entered in the catalog.
     *
     * @param array $productData
     * @param array $indexedPrices
     * @phpstan-param array<string, mixed> $productData
     * @phpstan-param array<string, mixed> $indexedPrices
     *
     * @return mixed
     */
    protected function getPrice(array $productData, array $indexedPrices): mixed
    {
        return $this->isCompositeWithMinPrice($productData) ? $indexedPrices[ 'min_price' ] ?? null :
            $productData[ 'price' ] ?? null;
    }

    /**
     * Returns the tax class of the product; bundles and grouped products without one have the one of their products.
     *
     * @param array $productsData the data of the product, then of its products
     * @phpstan-param list<array<string, mixed>> $productsData
     *
     * @return int
     */
    private function getTaxClassId(array $productsData): int
    {
        foreach ($productsData as $productData) {
            $taxClassId = $productData[ 'tax_class_id' ] ?? null;

            if (is_array($taxClassId)) {
                $taxClassId = $taxClassId[ 'id' ] ?? null;
            }

            if (is_numeric($taxClassId) && (int)$taxClassId > 0) {
                return (int)$taxClassId;
            }

            if (! $this->isCompositeWithMinPrice($productsData[ 0 ])) {
                break;
            }
        }

        return 0;
    }

    /**
     * Returns the product attributes that the custom field needs.
     *
     * @return string[]
     */
    public function requireEavAttributeCodes(): array
    {
        return ['price', 'tax_class_id'];
    }
}
