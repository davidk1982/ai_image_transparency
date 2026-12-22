<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\AbstractFile;

/**
 * Read-only aggregate queries over sys_file_metadata (joined with sys_file) for
 * the backend dashboard. Doctrine DBAL only, no Extbase.
 */
final class AiStatisticsRepository
{
    /**
     * @var array<int, int> Storage uids the current user may see (GDPR scope).
     *                      Empty array = no accessible storage → no results.
     */
    private array $allowedStorages = [];

    /**
     * @var int|null A single selected storage to scope to (must be in $allowedStorages).
     */
    private ?int $selectedStorage = null;

    public function __construct(private readonly ConnectionPool $connectionPool)
    {
    }

    private function run(\TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder): \Doctrine\DBAL\Result
    {
        return $queryBuilder->executeQuery();
    }

    /**
     * Restrict every query to the storages the backend user may access, and
     * optionally to one selected storage. Multi-domain GDPR safeguard: without
     * this, one editor could see another domain's file statistics.
     *
     * @param array<int, int> $allowedStorageUids
     */
    public function restrictToStorages(array $allowedStorageUids, ?int $selectedStorageUid = null): void
    {
        $this->allowedStorages = array_values(array_map('intval', $allowedStorageUids));
        $this->selectedStorage = $selectedStorageUid !== null && $selectedStorageUid > 0 ? $selectedStorageUid : null;
    }

    /**
     * KPIs + status distribution for the overview.
     *
     * @return array<string, mixed>
     */
    public function getOverview(): array
    {
        $totalImages = $this->countImages();
        $byStatus = $this->countByStatus();
        $aiCount = ($byStatus[1] ?? 0) + ($byStatus[2] ?? 0);

        return [
            'totalImages' => $totalImages,
            'byStatus' => [
                'generated' => $byStatus[2] ?? 0,
                'modified' => $byStatus[1] ?? 0,
                'original' => $byStatus[0] ?? 0,
                'unknown' => $byStatus[-1] ?? 0,
            ],
            'aiCount' => $aiCount,
            'hasC2pa' => $this->countFlag('ai_has_c2pa'),
            'verified' => $this->countFlag('ai_c2pa_verified'),
            'manual' => $this->countManual(),
            'bySource' => $this->countBySource(),
        ];
    }

    /**
     * Number of indexed, non-missing image files.
     */
    public function countImages(): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file');

        $queryBuilder
            ->count('uid')
            ->from('sys_file')
            ->where(
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter(AbstractFile::FILETYPE_IMAGE, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('missing', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            );
        $this->applyStorageScope($queryBuilder, 'storage');

        return (int)$this->run($queryBuilder)->fetchOne();
    }

    /**
     * Image counts grouped by ai_status (-1..2).
     *
     * @return array<int, int>
     */
    private function countByStatus(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);

        $queryBuilder
            ->addSelectLiteral('m.ai_status AS status', 'COUNT(m.uid) AS cnt')
            ->groupBy('m.ai_status');
        $rows = $this->run($queryBuilder)->fetchAllAssociative();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['status']] = (int)$row['cnt'];
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    private function countBySource(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);

        $queryBuilder
            ->addSelectLiteral('m.ai_detection_source AS src', 'COUNT(m.uid) AS cnt')
            ->groupBy('m.ai_detection_source');
        $rows = $this->run($queryBuilder)->fetchAllAssociative();

        $result = [];
        foreach ($rows as $row) {
            $source = (string)$row['src'];
            if ($source === '') {
                $source = 'none';
            }
            $result[$source] = (int)$row['cnt'];
        }

        return $result;
    }

    private function countFlag(string $column): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);

        $queryBuilder
            ->count('m.uid')
            ->andWhere($queryBuilder->expr()->eq('m.' . $column, $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)));

        return (int)$this->run($queryBuilder)->fetchOne();
    }

    private function countManual(): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);

        $queryBuilder
            ->count('m.uid')
            ->andWhere($queryBuilder->expr()->eq('m.ai_detection_source', $queryBuilder->createNamedParameter('manual')));

        return (int)$this->run($queryBuilder)->fetchOne();
    }

    /**
     * Filtered, paginated list of image metadata rows for the dashboard list.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findImages(array $filters, int $limit, int $offset): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);
        $this->restrictToInventory($queryBuilder, $filters);
        $this->applyFilters($queryBuilder, $filters);

        $queryBuilder
            ->addSelectLiteral(
                'm.uid AS metaUid',
                'm.file AS fileUid',
                'm.ai_status AS aiStatus',
                'm.ai_tool AS aiTool',
                'm.ai_confidence AS aiConfidence',
                'm.ai_has_c2pa AS aiHasC2pa',
                'm.ai_c2pa_verified AS aiVerified',
                'm.ai_detection_source AS aiSource',
                'f.identifier AS identifier',
                'f.storage AS storageUid'
            )
            ->orderBy('m.uid', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        return $this->run($queryBuilder)->fetchAllAssociative();
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function countFiltered(array $filters): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);
        $this->restrictToInventory($queryBuilder, $filters);
        $this->applyFilters($queryBuilder, $filters);

        $queryBuilder->count('m.uid');

        return (int)$this->run($queryBuilder)->fetchOne();
    }

    /**
     * Full (unpaginated) inventory for CSV/JSON export, honouring the filters.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findInventoryForExport(array $filters, int $limit): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);
        $this->restrictToInventory($queryBuilder, $filters);
        $this->applyFilters($queryBuilder, $filters);

        $queryBuilder
            ->addSelectLiteral(
                'm.ai_status AS aiStatus',
                'm.ai_tool AS aiTool',
                'm.ai_confidence AS aiConfidence',
                'm.ai_has_c2pa AS aiHasC2pa',
                'm.ai_c2pa_verified AS aiVerified',
                'm.ai_detection_source AS aiSource',
                'f.identifier AS identifier'
            )
            ->orderBy('m.uid', 'DESC')
            ->setMaxResults($limit);

        return $this->run($queryBuilder)->fetchAllAssociative();
    }

    /**
     * Distinct detection sources that actually occur among flagged images
     * (the inventory). Used to build the list's "source" filter so it never
     * offers values that cannot match (e.g. the overview's empty "none" bucket).
     *
     * @return array<int, string>
     */
    public function distinctInventorySources(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);
        $this->restrictToInventory($queryBuilder, []);

        $queryBuilder
            ->addSelectLiteral('DISTINCT m.ai_detection_source AS src')
            ->andWhere($queryBuilder->expr()->neq('m.ai_detection_source', $queryBuilder->createNamedParameter('')))
            ->orderBy('m.ai_detection_source', 'ASC');
        $rows = $this->run($queryBuilder)->fetchAllAssociative();

        return array_map(static function (array $row): string {
            return (string)$row['src'];
        }, $rows);
    }

    /**
     * The dashboard list is the "AI inventory": only flagged images
     * (ai_status = modified or generated), not the whole file storage.
     * The filters that match an overview figure counted over all images
     * (C2PA, verified, manual, unknown) list all images of the storage.
     *
     * @param array<string, mixed> $filters
     */
    private function restrictToInventory(\TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder, array $filters): void
    {
        if (($filters['c2pa'] ?? false) === true
            || ($filters['verified'] ?? false) === true
            || ($filters['unknownOnly'] ?? false) === true
            || ($filters['source'] ?? '') === 'manual'
        ) {
            return;
        }

        $queryBuilder->andWhere(
            $queryBuilder->expr()->in(
                'm.ai_status',
                $queryBuilder->createNamedParameter([1, 2], Connection::PARAM_INT_ARRAY)
            )
        );
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyFilters(\TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder, array $filters): void
    {
        if (($filters['unknownOnly'] ?? false) === true) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('m.ai_status', $queryBuilder->createNamedParameter(-1, Connection::PARAM_INT)));
        } elseif (($filters['status'] ?? null) !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('m.ai_status', $queryBuilder->createNamedParameter((int)$filters['status'], Connection::PARAM_INT)));
        }
        if (!empty($filters['source'])) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('m.ai_detection_source', $queryBuilder->createNamedParameter((string)$filters['source'])));
        }
        if (($filters['c2pa'] ?? false) === true) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('m.ai_has_c2pa', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)));
        }
        if (($filters['verified'] ?? false) === true) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('m.ai_c2pa_verified', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)));
        }
        if (($filters['minConfidence'] ?? 0) > 0) {
            $queryBuilder->andWhere($queryBuilder->expr()->gte('m.ai_confidence', $queryBuilder->createNamedParameter((int)$filters['minConfidence'], Connection::PARAM_INT)));
        }
        // Storage scoping is handled centrally by applyStorageScope() (GDPR).
    }

    /**
     * Restrict a sys_file_metadata query (alias m) to indexed, non-missing images.
     */
    private function joinImages(\TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder): void
    {
        $queryBuilder
            ->from('sys_file_metadata', 'm')
            ->join('m', 'sys_file', 'f', $queryBuilder->expr()->eq('f.uid', $queryBuilder->quoteIdentifier('m.file')))
            ->where(
                $queryBuilder->expr()->eq('f.type', $queryBuilder->createNamedParameter(AbstractFile::FILETYPE_IMAGE, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('f.missing', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            );
        $this->applyStorageScope($queryBuilder, 'f.storage');
    }

    /**
     * Apply the GDPR storage scope to a query. No accessible storage → 1=0
     * (return nothing); a selected storage narrows further.
     */
    private function applyStorageScope(\TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder, string $storageColumn): void
    {
        if ($this->allowedStorages === []) {
            $queryBuilder->andWhere('1=0');

            return;
        }
        $queryBuilder->andWhere(
            $queryBuilder->expr()->in(
                $storageColumn,
                $queryBuilder->createNamedParameter($this->allowedStorages, Connection::PARAM_INT_ARRAY)
            )
        );
        if ($this->selectedStorage !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq($storageColumn, $queryBuilder->createNamedParameter($this->selectedStorage, Connection::PARAM_INT))
            );
        }
    }
}
