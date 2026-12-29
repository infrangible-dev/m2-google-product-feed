<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\GoogleProductFeed\Test\Unit\Model\Google;

use Exception;
use Infrangible\Core\Helper\Stores;
use Infrangible\GoogleProductFeed\Model\Google\FeedFile;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\File\WriteInterface as FileWriteInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;

/**
 * Tests the XML of the Google feed.
 */
class FeedFileTest extends TestCase
{
    /** @var string the written feed */
    private string $content = '';

    /**
     * Creates the feed file, which writes into the content of the test.
     *
     * @return FeedFile
     */
    private function createFeedFile(): FeedFile
    {
        $stream = $this->createStub(FileWriteInterface::class);
        $stream->method('write')->willReturnCallback(
            function (string $data): int {
                $this->content .= $data;

                return strlen($data);
            }
        );

        $write = $this->createStub(WriteInterface::class);
        $write->method('openFile')->willReturn($stream);

        $read = $this->createStub(ReadInterface::class);
        $read->method('isFile')->willReturn(true);
        $read->method('readFile')->willReturnCallback(fn(): string => $this->content);

        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($write);
        $filesystem->method('getDirectoryRead')->willReturn($read);

        $store = $this->createStub(Store::class);
        $store->method('getFrontendName')->willReturn('Bags & More');
        $store->method('getBaseUrl')->willReturn('https://shop.test/');

        $storeHelper = $this->createStub(Stores::class);
        $storeHelper->method('getStore')->willReturn($store);

        return new FeedFile($filesystem, $storeHelper);
    }

    /**
     * The feed is valid XML with the namespace of Google; special characters and line breaks survive writing and
     * reading, which the delta export needs.
     *
     * @throws Exception
     */
    public function testWritesAndReadsXml(): void
    {
        $rows = [
            'A&B' => [
                'id'                    => 'A&B',
                'title'                 => 'Bag <b>29"</b> für Frau\'n',
                'description'           => "First line.\n\nSecond line.",
                'additional_image_link' => ['https://shop.test/1.jpg', 'https://shop.test/2.jpg']
            ],
            'C'   => ['id' => 'C', 'title' => 'Hoodie', 'additional_image_link' => ['https://shop.test/3.jpg']]
        ];

        $feedFile = $this->createFeedFile();
        $feedFile->writeRows('default', $rows);

        $this->assertSame($rows, $feedFile->readRows('default'));

        $xml = simplexml_load_string($this->content);

        $this->assertNotFalse($xml);
        $this->assertSame('Bags & More', (string)$xml->channel->title);
        $this->assertCount(2, $xml->channel->item);

        $item = $xml->channel->item[ 0 ]?->children('http://base.google.com/ns/1.0');

        $this->assertNotNull($item);
        $this->assertSame("First line.\n\nSecond line.", (string)$item->description);
        $this->assertCount(2, $item->additional_image_link);
    }

    /**
     * Characters that XML does not allow are removed, so that one product cannot break the feed.
     *
     * @throws Exception
     */
    public function testRemovesInvalidCharacters(): void
    {
        $feedFile = $this->createFeedFile();
        $feedFile->writeRows('default', ['A' => ['id' => 'A', 'title' => "Bag\x0B\x00 red\xFF"]]);

        $this->assertNotFalse(simplexml_load_string($this->content));
        $this->assertStringContainsString('<g:title>Bag red', $this->content);
    }
}
