<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Setup\Patch\Data;

use Infrangible\CatalogProductFeed\Setup\FeedAttributes;
use Infrangible\GoogleProductFeed\Model\Integration\Google;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Adds the feed attributes of the Google feed from the product attributes that the shop has and the custom fields.
 */
class GoogleAttributes implements DataPatchInterface
{
    /** The sources by field of Google. */
    private const ATTRIBUTES = [
        'id'                    => ['eav' => 'sku'],
        'title'                 => ['eav' => 'name', 'strip_tags' => true],
        'description'           => ['eav' => 'description', 'strip_tags' => true],
        'link'                  => ['custom' => 'product_url'],
        'image_link'            => ['custom' => 'image_url'],
        'additional_image_link' => ['custom' => 'additional_image_urls'],
        'availability'          => ['custom' => 'availability'],
        'price'                 => ['custom' => 'google_price'],
        'sale_price'            => ['custom' => 'google_sale_price'],
        'brand'                 => ['eav' => 'manufacturer', 'variant' => false],
        'condition'             => ['fixed' => 'new'],
        'product_type'          => ['custom' => 'category_path', 'variant' => false],
        'color'                 => ['eav' => 'color'],
        'size'                  => ['eav' => 'size'],
        'gender'                => ['eav' => 'gender'],
        'material'              => ['eav' => 'material'],
        'pattern'               => ['eav' => 'pattern'],
        'shipping_weight'       => ['eav' => 'weight']
    ];

    /**
     * @param FeedAttributes $feedAttributes
     */
    public function __construct(protected FeedAttributes $feedAttributes)
    {
    }

    /**
     * Adds the feed attributes, unless the Google feed has feed attributes already.
     *
     * @return static
     */
    public function apply(): static
    {
        $this->feedAttributes->add(Google::NAME, self::ATTRIBUTES);

        return $this;
    }

    /**
     * Returns the patches that have to run before: none.
     *
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * Returns the former names of the patch: none.
     *
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
