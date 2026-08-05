<?php

declare(strict_types=1);

use DavidKohr\AiImageTransparency\Controller\Backend\DashboardController;

/**
 * Backend module registration for TYPO3 v12/13 (ignored by v11, which uses
 * ExtensionManagementUtility::addModule() in ext_tables.php instead).
 */
return [
    'file_AiTransparency' => [
        'parent' => 'file',
        'position' => ['after' => 'file_FilelistList'],
        'access' => 'user',
        'iconIdentifier' => 'ai-image-transparency-module',
        'labels' => 'LLL:EXT:ai_image_transparency/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => DashboardController::class . '::handleRequest',
            ],
        ],
    ],
];
