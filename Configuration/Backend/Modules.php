<?php

declare(strict_types=1);

use DavidKohr\AiImageTransparency\Controller\Backend\DashboardController;

/**
 * Backend module registration.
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
