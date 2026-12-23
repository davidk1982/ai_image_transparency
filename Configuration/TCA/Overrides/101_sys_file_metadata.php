<?php

declare(strict_types=1);

defined('TYPO3') or die();

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

$ll = 'LLL:EXT:ai_image_transparency/Resources/Private/Language/locallang_db.xlf:';

$aiColumns = [
    // Core category (mandatory in the sense of "the field that drives everything").
    // Rendered as a select with per-item icons, so the current value shows up as a badge.
    'ai_status' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_status',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'readOnly' => true,
            'default' => -1,
            'items' => [
                ['label' => $ll . 'sys_file_metadata.ai_status.I.unknown', 'value' => -1, 'icon' => 'ai-image-transparency-status-unknown'],
                ['label' => $ll . 'sys_file_metadata.ai_status.I.original', 'value' => 0, 'icon' => 'ai-image-transparency-status-original'],
                ['label' => $ll . 'sys_file_metadata.ai_status.I.modified', 'value' => 1, 'icon' => 'ai-image-transparency-status-modified'],
                ['label' => $ll . 'sys_file_metadata.ai_status.I.generated', 'value' => 2, 'icon' => 'ai-image-transparency-status-generated'],
            ],
        ],
    ],
    // Optional: name of the AI tool used (free text; the editor knows it).
    'ai_tool' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_tool',
        'config' => [
            'type' => 'input',
            'size' => 30,
            'max' => 255,
            'eval' => 'trim',
            'readOnly' => true,
            'default' => '',
        ],
    ],
    // Optional free-text remark (what/why). Never mandatory (see EU AI Act Art. 50).
    'ai_description' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_description',
        'config' => [
            'type' => 'text',
            'cols' => 40,
            'rows' => 5,
        ],
    ],
    // --- Detection outputs (Phase 1.1, written by AiMetadataExtractor, read-only) ---
    'ai_confidence' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_confidence',
        'config' => [
            'type' => 'input',
            'size' => 5,
            'eval' => 'int',
            'range' => ['lower' => 0, 'upper' => 100],
            'default' => 0,
            'readOnly' => true,
        ],
    ],
    'ai_has_c2pa' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_has_c2pa',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
            'readOnly' => true,
            'items' => [
                [
                    'label' => '',
                ],
            ],
        ],
    ],
    'ai_c2pa_verified' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_c2pa_verified',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
            'readOnly' => true,
            'items' => [
                [
                    'label' => '',
                ],
            ],
        ],
    ],
    'ai_detection_source' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_detection_source',
        'config' => [
            'type' => 'input',
            'size' => 20,
            'readOnly' => true,
            'default' => '',
        ],
    ],
    // Virtual field (no DB column): renders the "read AI metadata now" button.
    'ai_rescan' => [
        'exclude' => false,
        'label' => $ll . 'sys_file_metadata.ai_rescan',
        'config' => [
            'type' => 'none',
            'renderType' => 'aiRescanButton',
        ],
    ],
];

ExtensionManagementUtility::addTCAcolumns('sys_file_metadata', $aiColumns);

// Show the AI Metadata tab only for image files (third argument = type restriction).
// This keeps the extension independent of theme_base's USER displayCond class.
ExtensionManagementUtility::addToAllTCAtypes(
    'sys_file_metadata',
    '--div--;' . $ll . 'sys_file_metadata.tab.ai_metadata,'
        . 'ai_status,ai_tool,ai_description,'
        . '--linebreak--,ai_detection_source,ai_confidence,ai_has_c2pa,ai_c2pa_verified,'
        . '--linebreak--,ai_rescan',
    (string)File::FILETYPE_IMAGE
);
