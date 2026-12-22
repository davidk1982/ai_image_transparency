<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Service;

use DavidKohr\AiImageTransparency\Service\MetaDataPageCacheFlusher;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\ConnectionLost;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;

final class MetaDataPageCacheFlusherTest extends TestCase
{
    #[Test]
    public function flushFlushesTheMetadataTagsInThePagesGroup(): void
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->expects(self::once())->method('flushCachesInGroupByTags')
            ->with('pages', ['sys_file_metadata_12', 'sys_file_metadata_7']);

        (new MetaDataPageCacheFlusher($cacheManager))->flush([12, 0, 7, 12, -3]);
    }

    #[Test]
    public function flushDoesNothingWithoutValidUids(): void
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->expects(self::never())->method('flushCachesInGroupByTags');

        (new MetaDataPageCacheFlusher($cacheManager))->flush([0, -1]);
    }

    #[Test]
    public function flushIgnoresAMissingPagesCacheGroup(): void
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('flushCachesInGroupByTags')->willThrowException(new NoSuchCacheGroupException('none', 1));

        (new MetaDataPageCacheFlusher($cacheManager))->flush([5]);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function flushRetriesOnceAfterALostConnection(): void
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->expects(self::exactly(2))->method('flushCachesInGroupByTags')
            ->with('pages', ['sys_file_metadata_5'])
            ->willReturnOnConsecutiveCalls(
                self::throwException($this->createConnectionLost()),
                null
            );

        (new MetaDataPageCacheFlusher($cacheManager))->flush([5]);
    }

    #[Test]
    public function flushRethrowsWhenTheConnectionIsLostAgain(): void
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->expects(self::exactly(2))->method('flushCachesInGroupByTags')
            ->willThrowException($this->createConnectionLost());

        $this->expectException(ConnectionLost::class);

        (new MetaDataPageCacheFlusher($cacheManager))->flush([5]);
    }

    private function createConnectionLost(): ConnectionLost
    {
        return new ConnectionLost(new class ('MySQL server has gone away', null, 2006) extends AbstractException {}, null);
    }
}
