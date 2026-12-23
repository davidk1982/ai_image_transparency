<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency;

/**
 * Central constants of EXT:ai_image_transparency.
 */
final class Constants
{
    public const EXT_KEY = 'ai_image_transparency';

    /**
     * Frontend transparency label (ViewHelper and image badge).
     */
    public const LABEL_PRIVATE_PATH = 'EXT:ai_image_transparency/Resources/Private/';
    public const LABEL_TEMPLATE = 'EXT:ai_image_transparency/Resources/Private/Templates/ViewHelper/ImageTransparency.html';
    public const LABEL_STYLESHEET = 'EXT:ai_image_transparency/Resources/Public/Css/ai-transparency.css';
    public const LABEL_JAVASCRIPT = 'EXT:ai_image_transparency/Resources/Public/JavaScript/ai-popover.js';
    public const LABEL_POPOVER_ID_PREFIX = 'ai-transparency-popover-';
    public const LABEL_CONCEPT_GENERATED = 'generated';
    public const LABEL_CONCEPT_MODIFIED = 'modified';

    /**
     * Extension configuration values of the frontend label.
     */
    public const POPOVER_MODES = ['native', 'bs5'];
    public const POPOVER_MODE_DEFAULT = 'native';
    public const ICON_VARIANTS = ['black', 'white', 'black-50', 'white-50'];
    public const ICON_VARIANT_DEFAULT = 'black';
    public const SHOW_ICON_DEFAULT = true;

    /**
     * Image badge for the CollectImageBadgesEvent of EXT:theme_base.
     */
    public const IMAGE_BADGE_IDENTIFIER = 'ai-transparency';
    public const IMAGE_BADGE_PRIORITY = 100;
    public const IMAGE_BADGE_TEMPLATE_ROOT_PATH = 'EXT:ai_image_transparency/Resources/Private/Templates/';
    public const IMAGE_BADGE_TEMPLATE = 'ImageBadges/Render';
    public const IMAGE_BADGE_PARTIAL_ROOT_PATH = 'EXT:ai_image_transparency/Resources/Private/Partials/';
    public const IMAGE_BADGE_PARTIAL = 'ImageBadges/AiLabel';
    public const IMAGE_BADGE_PARTIAL_ROOT_PATHS_TYPOSCRIPT = ['lib.', 'contentElement.', 'partialRootPaths.'];

    /**
     * Page cache flush after metadata writes without the DataHandler.
     */
    public const PAGE_CACHE_GROUP = 'pages';
    public const METADATA_CACHE_TAG_PREFIX = 'sys_file_metadata_';

    /**
     * Extractor values that the core FAL indexer drops (array_filter) and
     * EventListener\FileMetaDataZeroValuesListener writes afterwards.
     */
    public const ZERO_VALUE_FIELDS = ['ai_status', 'ai_confidence', 'ai_has_c2pa', 'ai_c2pa_verified', 'ai_tool'];
}
