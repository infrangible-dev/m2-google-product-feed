<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Traits;

use Infrangible\CatalogProductFeed\Model\Attribute;

/**
 * The admin pages of the feed attributes of the Google feed.
 */
trait GoogleAttribute
{
    /**
     * Returns the module that the admin pages belong to.
     *
     * @return string
     */
    protected function getModuleKey(): string
    {
        return 'Infrangible_GoogleProductFeed';
    }

    /**
     * Returns the route of the admin pages.
     *
     * @return string
     */
    protected function getResourceKey(): string
    {
        return 'infrangible_googleproductfeed';
    }

    /**
     * Returns the menu entry of the admin pages.
     *
     * @return string
     */
    protected function getMenuKey(): string
    {
        return 'infrangible_googleproductfeed_google_attribute';
    }

    /**
     * Returns the title of the admin pages.
     *
     * @return string
     */
    protected function getTitle(): string
    {
        return __('Google Product Feed > Feed Attributes')->render();
    }

    /**
     * The feed attributes belong to the product feed module.
     *
     * @return string
     */
    protected function getModelClass(): string
    {
        return Attribute::class;
    }

    /**
     * Returns the resource model of the feed attributes of the product feed module.
     *
     * @return string
     */
    protected function getModelResourceClass(): string
    {
        return \Infrangible\CatalogProductFeed\Model\ResourceModel\Attribute::class;
    }
}
