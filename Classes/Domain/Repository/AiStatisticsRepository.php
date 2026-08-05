<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\AbstractFile;

/**
 * Read-only aggregate queries over sys_file_metadata (joined with sys_file) for
 * the backend dashboard. Doctrine DBAL only, no Extbase — works across v11/12/13.
 */
final class AiStatisticsRepository
{
    /**
     * @var ConnectionPool
     */
    private $connectionPool;

    public function __construct(ConnectionPool $connectionPool)
    {
        $this->connectionPool = $connectionPool;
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

        return (int)$queryBuilder
            ->count('uid')
            ->from('sys_file')
            ->where(
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter(AbstractFile::FILETYPE_IMAGE, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('missing', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->execute()
            ->fetchOne();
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

        $rows = $queryBuilder
            ->addSelectLiteral('m.ai_status AS status', 'COUNT(m.uid) AS cnt')
            ->groupBy('m.ai_status')
            ->execute()
            ->fetchAllAssociative();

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

        $rows = $queryBuilder
            ->addSelectLiteral('m.ai_detection_source AS src', 'COUNT(m.uid) AS cnt')
            ->groupBy('m.ai_detection_source')
            ->execute()
            ->fetchAllAssociative();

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

        return (int)$queryBuilder
            ->count('m.uid')
            ->andWhere($queryBuilder->expr()->eq('m.' . $column, $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)))
            ->execute()
            ->fetchOne();
    }

    private function countManual(): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);

        return (int)$queryBuilder
            ->count('m.uid')
            ->andWhere($queryBuilder->expr()->eq('m.ai_detection_source', $queryBuilder->createNamedParameter('manual')))
            ->execute()
            ->fetchOne();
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
        $this->restrictToInventory($queryBuilder);
        $this->applyFilters($queryBuilder, $filters);

        return $queryBuilder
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
            ->setFirstResult($offset)
            ->execute()
            ->fetchAllAssociative();
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function countFiltered(array $filters): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $this->joinImages($queryBuilder);
        $this->restrictToInventory($queryBuilder);
        $this->applyFilters($queryBuilder, $filters);

        return (int)$queryBuilder->count('m.uid')->execute()->fetchOne();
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
        $this->restrictToInventory($queryBuilder);
        $this->applyFilters($queryBuilder, $filters);

        return $queryBuilder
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
            ->setMaxResults($limit)
            ->execute()
            ->fetchAllAssociative();
    }

    /**
     * The dashboard list is the "AI inventory": only flagged images
     * (ai_status = modified or generated), not the whole file storage.
     */
    private function restrictToInventory(\TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder): void
    {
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
        if (($filters['verified'] ?? false) === true) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('m.ai_c2pa_verified', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)));
        }
        if (($filters['minConfidence'] ?? 0) > 0) {
            $queryBuilder->andWhere($queryBuilder->expr()->gte('m.ai_confidence', $queryBuilder->createNamedParameter((int)$filters['minConfidence'], Connection::PARAM_INT)));
        }
        if (($filters['storage'] ?? 0) > 0) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('f.storage', $queryBuilder->createNamedParameter((int)$filters['storage'], Connection::PARAM_INT)));
        }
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
    }
}
