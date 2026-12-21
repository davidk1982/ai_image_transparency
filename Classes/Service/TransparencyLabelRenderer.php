<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

use DavidKohr\AiImageTransparency\Constants;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollectorInterface;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\AbstractFile;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * Renders the EU AI Act transparency label of an image.
 *
 * Used by the ViewHelper <ai:imageTransparency> (template ViewHelper/ImageTransparency.html) and by
 * the image badge of EXT:theme_base (partial ImageBadges/AiLabel). Nothing is rendered for
 * original or unknown images; only images flagged as AI-generated or AI-modified produce output.
 */
final class TransparencyLabelRenderer
{
    public function __construct(
        private readonly ViewFactoryInterface $viewFactory,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly PageRenderer $pageRenderer,
    ) {}

    /**
     * Renders the label markup of the ViewHelper template and adds its assets to the page.
     *
     * @param mixed $image FAL File or FileReference (core or Extbase)
     * @param string|null $variant EU icon variant override (black|white|black-50|white-50)
     * @param ServerRequestInterface|null $request Current request
     * @return string Label markup, or an empty string for original / unknown images
     */
    public function render(mixed $image, ?string $variant, ?ServerRequestInterface $request): string
    {
        $file = $this->resolveFile($image);
        if ($file === null) {
            return '';
        }
        $this->addMetaDataCacheTag($file, $request);

        $configuration = $this->getConfiguration();
        $variables = $this->buildVariables(
            $file,
            $configuration,
            (string)$variant !== '' ? (string)$variant : $configuration['iconVariant'],
        );
        if ($variables === null) {
            return '';
        }

        $this->includeAssets($variables['popoverMode'], $variables['popoverContent'] !== '');

        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: [Constants::LABEL_PRIVATE_PATH . 'Templates/'],
            partialRootPaths: [Constants::LABEL_PRIVATE_PATH . 'Partials/'],
            layoutRootPaths: [Constants::LABEL_PRIVATE_PATH . 'Layouts/'],
            templatePathAndFilename: GeneralUtility::getFileAbsFileName(Constants::LABEL_TEMPLATE),
            request: $request,
        ));
        $view->assignMultiple($variables);

        return trim($view->render());
    }

    /**
     * Renders the image badge partial ImageBadges/AiLabel and adds the label assets to the page.
     *
     * @param FileInterface $file Rendered file (File or FileReference)
     * @param ServerRequestInterface $request Current frontend request
     * @param list<string> $partialRootPaths Partial root paths, lowest priority first
     * @param array<string, mixed> $additionalVariables Further variables for the partial
     * @return string Badge markup, or an empty string when there is nothing to disclose or the icon is disabled
     */
    public function renderBadge(
        FileInterface $file,
        ServerRequestInterface $request,
        array $partialRootPaths,
        array $additionalVariables = [],
    ): string {
        $configuration = $this->getConfiguration();
        if (!$configuration['showIcon']) {
            return '';
        }
        $variables = $this->buildVariables($file, $configuration, $configuration['iconVariant']);
        if ($variables === null) {
            return '';
        }

        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: [Constants::IMAGE_BADGE_TEMPLATE_ROOT_PATH],
            partialRootPaths: $partialRootPaths,
            request: $request,
        ));
        $view->assignMultiple($additionalVariables + $variables + ['file' => $file]);
        $view->assign('partial', Constants::IMAGE_BADGE_PARTIAL);
        $html = trim($view->render(Constants::IMAGE_BADGE_TEMPLATE));
        if ($html !== '') {
            $this->includeAssets($variables['popoverMode'], true);
        }

        return $html;
    }

    /**
     * Resolves a FAL file from a File, a FileReference or an Extbase FileReference.
     *
     * @param mixed $image
     * @return FileInterface|null
     */
    public function resolveFile(mixed $image): ?FileInterface
    {
        if ($image instanceof ExtbaseFileReference) {
            $image = $image->getOriginalResource();
        }

        return $image instanceof FileInterface ? $image : null;
    }

    /**
     * Maps the ai_status value to the EU label concept.
     *
     * @param int $status MetadataDetectionService::STATUS_*
     * @return string|null "generated", "modified", or null when there is nothing to disclose
     */
    public function statusToConcept(int $status): ?string
    {
        return match ($status) {
            MetadataDetectionService::STATUS_GENERATED => Constants::LABEL_CONCEPT_GENERATED,
            MetadataDetectionService::STATUS_MODIFIED => Constants::LABEL_CONCEPT_MODIFIED,
            default => null,
        };
    }

    /**
     * Returns the validated extension configuration of the frontend label.
     *
     * @return array{popoverMode: string, iconVariant: string, showIcon: bool}
     */
    public function getConfiguration(): array
    {
        try {
            $raw = $this->extensionConfiguration->get(Constants::EXT_KEY);
        } catch (\Throwable) {
            $raw = [];
        }
        if (!is_array($raw)) {
            $raw = [];
        }

        $popoverMode = is_scalar($raw['popoverMode'] ?? null) ? (string)$raw['popoverMode'] : Constants::POPOVER_MODE_DEFAULT;
        if (!in_array($popoverMode, Constants::POPOVER_MODES, true)) {
            $popoverMode = Constants::POPOVER_MODE_DEFAULT;
        }
        $iconVariant = is_scalar($raw['iconVariant'] ?? null) ? (string)$raw['iconVariant'] : Constants::ICON_VARIANT_DEFAULT;
        if (!in_array($iconVariant, Constants::ICON_VARIANTS, true)) {
            $iconVariant = Constants::ICON_VARIANT_DEFAULT;
        }

        return [
            'popoverMode' => $popoverMode,
            'iconVariant' => $iconVariant,
            'showIcon' => (bool)($raw['showIcon'] ?? Constants::SHOW_ICON_DEFAULT),
        ];
    }

    /**
     * Builds the template variables of the label.
     *
     * @param FileInterface $file
     * @param array{popoverMode: string, iconVariant: string, showIcon: bool} $configuration Result of getConfiguration()
     * @param string $variant EU icon variant
     * @return array{status: int, concept: string, variant: string, iconFileName: string, noticeText: string, description: string, popoverContent: string, popoverHtml: string, popoverId: string, popoverMode: string, showIcon: bool, c2paVerified: bool, verifiedLabel: string, closeLabel: string}|null
     *         Null for original / unknown images
     */
    public function buildVariables(FileInterface $file, array $configuration, string $variant): ?array
    {
        $status = $this->getIntProperty($file, 'ai_status');
        $concept = $this->statusToConcept($status);
        if ($concept === null) {
            return null;
        }

        $description = trim($this->getStringProperty($file, 'ai_description'));
        $noticeText = $this->translate('fe.notice.' . $concept);
        $popoverContent = $description !== '' ? $description : $noticeText;
        $c2paVerified = (bool)$this->getIntProperty($file, 'ai_c2pa_verified');
        $verifiedLabel = $this->translate('fe.verified');

        return [
            'status' => $status,
            'concept' => $concept,
            'variant' => $variant,
            'iconFileName' => $concept . '-' . $variant . '.svg',
            'noticeText' => $noticeText,
            'description' => $description,
            'popoverContent' => $popoverContent,
            'popoverHtml' => $this->buildPopoverHtml($popoverContent, $c2paVerified, $verifiedLabel),
            'popoverId' => Constants::LABEL_POPOVER_ID_PREFIX . $this->getUid($file),
            'popoverMode' => $configuration['popoverMode'],
            'showIcon' => $configuration['showIcon'],
            'c2paVerified' => $c2paVerified,
            'verifiedLabel' => $verifiedLabel,
            'closeLabel' => $this->translate('fe.close'),
        ];
    }

    /**
     * Builds the HTML content of the Bootstrap popover: the escaped text plus the static
     * "Content Credentials verified" line.
     *
     * @param string $content Popover text (plain text)
     * @param bool $c2paVerified Whether the C2PA manifest is cryptographically verified
     * @param string $verifiedLabel Label of the verified line
     * @return string
     */
    public function buildPopoverHtml(string $content, bool $c2paVerified, string $verifiedLabel): string
    {
        $html = htmlspecialchars($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($c2paVerified && $verifiedLabel !== '') {
            $html .= '<span class="ai-transparency__popover-verified">✓ '
                . htmlspecialchars($verifiedLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . '</span>';
        }

        return $html;
    }

    private function includeAssets(string $popoverMode, bool $hasPopoverContent): void
    {
        $this->pageRenderer->addCssFile(Constants::LABEL_STYLESHEET);
        if ($hasPopoverContent) {
            $this->pageRenderer->addJsFooterFile(
                Constants::LABEL_JAVASCRIPT,
                'text/javascript',
                false,
                false,
                '',
                true
            );
        }
    }

    private function translate(string $key): string
    {
        return (string)(LocalizationUtility::translate($key, Constants::EXT_KEY) ?? '');
    }

    /**
     * @param non-empty-string $key
     */
    private function getIntProperty(FileInterface $file, string $key): int
    {
        $value = $file->hasProperty($key) ? $file->getProperty($key) : null;

        return is_numeric($value) ? (int)$value : 0;
    }

    /**
     * @param non-empty-string $key
     */
    private function getStringProperty(FileInterface $file, string $key): string
    {
        $value = $file->hasProperty($key) ? $file->getProperty($key) : null;

        return is_scalar($value) ? (string)$value : '';
    }

    private function getUid(FileInterface $file): int
    {
        return $file instanceof AbstractFile || $file instanceof FileReference ? (int)$file->getUid() : 0;
    }

    /**
     * Tags the current page with the cache tag of the file's metadata record.
     *
     * @param FileInterface $file Rendered file
     * @param ServerRequestInterface|null $request Current request
     */
    public function addMetaDataCacheTag(FileInterface $file, ?ServerRequestInterface $request): void
    {
        $collector = $request?->getAttribute('frontend.cache.collector');
        if (!$collector instanceof CacheDataCollectorInterface) {
            return;
        }

        $originalFile = match (true) {
            $file instanceof FileReference, $file instanceof ProcessedFile => $file->getOriginalFile(),
            default => $file,
        };
        if (!$originalFile instanceof File) {
            return;
        }

        $metaDataUid = $originalFile->getMetaData()->get()['uid'] ?? 0;
        $metaDataUid = is_numeric($metaDataUid) ? (int)$metaDataUid : 0;
        if ($metaDataUid > 0) {
            $collector->addCacheTags(new CacheTag(Constants::METADATA_CACHE_TAG_PREFIX . $metaDataUid));
        }
    }
}
