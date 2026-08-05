<?php

declare(strict_types=1);

defined('TYPO3') or die();

use DavidKohr\AiImageTransparency\Resource\AiMetadataExtractor;
use TYPO3\CMS\Core\Imaging\IconRegistry;
use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;
use TYPO3\CMS\Core\Resource\Index\ExtractorRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

(static function (): void {
    // Backend status icons for the ai_status select field (shown as a badge in FormEngine).
    $iconRegistry = GeneralUtility::makeInstance(IconRegistry::class);
    $icons = [
        'ai-image-transparency-status-original' => 'status-original.svg',
        'ai-image-transparency-status-modified' => 'status-modified.svg',
        'ai-image-transparency-status-generated' => 'status-generated.svg',
        'ai-image-transparency-status-unknown' => 'status-unknown.svg',
    ];
    foreach ($icons as $identifier => $fileName) {
        $iconRegistry->registerIcon(
            $identifier,
            SvgIconProvider::class,
            ['source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Backend/' . $fileName]
        );
    }

    // Backend module icon (reuses the public-domain EU "AI" badge).
    $iconRegistry->registerIcon(
        'ai-image-transparency-module',
        SvgIconProvider::class,
        ['source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Eu/basic-black.svg']
    );

    // Phase 1.1: register the AI metadata extractor for the FAL indexer.
    GeneralUtility::makeInstance(ExtractorRegistry::class)
        ->registerExtractionService(AiMetadataExtractor::class);

    // Phase 2: register the Fluid namespace for the frontend ViewHelper.
    // Usage in templates:  <ai:imageTransparency image="{image}" />
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['ai'][]
        = 'DavidKohr\\AiImageTransparency\\ViewHelpers';

    // Per-file "read AI metadata now" button in the AI Metadata tab.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1730800000] = [
        'nodeName' => 'aiRescanButton',
        'priority' => 40,
        'class' => \DavidKohr\AiImageTransparency\Backend\FormEngine\AiRescanButton::class,
    ];
})();
