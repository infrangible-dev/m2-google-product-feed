<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model;

use Infrangible\Core\Helper\Stores;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;

/**
 * Checks the size of product images: Google rejects images below 500 x 500 pixels from January 31, 2027.
 */
class ImageSize
{
    public const MIN_PIXELS = 500;

    /** @var array<string, bool> the results by path */
    private array $results = [];

    /**
     * @param Stores $storeHelper
     * @param Filesystem $filesystem
     */
    public function __construct(protected Stores $storeHelper, protected Filesystem $filesystem)
    {
    }

    /**
     * Checks whether the image is too small; images that are not files of the server are not checked.
     *
     * @param int $storeId
     * @param string $imageUrl
     *
     * @return bool
     * @throws NoSuchEntityException
     */
    public function isTooSmall(int $storeId, string $imageUrl): bool
    {
        $mediaUrl = rtrim(
            $this->storeHelper->getStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_MEDIA),
            '/'
        ) . '/';

        if (! str_starts_with($imageUrl, $mediaUrl)) {
            return false;
        }

        $path = substr($imageUrl, strlen($mediaUrl));

        if (! array_key_exists($path, $this->results)) {
            $this->results[ $path ] = $this->isFileTooSmall(
                $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath($path)
            );
        }

        return $this->results[ $path ];
    }

    /**
     * Checks whether the image file is too small.
     *
     * @param string $file
     *
     * @return bool
     */
    private function isFileTooSmall(string $file): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- only local files have a size without a download
        if (! is_file($file)) {
            return false;
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- reads only the header of the file
        $size = getimagesize($file);

        return $size !== false && ($size[ 0 ] < self::MIN_PIXELS || $size[ 1 ] < self::MIN_PIXELS);
    }
}
