<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Test\Unit\Model\Google;

use Infrangible\GoogleProductFeed\Model\Google\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests building the rows of the Google feed.
 */
class RowTest extends TestCase
{
    private const VALUES = [
        'id'           => '24-MB01',
        'title'        => 'Joust Duffle Bag',
        'description'  => 'The sporty Joust Duffle Bag.',
        'link'         => 'https://shop.test/joust-duffle-bag.html',
        'image_link'   => 'https://shop.test/media/mb01.jpg',
        'availability' => 'in_stock',
        'price'        => '40.46 EUR'
    ];

    /**
     * Builds a row of a valid product with the values.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function build(array $values = []): array
    {
        return (new Row())->build(array_merge(self::VALUES, $values))[ 'row' ];
    }

    /**
     * A product without brand and numbers is valid, Google is told that it has no identifiers.
     */
    public function testBuildsAValidRow(): void
    {
        $result = (new Row())->build(self::VALUES);

        $this->assertSame([], $result[ 'missing' ]);
        $this->assertSame(self::VALUES + ['identifier_exists' => 'no'], $result[ 'row' ]);
    }

    /**
     * Fields that are no valid XML names are left out, since they would make the whole feed invalid.
     */
    public function testLeavesOutInvalidFieldNames(): void
    {
        $row = $this->build(['bad code' => 'a', 'Color' => 'b', '1st' => 'c', 'a>b' => 'd', 'custom_label_0' => 'e']);

        $this->assertSame([...array_keys(self::VALUES), 'custom_label_0', 'identifier_exists'], array_keys($row));
    }

    /**
     * Required fields without a valid value are missing; the title is the description if there is none.
     */
    public function testListsMissingFields(): void
    {
        $result = (new Row())->build(
            [
                'id'           => '24-MB01',
                'title'        => 'Bag',
                'description'  => ' ',
                'availability' => 'soon',
                'price'        => '0.00 EUR'
            ]
        );

        $this->assertSame(['link', 'image_link', 'availability', 'price'], $result[ 'missing' ]);
        $this->assertSame('Bag', $result[ 'row' ][ 'description' ]);
    }

    /**
     * Returns numbers with their value in the feed, null for invalid numbers.
     *
     * @return array<string, array{string, string|null}>
     */
    public static function getGtins(): array
    {
        return [
            'EAN'                  => ['4006381333931', '4006381333931'],
            'EAN with spaces'      => ['4 006381-333931', '4006381333931'],
            'UPC'                  => ['036000291452', '036000291452'],
            'GTIN-8'               => ['96385074', '96385074'],
            'wrong check digit'    => ['4006381333932', null],
            'internal number'      => ['2012345678900', null],
            'only zeros'           => ['0000000000000', null],
            'no number'            => ['24-MB01', null]
        ];
    }

    /**
     * Invalid GTINs are left out, since Google rejects the product otherwise.
     *
     * @param string $gtin
     * @param string|null $expected
     *
     * @dataProvider getGtins
     */
    #[DataProvider('getGtins')]
    public function testValidatesGtins(string $gtin, ?string $expected): void
    {
        $row = $this->build(['gtin' => $gtin]);

        $this->assertSame($expected, $row[ 'gtin' ] ?? null);
        $this->assertSame($expected === null ? 'no' : null, $row[ 'identifier_exists' ] ?? null);
    }

    /**
     * Brand and MPN together are identifiers, a brand alone is not; names for no brand are left out.
     */
    public function testIdentifiesProductsByBrandAndMpn(): void
    {
        $brand = ['id' => '5', 'value' => 'Luma'];

        $this->assertArrayNotHasKey('identifier_exists', $this->build(['brand' => $brand, 'mpn' => 'MB01']));
        $this->assertSame('no', $this->build(['brand' => $brand])[ 'identifier_exists' ]);
        $this->assertSame('Luma', $this->build(['brand' => $brand])[ 'brand' ]);
        $this->assertArrayNotHasKey('brand', $this->build(['brand' => 'No Brand']));
    }

    /**
     * Only sale prices below the price in the same currency are kept.
     */
    public function testValidatesSalePrices(): void
    {
        $this->assertSame('30.00 EUR', $this->build(['sale_price' => '30.00 EUR'])[ 'sale_price' ]);
        $this->assertArrayNotHasKey('sale_price', $this->build(['sale_price' => '40.46 EUR']));
        $this->assertArrayNotHasKey('sale_price', $this->build(['sale_price' => '30.00 USD']));
        $this->assertArrayNotHasKey('sale_price', $this->build(['sale_price' => '0.00 EUR']));
    }

    /**
     * Long texts end at the last word that fits.
     */
    public function testCutsLongTexts(): void
    {
        $this->assertSame(
            rtrim(str_repeat('Größe ', 25)),
            $this->build(['title' => str_repeat('Größe ', 40)])[ 'title' ]
        );
        $this->assertSame(str_repeat('a', 150), $this->build(['title' => str_repeat('a', 150)])[ 'title' ]);
        $this->assertSame(str_repeat('a', 150), $this->build(['title' => str_repeat('a', 200)])[ 'title' ]);
    }

    /**
     * Long IDs are shortened, but stay different and the same in every export.
     */
    public function testShortensLongIds(): void
    {
        $prefix = str_repeat('A', 55);
        $itemId = $this->build(['id' => $prefix . '1'])[ 'id' ];

        $this->assertIsString($itemId);
        $this->assertSame(50, strlen($itemId));
        $this->assertSame($itemId, $this->build(['id' => $prefix . '1'])[ 'id' ]);
        $this->assertNotSame($itemId, $this->build(['id' => $prefix . '2'])[ 'id' ]);
    }

    /**
     * Returns the values of shops with their value in the feed.
     *
     * @return array<string, array{string, mixed, string|null}>
     */
    public static function getAttributeValues(): array
    {
        return [
            'men'               => ['gender', ['id' => '80', 'value' => 'Men'], 'male'],
            'Damen'             => ['gender', 'Damen', 'female'],
            'several genders'   => ['gender', 'Men,Women', 'unisex'],
            'men and boys'      => ['gender', 'Men, Boys', 'male'],
            'unknown gender'    => ['gender', 'Dogs', null],
            'several colors'    => ['color', 'Black, White,Red, Blue', 'Black/White/Red'],
            'materials'         => ['material', ['Cotton', 'Nylon'], 'Cotton/Nylon'],
            'condition'         => ['condition', 'New', 'new'],
            'unknown condition' => ['condition', 'nearly new', null]
        ];
    }

    /**
     * Values of attributes are translated into the values that Google knows.
     *
     * @param string $field
     * @param mixed $value
     * @param string|null $expected
     *
     * @dataProvider getAttributeValues
     */
    #[DataProvider('getAttributeValues')]
    public function testTranslatesAttributeValues(string $field, mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, $this->build([$field => $value])[ $field ] ?? null);
    }

    /**
     * The shipping weight gets the unit of the store, weights of 0 are left out.
     */
    public function testAddsTheWeightUnit(): void
    {
        $row = $this->build(['shipping_weight' => '1.500000', 'weight_unit' => 'kg']);

        $this->assertSame('1.5 kg', $row[ 'shipping_weight' ]);
        $this->assertArrayNotHasKey('weight_unit', $row);
        $this->assertArrayNotHasKey(
            'shipping_weight',
            $this->build(['shipping_weight' => '0.0000', 'weight_unit' => 'kg'])
        );
        // rows of the delta export have the weight of the previous export
        $this->assertSame(
            '1.5 kg',
            $this->build(['shipping_weight' => '1.5 kg', 'weight_unit' => 'kg'])[ 'shipping_weight' ]
        );
    }

    /**
     * Google takes up to ten additional images.
     */
    public function testLimitsTheImages(): void
    {
        $images = array_map(static fn(int $number): string => "https://shop.test/$number.jpg", range(1, 12));

        $this->assertSame(
            array_slice($images, 0, 10),
            $this->build(['additional_image_link' => [...$images, '']])[ 'additional_image_link' ]
        );
    }

    /**
     * A product is no variant of itself.
     */
    public function testRemovesTheGroupOfTheProductItself(): void
    {
        $this->assertArrayNotHasKey('item_group_id', $this->build(['item_group_id' => '24-MB01']));
        $this->assertSame('MB', $this->build(['item_group_id' => 'MB'])[ 'item_group_id' ]);
    }
}
