<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\EventListener;

use DavidKohr\AiImageTransparency\Resource\ExtractedZeroValues;
use DavidKohr\AiImageTransparency\Service\MetaDataPageCacheFlusher;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataCreatedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataUpdatedEvent;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;

/**
 * Writes the AI values that are 0 or empty after the core FAL indexer saved a metadata record.
 */
final class FileMetaDataZeroValuesListener
{
    public function __construct(
        private readonly ExtractedZeroValues $zeroValues,
        private readonly MetaDataRepository $metaDataRepository,
        private readonly MetaDataPageCacheFlusher $pageCacheFlusher,
    ) {}

    /**
     * Applies the values after a metadata record was created.
     *
     * @param AfterFileMetaDataCreatedEvent $event
     */
    public function afterCreated(AfterFileMetaDataCreatedEvent $event): void
    {
        $record = $this->apply($event->getFileUid(), $event->getRecord());
        if ($record !== null) {
            $event->setRecord($record);
        }
    }

    /**
     * Applies the values after a metadata record was updated.
     *
     * @param AfterFileMetaDataUpdatedEvent $event
     */
    public function afterUpdated(AfterFileMetaDataUpdatedEvent $event): void
    {
        $this->apply($event->getFileUid(), $event->getRecord());
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>|null The updated record, null when nothing changed
     */
    private function apply(int $fileUid, array $record): ?array
    {
        $changes = [];
        foreach ($this->zeroValues->take($fileUid) as $field => $value) {
            if (!array_key_exists($field, $record) || (string)$record[$field] !== (string)$value) {
                $changes[$field] = $value;
            }
        }
        if ($changes === []) {
            return null;
        }

        $updated = $this->metaDataRepository->update($fileUid, $changes, $record);
        $this->pageCacheFlusher->flush([(int)($updated['uid'] ?? 0)]);

        return $updated;
    }
}
