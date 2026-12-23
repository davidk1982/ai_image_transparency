<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Controller\Backend;

use DavidKohr\AiImageTransparency\Constants;
use DavidKohr\AiImageTransparency\Domain\Repository\AiStatisticsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;

/**
 * Backend module "AI Transparency" — dashboard (overview + filterable list).
 *
 * A single route target dispatches on the `action` query parameter. The body is
 * rendered through the ViewFactory and injected into the core ModuleTemplate.
 */
final class DashboardController
{
    private const MODULE_ROUTE = 'file_AiTransparency';
    private const PAGE_SIZE = 25;

    /**
     * @var array<int, string> Accessible storages (uid => name) for the current user.
     */
    private array $storageMap = [];

    /**
     * @var int Currently selected storage uid (0 = all accessible).
     */
    private int $currentStorage = 0;

    /**
     * @var string Raw combined identifier from the file storage tree (e.g. "116:/").
     */
    private string $currentId = '';

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly AiStatisticsRepository $statisticsRepository,
        private readonly UriBuilder $uriBuilder,
        private readonly ViewFactoryInterface $viewFactory,
    ) {
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        // GDPR: restrict everything to the storages the user may access, scoped
        // to the selected one. Must happen before any repository query.
        $this->resolveStorageScope($request);

        $action = (string)($request->getQueryParams()['action'] ?? 'overview');
        switch ($action) {
            case 'list':
                return $this->listAction($request);
            case 'export':
                return $this->exportAction($request);
            default:
                return $this->overviewAction($request);
        }
    }

    /**
     * Determine the accessible storages (BE user file mounts; admin = all) and
     * read the storage selected in the file storage tree (the `id` combined
     * identifier, e.g. "116:/"), then scope the repository. GDPR: a selection
     * outside the accessible storages yields no results.
     */
    private function resolveStorageScope(ServerRequestInterface $request): void
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        $this->storageMap = [];
        if ($backendUser !== null) {
            foreach ($backendUser->getFileStorages() as $storage) {
                $this->storageMap[(int)$storage->getUid()] = (string)$storage->getName();
            }
        }
        $allowed = array_keys($this->storageMap);

        // The file storage tree passes the selected node as `id` = "<storageUid>:/path/".
        $this->currentId = (string)($request->getQueryParams()['id'] ?? '');
        $this->currentStorage = 0;
        if ($this->currentId !== '' && strpos($this->currentId, ':') !== false) {
            $this->currentStorage = (int)explode(':', $this->currentId)[0];
        }

        // No selection → aggregate over all accessible storages; a selection is
        // honoured only when accessible (otherwise restrictToStorages yields none).
        $selected = $this->currentStorage > 0 ? $this->currentStorage : null;
        $this->statisticsRepository->restrictToStorages($allowed, $selected);
    }

    /**
     * Build a module URL that carries the current file-tree selection (id), so
     * the selected storage persists across filters, paging and export.
     *
     * @param array<string, mixed> $params
     */
    private function url(array $params): string
    {
        if ($this->currentId !== '') {
            $params['id'] = $this->currentId;
        }

        return (string)$this->uriBuilder->buildUriFromRoute(self::MODULE_ROUTE, $params);
    }

    /**
     * Name of the currently selected storage (empty when none/all).
     */
    private function currentStorageName(): string
    {
        return $this->storageMap[$this->currentStorage] ?? '';
    }

    private function overviewAction(ServerRequestInterface $request): ResponseInterface
    {
        $overview = $this->statisticsRepository->getOverview();

        $view = $this->createView($request, 'Overview');
        $view->assignMultiple([
            'nav' => $this->navigation('overview'),
            'storageName' => $this->currentStorageName(),
            'overview' => $overview,
            'donut' => $this->statusDonut($overview['byStatus']),
            'listUrls' => [
                'ai' => $this->url(['action' => 'list']),
                'c2pa' => $this->url(['action' => 'list', 'c2pa' => 1]),
                'verified' => $this->url(['action' => 'list', 'verified' => 1]),
                'manual' => $this->url(['action' => 'list', 'source' => 'manual']),
            ],
        ]);

        return $this->renderInModule($request, $view->render());
    }

    private function listAction(ServerRequestInterface $request): ResponseInterface
    {
        $filters = $this->parseFilters($request);
        $page = max(1, (int)($request->getQueryParams()['page'] ?? 1));
        $total = $this->statisticsRepository->countFiltered($filters);
        $pageCount = (int)max(1, ceil($total / self::PAGE_SIZE));
        $page = min($page, $pageCount);

        $rows = $this->statisticsRepository->findImages($filters, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE);
        $returnUrl = $this->url(['action' => 'list', 'page' => $page] + $this->filterQuery($filters));

        // A GET form drops the action URL's query string, so pass path + the
        // route/token/action/id params as hidden fields to keep them intact.
        $moduleUri = $this->uriBuilder->buildUriFromRoute(self::MODULE_ROUTE, $this->currentId !== '' ? ['action' => 'list', 'id' => $this->currentId] : ['action' => 'list']);
        $formHidden = [];
        parse_str($moduleUri->getQuery(), $formHidden);

        $view = $this->createView($request, 'List');
        $view->assignMultiple([
            'nav' => $this->navigation('list'),
            'storageName' => $this->currentStorageName(),
            'items' => $this->decorateRows($rows, $returnUrl),
            'filters' => $filters,
            'sources' => $this->sourceOptions($filters['source']),
            'total' => $total,
            'page' => $page,
            'pageCount' => $pageCount,
            'formAction' => $moduleUri->getPath(),
            'formHidden' => $formHidden,
            'baseUrl' => (string)$moduleUri,
            'exportCsvUrl' => $this->url(['action' => 'export', 'format' => 'csv'] + $this->filterQuery($filters)),
            'exportJsonUrl' => $this->url(['action' => 'export', 'format' => 'json'] + $this->filterQuery($filters)),
            'prevUrl' => $page > 1 ? $this->url(['action' => 'list', 'page' => $page - 1] + $this->filterQuery($filters)) : '',
            'nextUrl' => $page < $pageCount ? $this->url(['action' => 'list', 'page' => $page + 1] + $this->filterQuery($filters)) : '',
        ]);

        return $this->renderInModule($request, $view->render());
    }

    private function exportAction(ServerRequestInterface $request): ResponseInterface
    {
        $filters = $this->parseFilters($request);
        $format = ($request->getQueryParams()['format'] ?? 'csv') === 'json' ? 'json' : 'csv';
        $rows = $this->statisticsRepository->findInventoryForExport($filters, 10000);
        $labels = [-1 => 'unknown', 0 => 'original', 1 => 'modified', 2 => 'generated'];

        $records = [];
        foreach ($rows as $row) {
            $records[] = [
                'file' => (string)$row['identifier'],
                'status' => $labels[(int)$row['aiStatus']] ?? 'unknown',
                'tool' => (string)$row['aiTool'],
                'confidence' => (int)$row['aiConfidence'],
                'has_c2pa' => (int)$row['aiHasC2pa'] === 1,
                'verified' => (int)$row['aiVerified'] === 1,
                'source' => (string)$row['aiSource'],
            ];
        }

        if ($format === 'json') {
            $response = new Response();
            $response->getBody()->write((string)json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $response
                ->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->withHeader('Content-Disposition', 'attachment; filename="ai-inventory.json"');
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open a temporary stream for the CSV export.', 1798016121);
        }
        fputcsv($handle, ['File', 'Status', 'Tool', 'Confidence', 'C2PA', 'Verified', 'Source']);
        foreach ($records as $r) {
            fputcsv($handle, [
                $r['file'], $r['status'], $r['tool'], $r['confidence'],
                $r['has_c2pa'] ? '1' : '0', $r['verified'] ? '1' : '0', $r['source'],
            ]);
        }
        rewind($handle);
        $csv = (string)stream_get_contents($handle);
        fclose($handle);

        $response = new Response();
        $response->getBody()->write($csv);

        return $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="ai-inventory.csv"');
    }

    private function thumbUrl(int $fileUid): string
    {
        try {
            $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($fileUid);
            if ($file->getStorage()->getDriverType() === 'Local' && $file->exists()) {
                return (string)$file
                    ->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, ['maxWidth' => 64, 'maxHeight' => 64])
                    ->getPublicUrl();
            }
        } catch (\Throwable $e) {
            // Orphaned / unreadable file → no thumbnail.
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    private function parseFilters(ServerRequestInterface $request): array
    {
        $q = $request->getQueryParams();
        $status = isset($q['status']) && $q['status'] !== '' ? (int)$q['status'] : null;

        return [
            'status' => $status,
            'source' => isset($q['source']) ? (string)$q['source'] : '',
            'c2pa' => !empty($q['c2pa']),
            'verified' => !empty($q['verified']),
            'minConfidence' => (int)($q['minConfidence'] ?? 0),
            'unknownOnly' => !empty($q['unknownOnly']),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function filterQuery(array $filters): array
    {
        $query = [];
        if ($filters['status'] !== null) {
            $query['status'] = $filters['status'];
        }
        if ($filters['source'] !== '') {
            $query['source'] = $filters['source'];
        }
        if ($filters['c2pa']) {
            $query['c2pa'] = 1;
        }
        if ($filters['verified']) {
            $query['verified'] = 1;
        }
        if ($filters['minConfidence'] > 0) {
            $query['minConfidence'] = $filters['minConfidence'];
        }
        if ($filters['unknownOnly']) {
            $query['unknownOnly'] = 1;
        }

        return $query;
    }

    /**
     * Enrich raw rows with thumbnail URL, edit link and a status label.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function decorateRows(array $rows, string $returnUrl): array
    {
        $labels = [-1 => 'unknown', 0 => 'original', 1 => 'modified', 2 => 'generated'];
        $items = [];

        foreach ($rows as $row) {
            $status = (int)$row['aiStatus'];
            $items[] = [
                'identifier' => (string)$row['identifier'],
                'filename' => basename((string)$row['identifier']),
                'status' => $status,
                'statusKey' => $labels[$status] ?? 'unknown',
                'tool' => (string)$row['aiTool'],
                'confidence' => (int)$row['aiConfidence'],
                'hasC2pa' => (int)$row['aiHasC2pa'] === 1,
                'verified' => (int)$row['aiVerified'] === 1,
                'source' => (string)$row['aiSource'],
                'thumbUrl' => $this->thumbUrl((int)$row['fileUid']),
                'editUrl' => (string)$this->uriBuilder->buildUriFromRoute('record_edit', [
                    'edit' => ['sys_file_metadata' => [(int)$row['metaUid'] => 'edit']],
                    'returnUrl' => $returnUrl,
                ]),
                'folderUrl' => (string)$this->uriBuilder->buildUriFromRoute('media_management', [
                    'id' => $this->folderIdentifier((int)$row['storageUid'], (string)$row['identifier']),
                ]),
            ];
        }

        return $items;
    }

    private function folderIdentifier(int $storageUid, string $fileIdentifier): string
    {
        return $storageUid . ':' . rtrim(dirname($fileIdentifier), '/') . '/';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function navigation(string $active): array
    {
        return [
            [
                'key' => 'overview',
                'href' => $this->url(['action' => 'overview']),
                'active' => $active === 'overview',
            ],
            [
                'key' => 'list',
                'href' => $this->url(['action' => 'list']),
                'active' => $active === 'list',
            ],
        ];
    }

    /**
     * Source filter options: the raw detection sources present in the inventory.
     *
     * @return array<int, string>
     */
    private function sourceOptions(string $selectedSource): array
    {
        $sources = $this->statisticsRepository->distinctInventorySources();
        if ($selectedSource !== '' && !in_array($selectedSource, $sources, true)) {
            $sources[] = $selectedSource;
        }

        return $sources;
    }

    private function createView(ServerRequestInterface $request, string $template): ViewInterface
    {
        $base = 'EXT:' . Constants::EXT_KEY . '/Resources/Private/Backend/';

        return $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: [$base . 'Templates/'],
            partialRootPaths: [$base . 'Partials/'],
            layoutRootPaths: [$base . 'Layouts/'],
            templatePathAndFilename: GeneralUtility::getFileAbsFileName($base . 'Templates/Dashboard/' . $template . '.html'),
            request: $request,
        ));
    }

    private function renderInModule(ServerRequestInterface $request, string $content): ResponseInterface
    {
        GeneralUtility::makeInstance(PageRenderer::class)
            ->addCssFile('EXT:' . Constants::EXT_KEY . '/Resources/Public/Css/backend-dashboard.css');

        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $moduleTemplate->setTitle(
            $this->getLanguageService()->sL('LLL:EXT:' . Constants::EXT_KEY . '/Resources/Private/Language/locallang_mod.xlf:mlang_tabs_tab')
        );

        $moduleTemplate->assign('content', $content);

        return $moduleTemplate->renderResponse('Module');
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    /**
     * Build an inline-SVG donut for the status distribution (no chart library).
     *
     * @param array<string, int> $byStatus
     * @return array<int, array<string, mixed>>
     */
    private function statusDonut(array $byStatus): array
    {
        $colors = [
            'generated' => '#2b7a2b',
            'modified' => '#1f8a70',
            'original' => '#5b6b7a',
            'unknown' => '#8a8a8a',
        ];
        $total = array_sum($byStatus);
        $segments = [];
        $offset = 0.0;
        foreach ($byStatus as $key => $count) {
            if ($total <= 0) {
                break;
            }
            $length = ($count / $total) * 100.0;
            if ($length <= 0) {
                continue;
            }
            $segments[] = [
                'key' => $key,
                'count' => $count,
                'dash' => round($length, 3),
                'gap' => round(100.0 - $length, 3),
                'offset' => round(25.0 - $offset, 3),
                'color' => $colors[$key] ?? '#8a8a8a',
            ];
            $offset += $length;
        }

        return $segments;
    }
}
