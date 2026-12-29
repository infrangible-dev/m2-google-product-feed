<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Test\Unit\Model;

use FeWeDev\Base\Variables;
use Infrangible\GoogleProductFeed\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests the country of the feed and whether its prices contain tax.
 */
class ConfigTest extends TestCase
{
    /**
     * Creates the settings with the values by path.
     *
     * @param array<string, string> $values
     *
     * @return Config
     */
    private function createConfig(array $values): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn(string $path): ?string => $values[ $path ] ?? null
        );

        return new Config($scopeConfig, new Variables());
    }

    /**
     * Without setting, the default country of the store view is used; only the USA and Canada have prices without tax.
     */
    public function testUsesTheTaxOfTheCountry(): void
    {
        $germany = $this->createConfig(['general/country/default' => 'DE']);

        $this->assertSame('DE', $germany->getCountry(1));
        $this->assertTrue($germany->isPriceWithTax(1));

        $canada = $this->createConfig(['general/country/default' => 'DE', Config::GOOGLE . 'country' => 'CA']);

        $this->assertSame('CA', $canada->getCountry(1));
        $this->assertFalse($canada->isPriceWithTax(1));
    }
}
