<?php

declare(strict_types=1);

defined('TYPO3') or die();

use DavidKohr\AiImageTransparency\Controller\Backend\DashboardController;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

(static function (): void {
    // TYPO3 v12+ registers backend modules via Configuration/Backend/Modules.php.
    // Only v11 still needs addModule() here.
    if (GeneralUtility::makeInstance(Typo3Version::class)->getMajorVersion() >= 12) {
        return;
    }

    ExtensionManagementUtility::addModule(
        'file',
        'AiTransparency',
        'bottom',
        null,
        [
            // Required so BackendUserAuthentication::modAccess() can resolve the
            // module (it reads $conf['name'] from the stored configuration).
            'name' => 'file_AiTransparency',
            'routeTarget' => DashboardController::class . '::handleRequest',
            'access' => 'user',
            'iconIdentifier' => 'ai-image-transparency-module',
            'labels' => 'LLL:EXT:ai_image_transparency/Resources/Private/Language/locallang_mod.xlf',
        ]
    );
})();
