<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model\Integration;

use Exception;
use FeWeDev\Base\Arrays;
use FeWeDev\Base\Variables;
use Infrangible\CatalogProductFeed\Helper\Custom;
use Infrangible\CatalogProductFeed\Helper\Data;
use Infrangible\CatalogProductFeed\Model\Integration\Rows;
use Infrangible\CatalogProductFeed\Model\ResourceModel\Attribute\Collection;
use Infrangible\CatalogProductFeed\Model\ResourceModel\SuperAttributes;
use Infrangible\Core\Helper\Attribute;
use Infrangible\Core\Helper\Stores;
use Infrangible\GoogleProductFeed\Model\Config;
use Infrangible\GoogleProductFeed\Model\Google\FeedFile;
use Infrangible\GoogleProductFeed\Model\Google\Row;
use Infrangible\GoogleProductFeed\Model\ImageSize;
use Psr\Log\LoggerInterface;

/**
 * Writes the product feed for the Google Merchant Center: one item per product that can be bought, the variants of
 * configurable products as items of a group.
 */
class Google extends Rows
{
    /** The name of the integration, the value of the column integration of its feed attributes. */
    public const NAME = 'google';

    /** The fields that variants do not take from their parent; its other images show other variants. */
    public const OWN_VARIANT_FIELDS = [
        'id',
        'price',
        'sale_price',
        'availability',
        'gtin',
        'mpn',
        'shipping_weight',
        'additional_image_link'
    ];

    /** The fields in which Google expects variants to differ, by the code of the product attribute. */
    public const VARIANT_FIELDS = ['color', 'size', 'material', 'pattern', 'gender', 'age_group'];

    private const MAX_LOGGED_IMAGES = 20;

    /** @var int */
    private int $storeId = 0;

    /** @var bool whether the export checks the sizes of the images */
    private bool $checkImages = false;

    /** @var string[] the IDs of the items whose image is too small */
    private array $smallImages = [];

    /**
     * @param Variables $variables
     * @param Arrays $arrays
     * @param Attribute $attributeHelper
     * @param Custom $productFeedCustomHelper
     * @param Config $config
     * @param FeedFile $feedFile
     * @param Row $row
     * @param ImageSize $imageSize
     * @param SuperAttributes $superAttributesResource
     * @param Stores $storeHelper
     * @param LoggerInterface $logging
     */
    public function __construct(
        Variables $variables,
        Arrays $arrays,
        Attribute $attributeHelper,
        Custom $productFeedCustomHelper,
        protected Config $config,
        FeedFile $feedFile,
        protected Row $row,
        protected ImageSize $imageSize,
        SuperAttributes $superAttributesResource,
        Stores $storeHelper,
        LoggerInterface $logging
    ) {
        parent::__construct(
            $variables,
            $arrays,
            $attributeHelper,
            $productFeedCustomHelper,
            $feedFile,
            $superAttributesResource,
            $storeHelper,
            $logging
        );
    }

    /**
     * Checks whether the store view has a Google feed.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->config->isEnabled($storeId);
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
        return $this->config->useForDelta($storeId);
    }

    /**
     * The full export follows the schedule of the settings.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function isScheduled(int $storeId): bool
    {
        return true;
    }

    /**
     * Returns the schedule of the full export.
     *
     * @param int $storeId
     *
     * @return string[]
     */
    public function getScheduleExpression(int $storeId): array
    {
        $schedule = $this->config->getSchedule();

        return $schedule !== '' ? [$schedule] : [];
    }

    /**
     * Starts the feed of the store view; the full export checks the sizes of the images.
     *
     * @param string $mode
     * @param int $storeId
     * @param int[] $productIds
     * @param Collection $attributeCollection
     *
     * @return void
     * @throws Exception
     */
    public function startStore(string $mode, int $storeId, array $productIds, Collection $attributeCollection): void
    {
        $this->storeId = $storeId;
        $this->checkImages = $mode !== Data::MODE_DELTA;
        $this->smallImages = [];

        parent::startStore($mode, $storeId, $productIds, $attributeCollection);
    }

    /**
     * Completes the feed of the store view, and logs the products whose image is too small for Google.
     *
     * @param string $mode
     * @param int $storeId
     * @param int[] $productIds
     *
     * @return void
     * @throws Exception
     */
    public function finishStore(string $mode, int $storeId, array $productIds): void
    {
        parent::finishStore($mode, $storeId, $productIds);

        if (count($this->smallImages) > 0) {
            $this->logging->warning(
                sprintf(
                    'Google needs images of at least %1$d x %1$d pixels, %2$d product(s) have a smaller one: %3$s%4$s',
                    ImageSize::MIN_PIXELS,
                    count($this->smallImages),
                    implode(', ', array_slice($this->smallImages, 0, self::MAX_LOGGED_IMAGES)),
                    count($this->smallImages) > self::MAX_LOGGED_IMAGES ? ', ...' : ''
                )
            );
        }
    }

    /**
     * Returns the name of the feed in the log.
     *
     * @return string
     */
    protected function getFeedName(): string
    {
        return 'Google';
    }

    /**
     * Returns the field with the ID of the row.
     *
     * @return string
     */
    protected function getIdField(): string
    {
        return 'id';
    }

    /**
     * Returns the field with the address of the product page.
     *
     * @return string
     */
    protected function getLinkField(): string
    {
        return 'link';
    }

    /**
     * Returns the fields that variants do not take from their parent.
     *
     * @return string[]
     */
    protected function getOwnVariantFields(): array
    {
        return self::OWN_VARIANT_FIELDS;
    }

    /**
     * Returns the fields that the integration computes for every row.
     *
     * @return string[]
     */
    protected function getComputedFields(): array
    {
        return ['item_group_id', 'identifier_exists'];
    }

    /**
     * Returns the values of the settings that all rows of the store view have.
     *
     * @param int $storeId
     *
     * @return array
     * @phpstan-return array<string, mixed>
     */
    protected function getStoreValues(int $storeId): array
    {
        return [
            'brand'       => $this->config->getDefaultBrand($storeId),
            'weight_unit' => $this->config->getWeightUnit($storeId)
        ];
    }

    /**
     * Returns the group of the variant and the values it differs in.
     *
     * @param string $parentId ID of the row of the parent
     * @param array $variantValues
     * @phpstan-param list<array{attribute_code: string, label: string, value: string}> $variantValues
     *
     * @return array
     * @phpstan-return array<string, mixed>
     */
    protected function getVariantFields(string $parentId, array $variantValues): array
    {
        return array_merge(
            array_intersect_key(
                array_column($variantValues, 'value', 'attribute_code'),
                array_flip(self::VARIANT_FIELDS)
            ),
            ['item_group_id' => $parentId]
        );
    }

    /**
     * Checks the values and returns the row, and the required fields that it misses.
     *
     * @param array $values
     * @phpstan-param array<string, mixed> $values
     *
     * @return array
     * @phpstan-return array{row: array<string, mixed>, missing: string[]}
     * @throws Exception
     */
    protected function buildRow(array $values): array
    {
        $result = $this->row->build($values);

        $imageLink = $result[ 'row' ][ 'image_link' ] ?? null;

        if ($this->checkImages && is_string($imageLink) && $this->imageSize->isTooSmall($this->storeId, $imageLink)) {
            $this->smallImages[] = $this->variables->stringValueOrDefault($result[ 'row' ][ 'id' ] ?? null);
        }

        return $result;
    }
}
