<?php

declare(strict_types=1);

defined('TYPO3') or die();

use DavidKohr\AiImageTransparency\Resource\AiMetadataExtractor;
use TYPO3\CMS\Core\Resource\Index\ExtractorRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

(static function (): void {
    // Phase 1.1: register the AI metadata extractor for the FAL indexer.
    GeneralUtility::makeInstance(ExtractorRegistry::class)
        ->registerExtractionService(AiMetadataExtractor::class);

    // Phase 2: register the Fluid namespace for the frontend ViewHelper.
    // Usage in templates:  <ai:imageTransparency image="{image}" />
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['ai'][]
        = 'DavidKohr\\AiImageTransparency\\ViewHelpers';

    // Per-file "read AI metadata now" button in the AI Metadata tab.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1796922784] = [
        'nodeName' => 'aiRescanButton',
        'priority' => 40,
        'class' => \DavidKohr\AiImageTransparency\Backend\FormEngine\AiRescanButton::class,
    ];
})();
