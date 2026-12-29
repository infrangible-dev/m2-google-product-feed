<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Model\Google;

use Infrangible\Core\Helper\Stores;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;

/**
 * The Google feed of a store view in pub/media/google_product_feed, as RSS 2.0 with one product per line.
 */
class FeedFile extends \Infrangible\CatalogProductFeed\Model\FeedFile
{
    /** The characters that XML does not allow. */
    private const INVALID_CHARACTERS =
        '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    /**
     * @param Filesystem $filesystem
     * @param Stores $storeHelper
     */
    public function __construct(Filesystem $filesystem, protected Stores $storeHelper)
    {
        parent::__construct($filesystem);
    }

    /**
     * Returns the directory of the feeds in pub/media and of the indexes in var.
     *
     * @return string
     */
    protected function getDirectory(): string
    {
        return 'google_product_feed';
    }

    /**
     * Returns the extension of the feed files.
     *
     * @return string
     */
    protected function getExtension(): string
    {
        return 'xml';
    }

    /**
     * Returns the field of the rows with their ID.
     *
     * @return string
     */
    protected function getIdField(): string
    {
        return 'id';
    }

    /**
     * Returns the start of the feed with the name and the address of the store view.
     *
     * @param string $storeCode
     *
     * @return string
     * @throws NoSuchEntityException
     */
    protected function getHeader(string $storeCode): string
    {
        $store = $this->storeHelper->getStore($storeCode);
        $name = $this->escape($store->getFrontendName());

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
            "<rss xmlns:g=\"http://base.google.com/ns/1.0\" version=\"2.0\">\n<channel>\n" .
            sprintf(
                "<title>%s</title>\n<link>%s</link>\n<description>%s</description>\n",
                $name,
                $this->escape($store->getBaseUrl()),
                $name
            );
    }

    /**
     * Returns the end of the feed.
     *
     * @return string
     */
    protected function getFooter(): string
    {
        return "</channel>\n</rss>\n";
    }

    /**
     * Returns the row as item; fields with several values are repeated.
     *
     * @param array $row
     * @phpstan-param array<string, mixed> $row
     *
     * @return string
     */
    protected function encode(array $row): string
    {
        $elements = '';

        foreach ($row as $field => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if (is_scalar($item)) {
                    $elements .= sprintf('<g:%s>%s</g:%s>', $field, $this->escape((string)$item), $field);
                }
            }
        }

        return sprintf('<item>%s</item>', $elements);
    }

    /**
     * Returns the row of the item, null if the line has no item.
     *
     * @param string $line
     *
     * @return array|null
     * @phpstan-return array<string, mixed>|null
     */
    protected function decode(string $line): ?array
    {
        if (preg_match_all('#<g:([a-z_0-9]+)>([^<]*)</g:\1>#', $line, $matches, PREG_SET_ORDER) < 1) {
            return null;
        }

        $row = [];

        foreach ($matches as [, $field, $text]) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- the counterpart of the escaping below
            $value = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');

            if (in_array($field, Row::LIST_FIELDS, true)) {
                $values = $row[ $field ] ?? [];
                $row[ $field ] = is_array($values) ? [...$values, $value] : [$value];
            } else {
                $row[ $field ] = $value;
            }
        }

        return $row;
    }

    /**
     * Escapes the text for XML; line breaks are written as entities, since every product is one line.
     *
     * @param string $text
     *
     * @return string
     */
    private function escape(string $text): string
    {
        // replaces invalid UTF-8, then removes the control characters that XML does not allow
        $text = mb_scrub($text, 'UTF-8');
        $text = preg_replace(self::INVALID_CHARACTERS, '', $text) ?? '';

        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- escapes for XML, not for HTML
        return str_replace(["\r", "\n"], ['', '&#10;'], htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }
}
