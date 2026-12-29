<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model\Google;

/**
 * Builds a row of the Google feed from the values of a product by the product data specification of the Google Merchant
 * Center: too long texts are cut, empty and invalid optional values left out.
 */
class Row
{
    public const REQUIRED_FIELDS = ['id', 'title', 'description', 'link', 'image_link', 'availability', 'price'];

    /** The fields that may have several values. */
    public const LIST_FIELDS = ['additional_image_link'];

    private const MAX_IMAGES = 10;

    private const MAX_ID_LENGTH = 50;

    private const MAX_LENGTHS = [
        'title'        => 150,
        'description'  => 5000,
        'brand'        => 70,
        'mpn'          => 70,
        'product_type' => 750,
        'color'        => 100,
        'size'         => 100,
        'material'     => 200,
        'pattern'      => 100
    ];

    private const ALLOWED_VALUES = [
        'availability'      => ['in_stock', 'out_of_stock', 'preorder', 'backorder'],
        'condition'         => ['new', 'refurbished', 'used'],
        'gender'            => ['male', 'female', 'unisex'],
        'age_group'         => ['newborn', 'infant', 'toddler', 'kids', 'adult'],
        'identifier_exists' => ['yes', 'no']
    ];

    /** The usual names of the genders in English and German shops. */
    private const GENDERS = [
        'male'   => ['men', 'man', 'boys', 'boy', 'herren', 'männer', 'jungen', 'männlich'],
        'female' => ['women', 'woman', 'girls', 'girl', 'damen', 'frauen', 'mädchen', 'weiblich']
    ];

    /** The names of the fields of Google; other names would make the XML of the whole feed invalid. */
    public const FIELD_PATTERN = '/^[a-z][a-z0-9_]*$/D';

    /** Brands that are no brands; Google wants the field empty then. */
    private const NO_BRANDS = ['n/a', 'none', 'no brand', 'generic', 'does not exist'];

    /**
     * Builds the row, and lists the required fields that it misses.
     *
     * @param array $values
     * @phpstan-param array<string, mixed> $values
     *
     * @return array
     * @phpstan-return array{row: array<string, mixed>, missing: string[]}
     */
    public function build(array $values): array
    {
        $row = [];

        foreach ($values as $field => $value) {
            if (preg_match(self::FIELD_PATTERN, $field) !== 1) {
                continue;
            }

            $normalizedValue = in_array($field, self::LIST_FIELDS, true) ? $this->normalizeList($value) :
                $this->normalize($field, $this->text($value));

            if ($normalizedValue !== '' && $normalizedValue !== []) {
                $row[ $field ] = $normalizedValue;
            }
        }

        if (! isset($row[ 'description' ]) && isset($row[ 'title' ])) {
            $row[ 'description' ] = $row[ 'title' ];
        }

        $row = $this->validatePrices($row);
        $row = $this->validateIdentifiers($row);
        $row = $this->addWeightUnit($row);

        if (($row[ 'item_group_id' ] ?? null) === ($row[ 'id' ] ?? null)) {
            unset($row[ 'item_group_id' ]);
        }

        return [
            'row'     => $row,
            'missing' => array_values(
                array_filter(
                    self::REQUIRED_FIELDS,
                    static fn(string $field): bool => ! array_key_exists($field, $row)
                )
            )
        ];
    }

    /**
     * Returns the value of the field in the format of Google, empty if it is invalid.
     *
     * @param string $field
     * @param string $text
     *
     * @return string
     */
    private function normalize(string $field, string $text): string
    {
        if ($text === '') {
            return '';
        }

        if ($field === 'id' || $field === 'item_group_id') {
            return $this->shortenId($text);
        }

        if ($field === 'gender') {
            $text = $this->getGender($text);
        }

        if ($field === 'color' || $field === 'material') {
            // several colors and materials are separated by a slash, the main one first
            $text = implode('/', array_slice(preg_split('#\s*[,/]\s*#', $text) ?: [], 0, 3));
        }

        if (array_key_exists($field, self::ALLOWED_VALUES)) {
            $text = strtolower($text);

            return in_array($text, self::ALLOWED_VALUES[ $field ], true) ? $text : '';
        }

        if ($field === 'brand' && in_array(strtolower($text), self::NO_BRANDS, true)) {
            return '';
        }

        $maxLength = self::MAX_LENGTHS[ $field ] ?? null;

        return $maxLength !== null ? $this->cut($text, $maxLength) : $text;
    }

    /**
     * Returns the values of a field with several values.
     *
     * @param mixed $value
     *
     * @return list<string>
     */
    private function normalizeList(mixed $value): array
    {
        $list = array_filter(
            array_map($this->text(...), is_array($value) ? $value : [$value]),
            static fn(string $item): bool => $item !== ''
        );

        return array_slice(array_values(array_unique($list)), 0, self::MAX_IMAGES);
    }

    /**
     * Returns the text of the value; attributes with options have an ID and a value.
     *
     * @param mixed $value
     *
     * @return string
     */
    private function text(mixed $value): string
    {
        if (is_array($value)) {
            if (array_key_exists('value', $value)) {
                return $this->text($value[ 'value' ]);
            }

            return implode(
                ', ',
                array_filter(array_map($this->text(...), $value), static fn(string $item): bool => $item !== '')
            );
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_scalar($value)) {
            // also removes non-breaking spaces, which trim() keeps
            return preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string)$value) ?? trim((string)$value);
        }

        return '';
    }

    /**
     * Cuts the text at the last word that fits.
     *
     * @param string $text
     * @param int $maxLength
     *
     * @return string
     */
    private function cut(string $text, int $maxLength): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        $cut = mb_substr($text, 0, $maxLength);

        // the next character tells whether the cut is at the end of a word
        if (preg_match('/^\s/u', mb_substr($text, $maxLength, 1)) !== 1) {
            $cut = preg_replace('/\s+\S*$/u', '', $cut) ?? $cut;
        }

        return rtrim($cut);
    }

    /**
     * Shortens IDs that are too long for Google; the checksum keeps them unique, also in the next exports.
     *
     * @param string $itemId
     *
     * @return string
     */
    private function shortenId(string $itemId): string
    {
        if (mb_strlen($itemId) <= self::MAX_ID_LENGTH) {
            return $itemId;
        }

        return sprintf('%s-%s', mb_substr($itemId, 0, self::MAX_ID_LENGTH - 9), hash('crc32b', $itemId));
    }

    /**
     * Returns the gender for Google; products for several genders are unisex.
     *
     * @param string $text
     *
     * @return string
     */
    private function getGender(string $text): string
    {
        $genders = [];

        foreach (preg_split('#\s*[,/]\s*#', mb_strtolower($text)) ?: [] as $name) {
            foreach (self::GENDERS as $gender => $names) {
                if (in_array($name, $names, true)) {
                    $name = $gender;
                }
            }

            $genders[ $name ] = true;
        }

        return count($genders) === 1 ? (string)array_key_first($genders) : 'unisex';
    }

    /**
     * Removes invalid prices, and sale prices that are not below the price.
     *
     * @param array $row
     * @phpstan-param array<string, mixed> $row
     *
     * @return array
     * @phpstan-return array<string, mixed>
     */
    private function validatePrices(array $row): array
    {
        $price = $this->parsePrice($row[ 'price' ] ?? null);
        $salePrice = $this->parsePrice($row[ 'sale_price' ] ?? null);

        if ($price === null) {
            unset($row[ 'price' ]);
        }

        if ($price === null || $salePrice === null || $salePrice[ 1 ] !== $price[ 1 ] ||
            $salePrice[ 0 ] >= $price[ 0 ]) {
            unset($row[ 'sale_price' ], $row[ 'sale_price_effective_date' ]);
        }

        return $row;
    }

    /**
     * Returns the amount and the currency of a price above zero.
     *
     * @param mixed $value
     *
     * @return array{float, string}|null
     */
    private function parsePrice(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^(\d+(?:\.\d+)?) ([A-Z]{3})$/', $value, $matches) !== 1 ||
            (float)$matches[ 1 ] <= 0) {
            return null;
        }

        return [(float)$matches[ 1 ], $matches[ 2 ]];
    }

    /**
     * Removes invalid GTINs, and tells Google if the product has no identifiers: neither a GTIN nor brand and MPN.
     *
     * @param array $row
     * @phpstan-param array<string, mixed> $row
     *
     * @return array
     * @phpstan-return array<string, mixed>
     */
    private function validateIdentifiers(array $row): array
    {
        $gtin = $row[ 'gtin' ] ?? null;

        if (is_string($gtin)) {
            $gtin = preg_replace('/[\s-]+/', '', $gtin) ?? $gtin;

            if ($this->isGtin($gtin)) {
                $row[ 'gtin' ] = $gtin;
            } else {
                unset($row[ 'gtin' ]);
            }
        }

        if (isset($row[ 'gtin' ]) || isset($row[ 'brand' ], $row[ 'mpn' ])) {
            unset($row[ 'identifier_exists' ]);
        } else {
            $row[ 'identifier_exists' ] = 'no';
        }

        return $row;
    }

    /**
     * Checks the GTIN: its length, its check digit, and that it is no number for internal use or for coupons.
     *
     * @param string $gtin
     *
     * @return bool
     */
    private function isGtin(string $gtin): bool
    {
        // GTIN-8, GTIN-12 (UPC), GTIN-13 (EAN) or GTIN-14
        if (preg_match('/^(\d{8}|\d{12,14})$/', $gtin) !== 1) {
            return false;
        }

        // the prefixes for internal use and coupons, which Google rejects
        $prefix = substr(str_pad($gtin, 14, '0', STR_PAD_LEFT), 1, 2);

        if (strlen($gtin) > 8 && preg_match('/^(02|04|2|98|99)/', $prefix) === 1) {
            return false;
        }

        $digits = array_map('intval', str_split(strrev($gtin)));
        $sum = 0;

        foreach (array_slice($digits, 1) as $index => $digit) {
            $sum += $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return $sum > 0 && (10 - $sum % 10) % 10 === $digits[ 0 ];
    }

    /**
     * Adds the unit to the shipping weight, and removes the field with the unit.
     *
     * @param array $row
     * @phpstan-param array<string, mixed> $row
     *
     * @return array
     * @phpstan-return array<string, mixed>
     */
    private function addWeightUnit(array $row): array
    {
        $weight = $row[ 'shipping_weight' ] ?? null;
        $unit = $row[ 'weight_unit' ] ?? null;

        if (is_numeric($weight) && (float)$weight > 0 && is_string($unit)) {
            $row[ 'shipping_weight' ] = sprintf('%s %s', round((float)$weight, 4), $unit);
        } elseif (! is_string($weight) || preg_match('/^\d+(\.\d+)? (lb|oz|g|kg)$/', $weight) !== 1) {
            unset($row[ 'shipping_weight' ]);
        }

        unset($row[ 'weight_unit' ]);

        return $row;
    }
}
