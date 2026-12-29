<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model;

use FeWeDev\Base\Variables;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The settings of the Google product feed.
 */
class Config
{
    public const GOOGLE = 'infrangible_googleproductfeed/google/';

    /** The countries whose prices Google wants without tax. */
    private const COUNTRIES_WITHOUT_TAX = ['US', 'CA'];

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param Variables $variables
     */
    public function __construct(protected ScopeConfigInterface $scopeConfig, protected Variables $variables)
    {
    }

    /**
     * Checks whether the store view has a feed.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::GOOGLE . 'enable', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Checks whether the delta export updates the changed products in the feed of the store view.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function useForDelta(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::GOOGLE . 'use_for_delta', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Returns the cron expression of the full export, empty for no schedule.
     *
     * @return string
     */
    public function getSchedule(): string
    {
        return trim($this->variables->stringValueOrDefault($this->scopeConfig->getValue(self::GOOGLE . 'schedule')));
    }

    /**
     * Returns the brand of products without brand, empty for none.
     *
     * @param int $storeId
     *
     * @return string
     */
    public function getDefaultBrand(int $storeId): string
    {
        return $this->getStoreValue(self::GOOGLE . 'brand', $storeId);
    }

    /**
     * Returns the country the products are offered in: of the setting, else the default country of the store view.
     *
     * @param int $storeId
     *
     * @return string
     */
    public function getCountry(int $storeId): string
    {
        $country = $this->getStoreValue(self::GOOGLE . 'country', $storeId);

        return strtoupper($country !== '' ? $country : $this->getStoreValue('general/country/default', $storeId));
    }

    /**
     * Checks whether Google wants the prices of the store view with tax: everywhere except in the USA and Canada.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function isPriceWithTax(int $storeId): bool
    {
        return ! in_array($this->getCountry($storeId), self::COUNTRIES_WITHOUT_TAX, true);
    }

    /**
     * Returns the unit of the weights of the store view: kg or lb.
     *
     * @param int $storeId
     *
     * @return string
     */
    public function getWeightUnit(int $storeId): string
    {
        return $this->getStoreValue('general/locale/weight_unit', $storeId) === 'kgs' ? 'kg' : 'lb';
    }

    /**
     * Returns the value of the setting in the store view.
     *
     * @param string $path
     * @param int $storeId
     *
     * @return string
     */
    private function getStoreValue(string $path, int $storeId): string
    {
        return trim(
            $this->variables->stringValueOrDefault(
                $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId)
            )
        );
    }
}
