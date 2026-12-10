<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'ai-image-transparency-status-original' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Backend/status-original.svg',
    ],
    'ai-image-transparency-status-modified' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Backend/status-modified.svg',
    ],
    'ai-image-transparency-status-generated' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Backend/status-generated.svg',
    ],
    'ai-image-transparency-status-unknown' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Backend/status-unknown.svg',
    ],
    'ai-image-transparency-module' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:ai_image_transparency/Resources/Public/Icons/Eu/basic-black.svg',
    ],
];
