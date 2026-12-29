<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Controller\Adminhtml\Google\Attribute;

use Infrangible\GoogleProductFeed\Traits\GoogleAttribute;

/**
 * Deletes a feed attribute of the Google feed.
 */
class Delete extends \Infrangible\CatalogProductFeed\Controller\Backend\ProductFeed\Attribute\Delete
{
    use GoogleAttribute;
}
