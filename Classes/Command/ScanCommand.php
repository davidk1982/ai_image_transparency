<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Command;

use DavidKohr\AiImageTransparency\Resource\AiMetadataExtractor;
use DavidKohr\AiImageTransparency\Service\MetaDataPageCacheFlusher;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Re-scans image files in FAL and updates their AI transparency metadata.
 *
 * The FAL indexer runs the extractor only for newly indexed files. This command
 * applies the same detection to already-indexed images (e.g. after installing
 * the extension), storage-wide. It reuses {@see AiMetadataExtractor}, so a manual
 * classification (ai_detection_source = "manual") is never overwritten.
 *
 * Registered as a schedulable console command (`ai:scan`) in Services.yaml.
 */
final class ScanCommand extends Command
{
    /**
     * Maximum number of error messages shown in the summary.
     */
    private const MAX_ERROR_SAMPLES = 15;

    /**
     * Number of updated metadata records after which the page cache is flushed during the scan.
     */
    private const PAGE_CACHE_FLUSH_BATCH_SIZE = 500;

    public function __construct(
        private readonly AiMetadataExtractor $extractor,
        private readonly ConnectionPool $connectionPool,
        private readonly MetaDataPageCacheFlusher $pageCacheFlusher
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Re-scan images in FAL and update AI transparency metadata.')
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Analyse only; do not write any metadata.'
            )
            ->addOption(
                'limit',
                null,
                InputOption::VALUE_REQUIRED,
                'Maximum number of images to process (0 = all).',
                '0'
            )
            ->setHelp(
                'Iterates image files on local, online storages, runs the AI metadata'
                . ' detection and updates sys_file_metadata. Existing manual'
                . ' classifications are never overwritten.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('AI Image Transparency – scan');

        $dryRun = (bool)$input->getOption('dry-run');
        $limit = max(0, (int)$input->getOption('limit'));
        if ($dryRun) {
            $io->note('Dry-run: no metadata will be written.');
        }

        $uids = $this->findImageFileUids($limit);
        if ($uids === []) {
            $io->success('No image files found to scan.');
            return Command::SUCCESS;
        }

        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        $metaDataRepository = GeneralUtility::makeInstance(MetaDataRepository::class);

        $scanned = 0;
        $updated = 0;
        $flagged = 0;
        $skipped = 0;
        $errors = 0;
        $errorSamples = [];
        $updatedMetaDataUids = [];

        $io->progressStart(count($uids));
        foreach ($uids as $uid) {
            $io->progressAdvance();

            // Resolution phase: orphaned/inaccessible files (e.g. a deleted
            // storage, or a non-local/missing file) are skipped, not errors.
            try {
                $file = $resourceFactory->getFileObject($uid);
                if (!$this->isProcessable($file)) {
                    $skipped++;
                    continue;
                }
            } catch (\Throwable $e) {
                $skipped++;
                continue;
            }

            // Detection + write phase: failures here are genuine errors.
            try {
                $metaData = $metaDataRepository->findByFileUid($uid);
                if ($metaData === []) {
                    $metaData = $metaDataRepository->createMetaDataRecord($uid);
                }

                $data = $this->extractor->extractMetaData($file, $metaData);

                if ($this->hasChanges($metaData, $data)) {
                    if (!$dryRun) {
                        $record = $metaDataRepository->update($uid, $data);
                        $updatedMetaDataUids[] = (int)($record['uid'] ?? 0);
                    }
                    $updated++;
                }

                $effectiveStatus = (int)($data['ai_status'] ?? ($metaData['ai_status'] ?? -1));
                if ($effectiveStatus > 0) {
                    $flagged++;
                }
                $scanned++;
            } catch (\Throwable $e) {
                $errors++;
                if (count($errorSamples) < self::MAX_ERROR_SAMPLES) {
                    $errorSamples[] = sprintf('uid %d: %s', $uid, $e->getMessage());
                }
            }

            if (count($updatedMetaDataUids) >= self::PAGE_CACHE_FLUSH_BATCH_SIZE) {
                $this->pageCacheFlusher->flush($updatedMetaDataUids);
                $updatedMetaDataUids = [];
            }
        }
        $io->progressFinish();

        $this->pageCacheFlusher->flush($updatedMetaDataUids);

        $io->definitionList(
            ['Scanned' => (string)$scanned],
            ['Updated' => (string)$updated . ($dryRun ? ' (would update)' : '')],
            ['Flagged as AI' => (string)$flagged],
            ['Skipped (orphaned/non-local/missing)' => (string)$skipped],
            ['Errors' => (string)$errors]
        );

        if ($errorSamples !== []) {
            $io->section('Errors (sample)');
            $io->listing($errorSamples);
        }

        if ($errors > 0) {
            $io->warning(sprintf('Completed with %d error(s).', $errors));
        } else {
            $io->success('Scan completed.');
        }

        return Command::SUCCESS;
    }

    /**
     * Collects uids of indexed, non-missing image files.
     *
     * @return array<int, int>
     */
    private function findImageFileUids(int $limit): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file');
        $queryBuilder
            ->select('uid')
            ->from('sys_file')
            ->where(
                $queryBuilder->expr()->eq(
                    'type',
                    $queryBuilder->createNamedParameter(File::FILETYPE_IMAGE, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'missing',
                    $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)
                )
            )
            ->orderBy('uid', 'ASC');

        if ($limit > 0) {
            $queryBuilder->setMaxResults($limit);
        }

        $result = $queryBuilder->executeQuery();

        $uids = [];
        foreach ($result->fetchAllAssociative() as $row) {
            $uids[] = (int)$row['uid'];
        }

        return $uids;
    }

    private function isProcessable(File $file): bool
    {
        $storage = $file->getStorage();

        return $storage->getDriverType() === 'Local'
            && $storage->isOnline()
            && $file->getType() === File::FILETYPE_IMAGE
            && $file->exists();
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $data
     */
    private function hasChanges(array $existing, array $data): bool
    {
        foreach ($data as $key => $value) {
            if ((string)($existing[$key] ?? '') !== (string)$value) {
                return true;
            }
        }

        return false;
    }
}
