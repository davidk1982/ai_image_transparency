# Changelog

All notable changes to the `ai_image_transparency` extension will be documented in this file.

## 14.3.0

### Features
- TYPO3 14.3 support: `composer.json` requires `typo3/cms-*: ^13.4 || ^14.3`, `ext_emconf.php` allows `13.4.0-14.3.99`. Tested on TYPO3 14.3.14 with causal/extractor 2.7.0: FAL indexing, `ai:scan`, backend module, metadata form, rescan button and the frontend label

### Bugfixes
- TYPO3 14: the TCA override failed with "Undefined constant `File::FILETYPE_IMAGE`", which stopped `typo3 setup` and every TCA build. The `FILETYPE_*` constants are deprecated since TYPO3 13.0 (Deprecation #102032) and removed in 14; the extension uses `FileType::IMAGE->value` instead (TCA, extractor, `ai:scan`, rescan, inventory queries)

### Tasks
- `ai_confidence` uses the TCA type `number` instead of `input` with `eval => int`; TYPO3 14 migrated the field at runtime and logged a deprecation. The database column is unchanged
- `ImageTransparencyViewHelper` reads the request through a method that accepts a missing rendering context, because Fluid 5 (TYPO3 14) types `renderingContext` as nullable
- `TransparencyLabelRendererTest` also stubs the package lookup and `LanguageService::translate()` that TYPO3 14 uses for `EXT:` paths and `LocalizationUtility::translate()`
- Known TYPO3 14 deprecations that stay until TYPO3 13 support ends, because the replacements do not exist in 13: the rescan button still declares the `tcaDescription` field information (Deprecation #109280), and `RescanController` calls `GeneralUtility::sanitizeLocalUrl()` without the request

### Documentation
- The manual is published as version 14.3 on docs.typo3.org; "Edit on GitHub", `composer.json` `support.docs` and README point to branch `14` and the 14.3 manual

## 13.4.6

### Breaking
- The manual classification is removed: the value `manual` of `ai_detection_source` is no longer evaluated, and the tile "manually labelled" and the source "Manual" of the inventory filter are gone. The extension never set the value and editors could not set it either. Records that still hold it are overwritten by the next detection
- `ai_status` and `ai_tool` are read-only in the "AI Metadata" tab; the detection overwrites them on every run. Only the remark (`ai_description`) stays editable
- A scanned image without a decisive AI signal now gets status 0 ("No AI detected", confidence 0) instead of keeping -1. -1 means "Not scanned yet". This also applies to a C2PA manifest that cannot be verified, a known AI tool name without Digital Source Type, and the Digital Source Types `algorithmicMedia` / `digitalCreation`. Run `ai:scan` once to set the status of already indexed images
- The AI inventory lists only flagged images (AI-modified, AI-generated) again; the filters "with C2PA only" and "verified only" and the tiles "with C2PA" and "verified" count only those

### Features
- AI inventory: the status column shows the EU labels "AI generated" and "AI modified" instead of the coloured label, as module copies with a solid pill, TYPO3 green `#247554` for "AI generated" and TYPO3 blue `#1f5aad` for "AI modified" (`Icons/Backend/Module/status-generated.svg` / `status-modified.svg`, based on `Icons/Eu/generated-black-50.svg` / `modified-black-50.svg`), so they stay readable in the light and the dark backend. The status name is the tooltip and a visually hidden text
- A C2PA manifest with a valid signature fills the empty fields `creator_tool` (software agent, e.g. `ChatGPT`) and `source` (tool and signer, e.g. `ChatGPT (OpenAI)`) of `sys_file_metadata`. Values from EXT:extractor and values entered by editors are kept: the fields are only filled when they are empty in the stored record and in the results of the extractors that ran before. `creator`, `publisher` and `copyright` are not filled

### Bugfixes
- After an upload or a file replacement the AI values that are 0 or empty were not saved: the core FAL indexer removes them from the extractor result (`array_filter()` in `ExtractorService::extractMetaData()`). A replaced AI image kept the AI status, the C2PA flags and the tool of the previous file and still showed the AI label in the frontend. `EventListener\FileMetaDataZeroValuesListener` writes these values after `AfterFileMetaDataCreatedEvent` / `AfterFileMetaDataUpdatedEvent` and flushes the page cache of the record
- An unreadable file no longer gets the detection source `none` and cleared C2PA flags; its stored values are kept
- An AI image made from an input photo (image-to-image, e.g. a portrait restyled by Google Gemini) is flagged as partially AI-modified instead of fully AI-generated. Such manifests declare `trainedAlgorithmicMedia`; a C2PA ingredient with the relationship `inputTo` / `parentOf` that is not itself a pure AI generation now marks the image as modified
- An AI image whose data changed after the C2PA manifest was signed (e.g. cropped or saved again) was not flagged: c2patool reports such a manifest as invalid (`assertion.dataHash.mismatch`), and the Digital Source Type was ignored, while EXT:extractor shows it as AI-generated. If the claim signature is valid and the failures concern only the image data, the certificate or the timestamp, the manifest decides the status, with a confidence of at most 80 and without "verified"

### Tasks
- PHPStan level 8 reports no errors for `Classes/`: the argument list of `C2paVerificationService::run()` is typed `list<string>` for `proc_open()`, the CSV export checks the temporary stream, and the fallback URL of the rescan button only uses a string site URL
- Labels: "Unknown / not decided" → "Not scanned yet", "Original – no AI" → "No AI detected" (form), "Unknown" → "Not scanned yet", "Original" → "No AI" (backend module)
- Translations of the changed and new labels (de, fr, es, el, pl, ru); the labels of the removed manual classification are removed

### Documentation
- README and manual no longer describe the removed manual classification

## 13.4.5

### Features
- Backend module: the tiles "AI images", "with C2PA", "verified" and "manually labelled" link to the AI inventory with the matching filter. New filter "with C2PA only". The filters "with C2PA only", "verified only" and the source "manual" also list images that are not flagged, so the list shows the images the tiles count
- AI inventory: two icon buttons per row, "Edit metadata" and "Show in file list" (opens the file list in the folder of the image), replace the "Edit" link

### Bugfixes
- AI inventory: the table scrolls horizontally on narrow screens instead of cutting off its last columns, and the toolbar with the export buttons wraps
- Images without XMP whose C2PA manifest declares the origin (e.g. images from ChatGPT) kept the status "unknown". `C2paVerificationService` only read the actions assertion `c2pa.actions`, not `c2pa.actions.v2`, and `MetadataDetectionService` took the status only from the IPTC Digital Source Type in XMP. With c2patool, the Digital Source Type of a manifest with a valid signature now decides the status when XMP does not: confidence 100 when the manifest is verified, 90 otherwise. The software agent of the actions and the claim generator are used for `ai_tool`; `ChatGPT` is a known AI tool

### Tasks
- Drop the redundant `getenv()` type check of the c2patool call (PHPStan)
- Translations of the new backend module labels (de, fr, es, el, pl, ru)

## 13.4.4

### Tasks
- `composer.json` links the manual on docs.typo3.org (`support.docs`), README links it too
- Backend module translations (de, fr, es, el, pl, ru) reviewed: state `translated` instead of `needs-review-translation`

## 13.4.3

### Bugfixes
- `ai:scan` aborted after the scan with `MySQL server has gone away` (`ConnectionLost`) when the database connection was lost, so the page cache of the updated images was not flushed. `MetaDataPageCacheFlusher::flush()` retries once on a new connection, and `ai:scan` flushes the page cache in batches of 500 updated records during the scan instead of all tags at the end

## 13.4.2

### Bugfixes
- `<ai:imageTransparency>` tags the page with `sys_file_metadata_<uid>` of the image (also for original and unknown images). Before, only an image badge integration of the theme set the tag, so a status change on pages that use the ViewHelper stayed invisible until the page cache was flushed

### Documentation
- Public documentation is generic: no names of own packages or development environments

### Tasks
- TER release workflow: manual start (`workflow_dispatch` with a version input) and tag filter `*.*.*`

## 13.4.1

### Tasks
- Extension state `stable`
- `.gitattributes` with `export-ignore`: tests, CI and editor configuration are no longer part of the Composer dist and TER archives
- GitHub Action `ter-release.yml` publishes every version tag to the TYPO3 Extension Repository with tailor (secret `TYPO3_API_TOKEN`)

## 13.4.0

### Features
- Image badge: for themes that provide an image badge integration, the EU AI label is added as an image badge (`ai-transparency`, priority 100) to every FAL image flagged as AI-generated or AI-modified — no template changes. Markup in the overridable partial `ImageBadges/AiLabel.html` (lookup also in `lib.contentElement.partialRootPaths`). The theme's tooltip shows the description or notice; `popoverMode = bs5` switches to a Bootstrap 5 popover
- Compact image badge: `ImageBadges/AiLabel.html` adds the EU basic icon (`data-image-badge-compact-icon`) and, for verified C2PA manifests, the "verified" line (`data-image-badge-note`) for a compact display on narrow images
- The image badge integration is optional: the listener is registered in `Services.yaml` with the event name as a string, so the container also builds without the event class

### Breaking
- `popoverMode = bs4` (Bootstrap 4 / jQuery popover) is removed; Bootstrap 4 is no longer in use. Installations still configured with `bs4` fall back to `native`

### Bugfixes
- Detection recorded the bare version number from `CreatorTool` / EXIF `Software` (e.g. `26.0.1`) as `ai_tool`. Values without a letter are no longer recorded, a version-only value from an earlier scan is cleared, and "Apple Photos Clean Up" is a known AI tool
- Backend module: the filter fields were unreadable in the dark backend mode (white background with the light text colour). Form fields and buttons now use the TYPO3 backend classes (`form-select`, `form-control`, `form-check-input`, `btn btn-default`), and the borders and surfaces use the backend colour tokens, so the module follows the light and dark mode
- C2PA verification ignored `c2paTrustAnchors`: the list was passed only as the environment variable `C2PATOOL_TRUST_ANCHORS`, which c2patool reads only with the `trust` subcommand, and any valid signature counted as verified. With a trust-anchor list, c2patool now runs as `c2patool <file> --detailed trust --trust_anchors <list>` and a manifest counts as verified only when its signing certificate chains to one of the anchors; without a list, a valid signature still suffices
- Backend module: the content had no inner spacing and no doc header, because `Templates/Default/Module.html` printed the body without the core layout `Module`. It now renders inside the core layout (`.module` / `.module-body`)
- Backend module: the module icon showed only a white "AI". The backend inlines the SVG into the module menu, and the class-based `<style>` of `Icons/Eu/basic-black.svg` (`.cls-1`, `.cls-2`) collided with other inlined SVGs, so the black circle lost its fill. The module now uses the new `Resources/Public/Icons/Extension.svg` (fill attributes, no classes), which is also the extension icon that was missing
- Backend module: all texts were hardcoded in English. They now come from the new `locallang_be.xlf`; the module title comes from `locallang_mod.xlf`. The detection sources show labels (e.g. "XMP / IPTC") instead of the raw keys in the overview and in the list
- `ai:scan` and the "read AI metadata now" button write `sys_file_metadata` without the DataHandler and left cached pages with the old label. Both now flush the page cache tag `sys_file_metadata_<uid>` after writing

### Documentation
- New TYPO3 extension manual in `Documentation/` (reStructuredText, `guides.xml` for render-guides): introduction, installation incl. c2patool, configuration, editors, frontend (ViewHelper, image badge), backend module, `ai:scan` reference, developer corner, known problems
- `composer.json` declares the GitHub issue tracker and source repository (`support`)
- README: the ViewHelper template is loaded from a fixed path and cannot be overridden (it was described as overridable)

### Tasks
- Backend module texts translated into German, French, Spanish, Greek, Polish and Russian (`locallang_be.xlf`); all XLF files indented with 2 spaces per the TYPO3 coding standards
- Version scheme aligned with the TYPO3 major version (first release 13.4.0)
- Author e-mail and homepage in `composer.json`, author e-mail and company in `ext_emconf.php`
- The render logic of `<ai:imageTransparency>` moved into the service `TransparencyLabelRenderer`; the ViewHelper output is unchanged
- Properties are natively typed; services and values set once in the constructor are `private readonly` promoted constructor parameters (constructor signatures unchanged). `DashboardController` and `C2paVerificationService` use `Constants::EXT_KEY` instead of their own `EXT_KEY` constant
- Removed the `require-dev` block (`phpunit/phpunit ^9.6`) from `composer.json` and the legacy `phpunit.xml.dist` (PHPUnit 9.6 schema). The unit tests run with `phpunit.xml` and the test tools of the TYPO3 project root
- New `Classes/Constants.php`, `phpunit.xml` for the project's test tools, unit tests for the renderer, the badge listener and the cache flush
- New `TECHNICAL.md` (architecture, badge contract, page cache, `ai:scan` reference, database diagram); README documents the badge, the page cache and `ai:scan`
