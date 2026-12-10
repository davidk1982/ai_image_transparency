<?php

declare(strict_types=1);

use DavidKohr\AiImageTransparency\Controller\Backend\RescanController;

/**
 * Backend route for the per-file "read AI metadata now" button. Linked from
 * the AiRescanButton FormEngine element.
 */
return [
    'ai_image_transparency_rescan' => [
        'path' => '/ai-image-transparency/rescan',
        'target' => RescanController::class . '::handle',
    ],
];
