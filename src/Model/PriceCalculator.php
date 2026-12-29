<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Stores;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\Store;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\Config as TaxConfig;

/**
 * Calculates the prices as Google wants them: with the tax that guests of the store view pay, without tax for the USA
 * and Canada, in the currency of the product page.
 *
 * Magento's own calculation returns the price without tax if the shop enters and shows prices without tax.
 */
class PriceCalculator
{
    /**
     * @param Stores $storeHelper
     * @param Variables $variables
     * @param Config $config
     * @param Calculation $taxCalculation
     * @param TaxConfig $taxConfig
     */
    public function __construct(
        protected Stores $storeHelper,
        protected Variables $variables,
        protected Config $config,
        protected Calculation $taxCalculation,
        protected TaxConfig $taxConfig
    ) {
    }

    /**
     * Returns the price with currency, for example 34.00 EUR.
     *
     * @param int $storeId
     * @param float $price the price as entered in the catalog, in the base currency
     * @param int $taxClassId
     *
     * @return string
     * @throws NoSuchEntityException
     */
    public function calculate(int $storeId, float $price, int $taxClassId): string
    {
        $store = $this->storeHelper->getStore($storeId);

        [$price, $currencyCode] = $this->convert(
            $store,
            $this->applyTax($store, $price, $taxClassId, $this->config->isPriceWithTax($storeId))
        );

        return sprintf('%s %s', number_format($price, 2, '.', ''), $currencyCode);
    }

    /**
     * Returns the price with or without tax.
     *
     * @param Store $store
     * @param float $price
     * @param int $taxClassId
     * @param bool $withTax
     *
     * @return float
     */
    private function applyTax(Store $store, float $price, int $taxClassId, bool $withTax): float
    {
        $isPriceWithTax = $this->taxConfig->priceIncludesTax($store);

        if ($taxClassId === 0 || (! $isPriceWithTax && ! $withTax)) {
            return $price;
        }

        // without addresses, the rate of the default destination of the store view for guests
        $request = $this->taxCalculation->getRateRequest(null, null, null, $store);
        $request->setData('product_class_id', $taxClassId);

        $rate = $this->taxCalculation->getRate($request);

        if ($isPriceWithTax) {
            // the entered price contains the tax of the shop, with cross border trade the one of the customer
            $includedRate = $this->taxConfig->crossBorderTradeEnabled($store) ? $rate :
                $this->taxCalculation->getStoreRate($request, $store);

            $price /= 1 + $includedRate / 100;
        }

        return $withTax ? $price * (1 + $rate / 100) : $price;
    }

    /**
     * Converts the price into the currency of the store view; without exchange rate, Magento shows the base currency.
     *
     * @param Store $store
     * @param float $price
     *
     * @return array{float, string}
     */
    private function convert(Store $store, float $price): array
    {
        $baseCurrencyCode = $this->variables->stringValueOrDefault($store->getBaseCurrencyCode());
        $currencyCode = $this->variables->stringValueOrDefault($store->getDefaultCurrencyCode());

        if ($currencyCode === '' || $currencyCode === $baseCurrencyCode) {
            return [$price, $baseCurrencyCode];
        }

        try {
            return [(float)$store->getBaseCurrency()->convert($price, $currencyCode), $currencyCode];
        } catch (Exception) {
            return [$price, $baseCurrencyCode];
        }
    }
}
