<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\ViewHelpers;

use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Renders the EU AI Act transparency notice for an image.
 *
 * Usage:  <ai:imageTransparency image="{image}" />
 *
 * The image argument accepts a FAL File or FileReference (core or Extbase).
 * Nothing is rendered for original / unknown images — only images flagged as
 * AI-generated or AI-modified produce output. The markup comes from an
 * overridable Fluid template (Resources/Private/Templates/ViewHelper).
 */
final class ImageTransparencyViewHelper extends AbstractViewHelper
{
    private const EXT_KEY = 'ai_image_transparency';

    /**
     * @var bool
     */
    protected $escapeOutput = false;

    public function __construct(
        private readonly ViewFactoryInterface $viewFactory,
    ) {
    }

    public function initializeArguments(): void
    {
        $this->registerArgument('image', 'object', 'FAL image: File or FileReference (core or Extbase)', true);
        $this->registerArgument('variant', 'string', 'EU icon variant override: black|white|black-50|white-50', false, null);
    }

    public function render(): string
    {
        $file = $this->resolveFile($this->arguments['image']);
        if ($file === null) {
            return '';
        }

        $status = (int)$file->getProperty('ai_status');
        $concept = $this->statusToConcept($status);
        if ($concept === null) {
            // Original / unknown: nothing to disclose.
            return '';
        }

        $config = $this->getConfiguration();
        $variant = (string)($this->arguments['variant'] ?? '');
        if ($variant === '') {
            $variant = $config['iconVariant'];
        }

        $description = trim((string)$file->getProperty('ai_description'));
        $noticeText = (string)(LocalizationUtility::translate('fe.notice.' . $concept, self::EXT_KEY) ?? '');
        $popoverMode = $config['popoverMode'];

        // Popover content falls back to the localized EU notice when no manual
        // description is maintained, so the disclosure text is always reachable.
        $popoverContent = $description !== '' ? $description : $noticeText;

        // The EU icon is the visible disclosure (it should stay enabled).
        $showIcon = $config['showIcon'];

        // Unique id so the popover content can be programmatically associated (a11y).
        $popoverId = 'ai-transparency-popover-' . $file->getUid();

        // Cryptographically verified Content Credentials (Phase 4) → optional badge.
        $c2paVerified = (bool)$file->getProperty('ai_c2pa_verified');
        $verifiedLabel = (string)(LocalizationUtility::translate('fe.verified', self::EXT_KEY) ?? '');
        $closeLabel = (string)(LocalizationUtility::translate('fe.close', self::EXT_KEY) ?? '');

        // HTML variant of the popover content for the Bootstrap html-popover: the
        // user description is escaped here (single trusted source), the badge markup
        // is static → safe to render as HTML.
        $popoverHtml = htmlspecialchars($popoverContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($c2paVerified && $verifiedLabel !== '') {
            $popoverHtml .= '<span class="ai-transparency__popover-verified">✓ '
                . htmlspecialchars($verifiedLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . '</span>';
        }

        $this->includeAssets($popoverMode, $popoverContent !== '');

        $view = $this->createView();
        $view->assignMultiple([
            'status' => $status,
            'concept' => $concept,
            'variant' => $variant,
            'iconFileName' => $concept . '-' . $variant . '.svg',
            'noticeText' => $noticeText,
            'description' => $description,
            'popoverContent' => $popoverContent,
            'popoverHtml' => $popoverHtml,
            'popoverId' => $popoverId,
            'popoverMode' => $popoverMode,
            'showIcon' => $showIcon,
            'c2paVerified' => $c2paVerified,
            'verifiedLabel' => $verifiedLabel,
            'closeLabel' => $closeLabel,
        ]);

        return trim($view->render());
    }

    /**
     * @param mixed $image
     * @return \TYPO3\CMS\Core\Resource\FileInterface|null
     */
    private function resolveFile($image)
    {
        if ($image instanceof \TYPO3\CMS\Extbase\Domain\Model\FileReference) {
            $image = $image->getOriginalResource();
        }
        if (is_object($image) && method_exists($image, 'getProperty')) {
            return $image;
        }

        return null;
    }

    private function statusToConcept(int $status): ?string
    {
        if ($status === MetadataDetectionService::STATUS_GENERATED) {
            return 'generated';
        }
        if ($status === MetadataDetectionService::STATUS_MODIFIED) {
            return 'modified';
        }

        return null;
    }

    /**
     * @return array{popoverMode: string, iconVariant: string, showIcon: bool}
     */
    private function getConfiguration(): array
    {
        $raw = [];
        try {
            $raw = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(self::EXT_KEY) ?: [];
        } catch (\Throwable $e) {
            $raw = [];
        }

        $popoverMode = (string)($raw['popoverMode'] ?? 'native');
        if (!in_array($popoverMode, ['native', 'bs4', 'bs5'], true)) {
            $popoverMode = 'native';
        }
        $variant = (string)($raw['iconVariant'] ?? 'black');
        if (!in_array($variant, ['black', 'white', 'black-50', 'white-50'], true)) {
            $variant = 'black';
        }

        return [
            'popoverMode' => $popoverMode,
            'iconVariant' => $variant,
            'showIcon' => (bool)($raw['showIcon'] ?? true),
        ];
    }

    private function includeAssets(string $popoverMode, bool $hasDescription): void
    {
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);
        $pageRenderer->addCssFile('EXT:' . self::EXT_KEY . '/Resources/Public/Css/ai-transparency.css');
        if ($hasDescription) {
            $pageRenderer->addJsFooterFile(
                'EXT:' . self::EXT_KEY . '/Resources/Public/JavaScript/ai-popover.js',
                'text/javascript',
                false,
                false,
                '',
                true
            );
        }
    }

    private function createView(): ViewInterface
    {
        $base = 'EXT:' . self::EXT_KEY . '/Resources/Private/';
        $request = $this->renderingContext->hasAttribute(ServerRequestInterface::class)
            ? $this->renderingContext->getAttribute(ServerRequestInterface::class)
            : null;

        return $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: [$base . 'Templates/'],
            partialRootPaths: [$base . 'Partials/'],
            layoutRootPaths: [$base . 'Layouts/'],
            templatePathAndFilename: GeneralUtility::getFileAbsFileName($base . 'Templates/ViewHelper/ImageTransparency.html'),
            request: $request,
        ));
    }
}
