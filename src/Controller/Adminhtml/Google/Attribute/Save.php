<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Controller\Adminhtml\Google\Attribute;

use Infrangible\GoogleProductFeed\Model\Google\Row;
use Infrangible\GoogleProductFeed\Model\Integration\Google;
use Infrangible\GoogleProductFeed\Traits\GoogleAttribute;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;

/**
 * Saves a feed attribute of the Google feed.
 */
class Save extends \Infrangible\CatalogProductFeed\Controller\Backend\ProductFeed\Attribute\Save
{
    use GoogleAttribute;

    /**
     * Assigns the feed attribute to the Google feed, if its code can be a field of the feed.
     *
     * @param AbstractModel $object
     *
     * @return void
     * @throws LocalizedException
     */
    protected function beforeSave(AbstractModel $object): void
    {
        parent::beforeSave($object);

        $attributeCode = $object->getData('attribute_code');

        if (! is_string($attributeCode) || preg_match(Row::FIELD_PATTERN, $attributeCode) !== 1) {
            throw new LocalizedException(
                __('The feed attribute code may only contain lowercase letters, numbers and underscores.')
            );
        }

        $object->setData('integration', Google::NAME);
    }
}
