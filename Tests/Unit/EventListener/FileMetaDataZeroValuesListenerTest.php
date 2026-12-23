<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\EventListener;

use DavidKohr\AiImageTransparency\EventListener\FileMetaDataZeroValuesListener;
use DavidKohr\AiImageTransparency\Resource\ExtractedZeroValues;
use DavidKohr\AiImageTransparency\Service\MetaDataPageCacheFlusher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataCreatedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataUpdatedEvent;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;

final class FileMetaDataZeroValuesListenerTest extends TestCase
{
    private ExtractedZeroValues $zeroValues;
    private MetaDataRepository&MockObject $repository;
    private CacheManager&MockObject $cacheManager;
    private FileMetaDataZeroValuesListener $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zeroValues = new ExtractedZeroValues();
        $this->repository = $this->createMock(MetaDataRepository::class);
        $this->cacheManager = $this->createMock(CacheManager::class);
        $this->subject = new FileMetaDataZeroValuesListener(
            $this->zeroValues,
            $this->repository,
            new MetaDataPageCacheFlusher($this->cacheManager)
        );
    }

    #[Test]
    public function replacedAiImageGetsTheZeroValuesOfTheNewFile(): void
    {
        $record = ['uid' => 7, 'ai_status' => 2, 'ai_has_c2pa' => 1, 'ai_tool' => 'ChatGPT', 'ai_confidence' => 0];
        $this->zeroValues->remember(3, ['ai_status' => 0, 'ai_has_c2pa' => 0, 'ai_tool' => '', 'ai_confidence' => 0]);

        $this->repository->expects(self::once())->method('update')
            ->with(3, ['ai_status' => 0, 'ai_has_c2pa' => 0, 'ai_tool' => ''], $record)
            ->willReturn(['uid' => 7] + $record);
        $this->cacheManager->expects(self::once())->method('flushCachesInGroupByTags')
            ->with('pages', ['sys_file_metadata_7']);

        $this->subject->afterUpdated(new AfterFileMetaDataUpdatedEvent(3, 7, $record));
    }

    #[Test]
    public function newRecordReceivesTheUpdatedRecord(): void
    {
        $record = ['uid' => 7, 'file' => 3];
        $this->zeroValues->remember(3, ['ai_status' => 0]);
        $this->repository->expects(self::once())->method('update')
            ->with(3, ['ai_status' => 0], $record)
            ->willReturn(['uid' => 7, 'ai_status' => 0]);
        $event = new AfterFileMetaDataCreatedEvent(3, 7, $record);

        $this->subject->afterCreated($event);

        self::assertSame(['uid' => 7, 'ai_status' => 0], $event->getRecord());
    }

    #[Test]
    public function nothingIsWrittenWithoutRememberedValues(): void
    {
        $this->repository->expects(self::never())->method('update');

        $this->subject->afterUpdated(new AfterFileMetaDataUpdatedEvent(3, 7, ['uid' => 7, 'ai_status' => 2]));
    }

    #[Test]
    public function nothingIsWrittenWhenTheRecordAlreadyHoldsTheValues(): void
    {
        $this->zeroValues->remember(3, ['ai_status' => 0, 'ai_tool' => '']);
        $this->repository->expects(self::never())->method('update');

        $this->subject->afterUpdated(new AfterFileMetaDataUpdatedEvent(3, 7, ['uid' => 7, 'ai_status' => 0, 'ai_tool' => '']));
    }

    #[Test]
    public function valuesAreAppliedOnlyOnce(): void
    {
        $record = ['uid' => 7, 'ai_status' => 2];
        $this->zeroValues->remember(3, ['ai_status' => 0]);
        $this->repository->expects(self::once())->method('update')->willReturn(['uid' => 7, 'ai_status' => 0]);

        $this->subject->afterUpdated(new AfterFileMetaDataUpdatedEvent(3, 7, $record));
        $this->subject->afterUpdated(new AfterFileMetaDataUpdatedEvent(3, 7, $record));
    }
}
