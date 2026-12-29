<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Test\Unit\Model\Integration;

use ArrayIterator;
use Exception;
use FeWeDev\Base\Arrays;
use FeWeDev\Base\Variables;
use Infrangible\CatalogProductFeed\Helper\Custom;
use Infrangible\CatalogProductFeed\Model\Attribute;
use Infrangible\CatalogProductFeed\Model\ResourceModel\Attribute\Collection;
use Infrangible\CatalogProductFeed\Model\ResourceModel\SuperAttributes;
use Infrangible\Core\Helper\Stores;
use Infrangible\GoogleProductFeed\Model\Config;
use Infrangible\GoogleProductFeed\Model\Google\FeedFile;
use Infrangible\GoogleProductFeed\Model\Google\Row;
use Infrangible\GoogleProductFeed\Model\ImageSize;
use Infrangible\GoogleProductFeed\Model\Integration\Google;
use Magento\Eav\Model\Entity\Attribute as EavAttribute;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Tests writing the Google feed: products, variants of configurable products and the images.
 */
class GoogleTest extends TestCase
{
    /** The feed attributes of the test: field => product attribute; the variants have all of them. */
    private const ATTRIBUTES = [
        'id'                    => 'sku',
        'title'                 => 'name',
        'link'                  => 'url',
        'image_link'            => 'image',
        'availability'          => 'availability',
        'price'                 => 'price',
        'brand'                 => 'manufacturer',
        'mpn'                   => 'mpn',
        'shipping_weight'       => 'weight',
        'additional_image_link' => 'images'
    ];

    private const PARENT = [
        'entity_id'    => '10',
        'type_id'      => 'configurable',
        'sku'          => 'MH01',
        'name'         => 'Hoodie',
        'url'          => 'https://shop.test/hoodie.html',
        'image'        => 'https://shop.test/media/mh01.jpg',
        'availability' => 'in_stock',
        'price'        => '52.00 EUR',
        'manufacturer' => ['id' => '5', 'value' => 'Luma'],
        'mpn'          => 'MH01',
        'images'       => ['https://shop.test/media/mh01-gray.jpg']
    ];

    private const VARIANT = [
        'entity_id'    => '11',
        'type_id'      => 'simple',
        'sku'          => 'MH01-XS-Black',
        'name'         => 'Hoodie-XS-Black',
        'availability' => 'out_of_stock',
        'price'        => '54.00 EUR',
        'weight'       => '1.000000',
        'color'        => ['id' => '49', 'value' => 'Black'],
        'capacity'     => ['id' => '167', 'value' => '20 L']
    ];

    /** @var list<array<string, mixed>> the written rows */
    private array $rows = [];

    /** @var list<string> the logged warnings */
    private array $warnings = [];

    /**
     * Creates the integration with the feed file of the test.
     *
     * @param bool $hasSmallImages
     *
     * @return Google
     */
    private function createIntegration(bool $hasSmallImages = false): Google
    {
        $eavAttributes = [];

        foreach (self::ATTRIBUTES as $attributeCode) {
            $eavAttribute = $this->createStub(EavAttribute::class);
            $eavAttribute->method('getAttributeCode')->willReturn($attributeCode);
            $eavAttributes[] = $eavAttribute;
        }

        $attributeHelper = $this->createStub(\Infrangible\Core\Helper\Attribute::class);
        $attributeHelper->method('getAttribute')->willReturnCallback(
            static fn(string $entityType, string $attributeId): EavAttribute => $eavAttributes[ (int)$attributeId - 1 ]
        );

        $config = $this->createStub(Config::class);
        $config->method('getDefaultBrand')->willReturn('Own Brand');
        $config->method('getWeightUnit')->willReturn('kg');

        $feedFile = $this->createStub(FeedFile::class);
        $feedFile->method('write')->willReturnCallback(
            function (array $row): void {
                $this->rows[] = $row;
            }
        );

        $imageSize = $this->createStub(ImageSize::class);
        $imageSize->method('isTooSmall')->willReturn($hasSmallImages);

        $superAttributes = $this->createStub(SuperAttributes::class);
        $superAttributes->method('getAttributes')->willReturn(
            [
                ['attribute_id' => 93, 'attribute_code' => 'color', 'label' => 'Color'],
                ['attribute_id' => 144, 'attribute_code' => 'capacity', 'label' => 'Capacity']
            ]
        );

        $store = $this->createStub(Store::class);
        $store->method('getCode')->willReturn('default');

        $storeHelper = $this->createStub(Stores::class);
        $storeHelper->method('getStore')->willReturn($store);

        $logging = new class (
            function (string $warning): void {
                $this->warnings[] = $warning;
            }
        ) extends AbstractLogger {
            /**
             * @param \Closure $addWarning
             */
            public function __construct(private readonly \Closure $addWarning)
            {
            }

            /**
             * Passes warnings to the test.
             *
             * @param mixed $level
             * @param string|Stringable $message
             * @param array<string, mixed> $context
             *
             * @return void
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'warning') {
                    ($this->addWarning)((string)$message);
                }
            }
        };

        return new Google(
            new Variables(),
            $this->createStub(Arrays::class),
            $attributeHelper,
            $this->createStub(Custom::class),
            $config,
            $feedFile,
            new Row(),
            $imageSize,
            $superAttributes,
            $storeHelper,
            $logging
        );
    }

    /**
     * Exports the product with its variants in a full export.
     *
     * @param Google $integration
     * @param array<string, mixed> $productData
     * @param list<array<string, mixed>> $children
     *
     * @return void
     * @throws Exception
     */
    private function export(Google $integration, array $productData, array $children = []): void
    {
        $attributes = [];

        foreach (array_keys(self::ATTRIBUTES) as $index => $field) {
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getId')->willReturn((string)($index + 1));
            $attribute->method('getAttributeCode')->willReturn($field);
            $attribute->method('getEavAttributeId')->willReturn($index + 1);
            $attribute->method('isProduct')->willReturn(true);
            $attribute->method('isVariant')->willReturn(true);
            $attributes[] = $attribute;
        }

        $collection = $this->createStub(Collection::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator($attributes));

        $integration->startStore('full', 1, [], $collection);
        $integration->exportProductData('full', 1, $productData, [], [], [], [], [], [], $children, [], []);

        foreach ($children as $child) {
            $integration->exportChildData('full', 1, $child, [], [], [], [], []);
        }

        $integration->finishStore('full', 1, []);
    }

    /**
     * Variants are items of the group of their configurable product, with their own price, stock and numbers.
     *
     * @return void
     * @throws Exception
     */
    public function testWritesVariants(): void
    {
        $this->export($this->createIntegration(), self::PARENT, [self::VARIANT]);

        $this->assertCount(1, $this->rows);
        $row = $this->rows[ 0 ];

        $this->assertSame('MH01-XS-Black', $row[ 'id' ]);
        $this->assertSame('MH01', $row[ 'item_group_id' ]);
        $this->assertSame('Black', $row[ 'color' ]);
        $this->assertArrayNotHasKey('capacity', $row, 'Google has no such field');
        $this->assertSame('https://shop.test/hoodie.html#93=49&144=167', $row[ 'link' ]);
        $this->assertSame('https://shop.test/media/mh01.jpg', $row[ 'image_link' ]);
        $this->assertSame('54.00 EUR', $row[ 'price' ]);
        $this->assertSame('out_of_stock', $row[ 'availability' ]);
        $this->assertSame('Luma', $row[ 'brand' ]);
        $this->assertSame('1 kg', $row[ 'shipping_weight' ]);
        $this->assertArrayNotHasKey('additional_image_link', $row, 'the images of the parent show other variants');
        $this->assertArrayNotHasKey('mpn', $row, 'the number of the parent is not the one of the variant');
        $this->assertSame('no', $row[ 'identifier_exists' ]);
        $this->assertSame([], $this->warnings);
    }

    /**
     * Products without brand have the brand of the settings; small images are logged, the product stays in the feed.
     *
     * @return void
     * @throws Exception
     */
    public function testLogsSmallImages(): void
    {
        $product = ['type_id' => 'simple', 'sku' => 'MH02', 'manufacturer' => null] + self::PARENT;

        $this->export($this->createIntegration(true), $product);

        $this->assertCount(1, $this->rows);
        $this->assertSame('Own Brand', $this->rows[ 0 ][ 'brand' ]);
        $this->assertCount(1, $this->warnings);
        $this->assertStringContainsString('1 product(s) have a smaller one: MH02', $this->warnings[ 0 ]);
    }
}
