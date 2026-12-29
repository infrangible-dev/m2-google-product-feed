<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model\Attribute\Custom;

/**
 * The final price of the product from the price index as Google wants it: with special prices and catalog price rules.
 * The feed has it only if it is below the price.
 */
class SalePrice extends Price
{
    /**
     * Returns the final price in the base currency.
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
        return $this->isCompositeWithMinPrice($productData) ? null : $indexedPrices[ 'final_price' ] ?? null;
    }
}
