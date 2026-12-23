# Technical documentation — ai_image_transparency

EU AI Act (Art. 50) transparency for FAL images: AI metadata on `sys_file_metadata`, automatic
detection (EXIF / IPTC / XMP / C2PA), a frontend label (ViewHelper and, with EXT:theme_base, an
image badge), a backend dashboard and the console command `ai:scan`.

- Namespace: `DavidKohr\AiImageTransparency`
- TYPO3 13.4 and 14.3, PHP 8.2 – 8.4
- Optional: `davidkohr/theme-base` (`suggest` in `composer.json`, `suggests` in `ext_emconf.php`)

## Architecture

```mermaid
flowchart LR
    IDX[FAL indexer] -->|"runs extractor on new or changed files"| EX[AiMetadataExtractor]
    EX -->|"remember() values 0 / empty (core path)"| ZV[ExtractedZeroValues]
    IDX -->|"AfterFileMetaDataCreated/UpdatedEvent"| ZL[FileMetaDataZeroValuesListener]
    ZL -->|"take()"| ZV
    ZL -->|"MetaDataRepository::update()"| DB
    ZL -->|"flush tag sys_file_metadata_uid"| PC
    CMD["ai:scan"] -->|"runs extractor per image"| EX
    BTN[Rescan button / RescanController] -->|"runs extractor for one file"| EX
    EX -->|"detect()"| DS[MetadataDetectionService]
    DS -->|"parsers and optional c2patool"| P[Exif / Iptc / Xmp / C2pa parsers]
    CMD -->|"MetaDataRepository::update()"| DB[(sys_file_metadata)]
    BTN -->|"MetaDataRepository::update()"| DB
    CMD -->|"flush tag sys_file_metadata_uid"| PC[Page cache]
    BTN -->|"flush tag sys_file_metadata_uid"| PC
    VH["ai:imageTransparency"] -->|"render()"| R[TransparencyLabelRenderer]
    TB[theme_base CollectImageBadgesEvent] -->|"listener"| L[ThemeBaseImageBadgeListener]
    L -->|"renderBadge()"| R
    R -->|"reads ai_* via FileInterface::getProperty()"| DB
    R -->|"ViewHelper path: tag sys_file_metadata_uid"| PC
```

## Classes

| Class | Role |
|---|---|
| `Constants` | Central constants (paths, configuration values, badge identifier and priority, cache tag prefix) |
| `Resource\AiMetadataExtractor` | FAL `ExtractorInterface` (images, `Local` driver); returns the `ai_*` values (nothing for an unreadable file) and fills empty `creator_tool` / `source` from a valid C2PA manifest |
| `Resource\ExtractedZeroValues` | Per-file buffer of the `ai_*` values that are 0 or empty (`Constants::ZERO_VALUE_FIELDS`) |
| `EventListener\FileMetaDataZeroValuesListener` | After `AfterFileMetaDataCreatedEvent` / `AfterFileMetaDataUpdatedEvent`: writes the buffered values the core indexer dropped and flushes the page cache |
| `Service\MetadataDetectionService` | Detection from EXIF / IPTC / XMP and C2PA presence, optional cryptographic C2PA verification |
| `Service\C2paVerificationService` | `C2paVerifierInterface` implementation calling `c2patool` |
| `Service\TransparencyLabelRenderer` | Renders the frontend label (ViewHelper template and badge partial), reads the extension configuration, adds CSS / JS |
| `Service\MetaDataPageCacheFlusher` | Flushes the page cache tags `sys_file_metadata_<uid>` in the cache group `pages` |
| `EventListener\ThemeBaseImageBadgeListener` | Adds the AI label as image badge of EXT:theme_base |
| `ViewHelpers\ImageTransparencyViewHelper` | `<ai:imageTransparency image="…" variant="…" />`, delegates to `TransparencyLabelRenderer::render()` |
| `Command\ScanCommand` | `ai:scan` |
| `Controller\Backend\RescanController` | Route `ai_image_transparency_rescan` (button in the "AI Metadata" tab) |
| `Controller\Backend\DashboardController` | Backend module `file_AiTransparency` |
| `Domain\Repository\AiStatisticsRepository` | Read-only statistics and inventory queries for the dashboard |
| `Backend\FormEngine\AiRescanButton` | FormEngine element `aiRescanButton` (virtual field `ai_rescan`, `type => none`) |

## Detection

`MetadataDetectionService::detect()` decides the status in this order:

```mermaid
flowchart TD
    A[Image file] -->|"XmpParser"| X{"XMP Digital Source Type maps to a status?"}
    X -->|"yes"| XS["status from XMP, confidence 90 / 70, +5 with C2PA present (max 95), source xmp"]
    X -->|"no"| U[status undecided]
    R -->|"readable file"| Z{"status still undecided?"}
    Z -->|"yes"| Z0["status 0 (no AI detected), confidence 0"]
    Z -->|"no"| D[status as decided]
    XS --> V{"C2PA present and c2patool available?"}
    U --> V
    V -->|"no"| R[result]
    V -->|"yes: verify()"| S{"claim intact? (signature valid, or only image hash / certificate / timestamp failed)"}
    S -->|"no"| R
    S -->|"yes"| M{"status still undecided?"}
    M -->|"yes"| MS["status from the manifest Digital Source Types, confidence 90 / 70 (max 80 when the image changed after signing), source c2pa"]
    M -->|"no"| T
    MS --> T{"verified (trusted when trust anchors are set)?"}
    T -->|"yes, status decided"| C100["confidence 100, source c2pa"]
    T -->|"no"| R
    C100 --> R
```

- `C2paVerificationService::parseManifestJson()` reads the actions of the active manifest from
  `c2pa.actions` and `c2pa.actions.v2` (also with an instance suffix `__<n>`), in the
  `--detailed` format (`assertion_store`) and the default format (`assertions[].label`). It
  collects the action labels, the Digital Source Types and the software agent names (a string in
  v1, `softwareAgent.name` in v2). The claim generator comes from `claim_generator`, otherwise
  from the name of `claim_generator_info`.
- Several Digital Source Types in one manifest: generated outranks modified, modified outranks
  original.
- `C2paVerificationResult::isClaimIntact()`: the signature is valid, or `claimSignature.validated`
  is present and every failure code starts with `assertion.dataHash.`, `assertion.boxesHash.`,
  `assertion.bmffHash.`, `signingCredential.untrusted` or `timeStamp.`
  (`C2paVerificationService::CLAIM_INTACT_FAILURE_PREFIXES`). Current format: the `failure`
  buckets of `validation_results`; legacy format: the codes without a success suffix. Such a
  manifest decides the status (confidence at most `CONFIDENCE_ALTERED_MAX` = 80), feeds
  `ai_tool`, `creator_tool` and `source`, and is never verified.
- `C2paVerificationResult::isBasedOnInputImage()`: an ingredient of the active manifest
  (`c2pa.ingredient*` in `assertion_store`, or `ingredients` in the default format) has the
  relationship `inputTo` or `parentOf` and either no manifest (`activeManifest.url`,
  `c2pa_manifest.url` or `active_manifest`) or a manifest without the Digital Source Type
  `trainedAlgorithmicMedia`; AI manifests are followed recursively (at most 10 levels).
  `MetadataDetectionService` then turns a manifest status "generated" into "modified".
- `ai_tool`: XMP CreatorTool, EXIF Software, IPTC credit and source, the XMP software agents, then
  the software agents and the claim generator of a manifest with a valid signature. The first
  known AI tool wins (`KNOWN_AI_TOOLS`), otherwise the first value with a letter.
- `creator_tool` / `source` (EXT:filemetadata): `DetectionResult::getManifestTool()` (first
  software agent with a letter, otherwise the claim generator) and `getManifestSigner()` (the
  signature issuer, normalised with `KNOWN_AI_TOOLS`, e.g. `OpenAI OpCo, LLC` → `OpenAI`), both
  only from a manifest with a valid signature. `AiMetadataExtractor` returns `creator_tool` =
  tool and `source` = `tool (signer)` (only the tool when the signer is empty or equals it), only
  when the TCA column exists and the field is empty in the stored record
  (`$file->getMetaData()->get()`) and in `$previousExtractedData`. Fill only, never clear.
- Registration: TYPO3 13 needs `ExtractorRegistry::registerExtractionService()` in
  `ext_localconf.php`; TYPO3 14 registers every `ExtractorInterface` service automatically
  (DI tag `metadata.extractor`) and keeps the method as a no-op (Breaking #107783), so the call
  stays for both versions.
- Order: `ExtractorRegistry` runs higher `getExecutionPriority()` first (EXT:extractor 50, this
  extractor 10), `ExtractorService::extractMetaData()` merges in ascending `getPriority()`, so
  EXT:extractor wins for the same field.
- `$previousExtractedData` is a list of the results of the extractors that ran before when the
  core indexer calls the extractor, and the stored record (flat) for `ai:scan` and the rescan
  button. Both shapes are read. Only for the list shape the values 0 / empty of
  `Constants::ZERO_VALUE_FIELDS` are buffered in `ExtractedZeroValues`.
- Core `ExtractorService::extractMetaData()` returns `array_filter(array_merge(...))`, which drops
  0 and `''`. `FileMetaDataZeroValuesListener` takes the buffered values after the record was
  created or updated, writes those that differ (or are missing from the event record, as in
  `createMetaDataRecord()`) with `MetaDataRepository::update()`, and flushes the page cache.
  `AfterFileMetaDataCreatedEvent::setRecord()` receives the updated record;
  `AfterFileMetaDataUpdatedEvent` is readonly, so the `MetaDataAspect` of the file keeps the
  values without them until it is loaded again. The nested `update()` dispatches the event
  again; `take()` has emptied the buffer, so it stops there.
- A readable file always gets a status: undecided → 0. -1 means "not scanned yet".

## Frontend label

`TransparencyLabelRenderer` is the single place that turns a file into label variables:

- `resolveFile($image)`: FAL `FileInterface` as given, Extbase `FileReference` via
  `getOriginalResource()`, anything else → no output.
- `statusToConcept($status)`: `2` → `generated`, `1` → `modified`, everything else (`0` original,
  `-1` unknown) → no output.
- `getConfiguration()`: extension configuration `popoverMode` (`native` | `bs5`, default
  `native`; the removed `bs4` falls back to `native`), `iconVariant` (`black` | `white` | `black-50` | `white-50`, default `black`),
  `showIcon` (default on). Invalid values fall back to the defaults.
- `buildVariables()`: `status`, `concept`, `variant`, `iconFileName`, `noticeText`
  (`fe.notice.<concept>`), `description` (`ai_description`), `popoverContent` (description, or the
  notice when empty), `popoverHtml` (escaped content plus the "verified" line), `popoverId`,
  `popoverMode`, `showIcon`, `c2paVerified` (`ai_c2pa_verified`), `verifiedLabel`, `closeLabel`.
  Labels come from `LocalizationUtility::translate()` (TypoScript `_LOCAL_LANG` overrides apply).
- Assets via `PageRenderer`: `Css/ai-transparency.css` always, `JavaScript/ai-popover.js` when
  there is popover content.

### ViewHelper

`<ai:imageTransparency image="{file}" />` (namespace `ai` registered globally in
`ext_localconf.php`). Template: `Resources/Private/Templates/ViewHelper/ImageTransparency.html`
(fixed path). The output is the same as before the renderer was extracted.

### Image badge (EXT:theme_base)

`ThemeBaseImageBadgeListener` listens to `DavidKohr\ThemeBase\Event\CollectImageBadgesEvent` and
adds the badge `ai-transparency` with priority `100` (`Constants::IMAGE_BADGE_PRIORITY`).

| Badge | Identifier | Priority | DOM order | Visual position |
|---|---|---|---|---|
| AI label | `ai-transparency` | 100 | second | in the corner (right) |
| Copyright (theme_base) | `copyright` | 50 | first | left of the AI label |

theme_base renders the badges lowest priority first with `flex-direction: row`, so the DOM and
keyboard focus order match the visual order.

- No badge for original / unknown images, and none when `showIcon` is off.
- Partial `ImageBadges/AiLabel`, rendered through the fixed template
  `Resources/Private/Templates/ImageBadges/Render.html`. Partial root paths, lowest priority
  first: `EXT:ai_image_transparency/Resources/Private/Partials/`, then every path of
  `lib.contentElement.partialRootPaths` in key order — the same folder in which a theme overrides
  theme_base's badge partials.
- Partial variables: all variables of `buildVariables()` plus `file` and `context`
  (`image` | `media` | `rte`).
- Markup (valid inside `<a>`, no interactive element):

  ```html
  <span class="image-badge image-badge--ai image-badge--ai-generated"
        data-image-badge-text="…popover content…" data-image-badge-label="…notice…"
        data-image-badge-compact-icon="…/Icons/Eu/basic-black.svg"
        data-image-badge-note="✓ …verified label…">
    <img src="…/Icons/Eu/generated-black.svg" alt=""
         data-ai-badge-mode="native" data-ai-badge-html="…" data-ai-badge-verified="0"
         data-ai-badge-verified-label="…" />
    <span class="visually-hidden">…notice…</span>
  </span>
  ```

- `data-image-badge-compact-icon` (EU basic icon in the configured variant) and
  `data-image-badge-note` (only when `ai_c2pa_verified`) feed theme_base's compact mode: on
  images too narrow for the badges, the toggle shows the basic icon and the layer shows the full
  label with the text and the "verified" line.
- theme_base's `image-badges.js` turns the span into a `<button>` with a tooltip and moves the
  `<img>` (with its `data-ai-badge-*` attributes) into the button. `ai-popover.js` listens to
  `themebase:image-badge-enhanced` (and checks already enhanced buttons on load):
  - `native`: keeps theme_base's tooltip and appends the "verified" line
    (`.ai-transparency__popover-verified`) when `data-ai-badge-verified="1"`;
  - `bs5` (with `window.bootstrap.Popover`): removes the
    tooltip and `aria-describedby` and initialises a Bootstrap 5 popover on the button
    (`trigger: focus`, `placement: top`, `html: true`, content `data-ai-badge-html`). Without the
    Bootstrap API the tooltip stays.

### Optional dependency on theme_base

The listener is registered in `Configuration/Services.yaml` with an `event.listener` tag whose
`event` is the event class name as a string; it does not use `#[AsEventListener]`, and its
constructor depends only on `TransparencyLabelRenderer`. TYPO3's `ListenerProviderPass` takes the
`event` attribute as given and reflects nothing, so the container compiles without theme_base;
the listener is simply never called because nobody dispatches the event.

Verified on t13typovfm (2026-12-16): a `ContainerBuilder` that loads `Services.yaml` with the
theme_base namespace removed from the class loader (`class_exists()` of the event → `false`)
compiles with `ListenerProviderPass` and registers the listener for the event name.

## Page cache

Frontend pages are tagged with `sys_file_metadata_<uid>` of the original file:

| Tagger | When |
|---|---|
| `TransparencyLabelRenderer::addMetaDataCacheTag()` | every `<ai:imageTransparency>` call with a file (also original / unknown images, so a later status change flushes the page), via the request attribute `frontend.cache.collector` (`CacheDataCollectorInterface::addCacheTags()`); nothing without request or collector |
| theme_base's `ImageBadgeService` | every FAL image it renders (the badge path, so `renderBadge()` does not tag itself) |

The DataHandler flushes `<table>_<uid>` on save.
Code that writes the metadata without the DataHandler flushes the tag through
`MetaDataPageCacheFlusher::flush()` → `CacheManager::flushCachesInGroupByTags('pages', …)`:

| Writer | When |
|---|---|
| `ScanCommand` | every 500 records passed to `MetaDataRepository::update()` during the loop, and the rest after the loop (not with `--dry-run`) |
| `RescanController` | after `MetaDataRepository::update()` of the file |

`flush()` retries once when Doctrine DBAL throws `ConnectionLost`. DBAL closes the connection
before it throws (`Connection::handleDriverException()`), so the retry runs on a new connection.
A second `ConnectionLost` is thrown to the caller (`MySQL server has gone away`).

The FAL indexer writes the extractor result itself (`Indexer` → `MetaDataAspect::save()` →
`MetaDataRepository::update()`); the extractor only returns data and cannot flush after the
write. That path is flushed only when `FileMetaDataZeroValuesListener` writes values.

## Console command

| Command | Class | Schedulable |
|---|---|---|
| `ai:scan` | `Command\ScanCommand` (registered in `Configuration/Services.yaml`, tag `console.command`) | yes |

| Command | Parameter | Type | Required/Default | Description |
|---|---|---|---|---|
| `ai:scan` | `--dry-run` | `VALUE_NONE` | optional, off | Analyse only: no metadata is written, no page cache is flushed; "Updated" reports what would change |
| `ai:scan` | `--limit` | `VALUE_REQUIRED` | optional, `0` | Maximum number of images to process, ordered by `sys_file.uid`; `0` = all |

- Selection: `sys_file` with `type = 2` (image) and `missing = 0`; skipped (counted, not an error)
  when the storage is not `Local`, offline, or the file does not exist.
- Per file: `MetaDataRepository::findByFileUid()` (or `createMetaDataRecord()`), the extractor,
  and `update()` only when a value differs.
- Both options combine; there are no mutually exclusive modes.
- Scheduler: the core task "Execute console commands" with `ai:scan`. The rescan button in the
  "AI Metadata" tab runs the same extractor for a single file.

## Database

The extension adds columns to `sys_file_metadata` (`ext_tables.sql`, TCA
`Configuration/TCA/Overrides/101_sys_file_metadata.php`). It has no own tables and registers no
caches. `ai_rescan` is a virtual TCA field (`type => none`, render type `aiRescanButton`) without
a database column.

```mermaid
erDiagram
    sys_file ||--o{ sys_file_metadata : "uid = sys_file_metadata.file"
    sys_file_metadata ||--o{ cache_pages_tags : "tag sys_file_metadata_uid (set by theme_base, flushed here)"
    cache_pages ||--o{ cache_pages_tags : "identifier"

    sys_file {
        int uid PK "core: read by ScanCommand and AiStatisticsRepository"
        int storage "core: storage scope of the dashboard"
        int type "core: 2 = image"
        int missing "core: 0 = present"
        varchar identifier "core: shown in the dashboard inventory"
    }
    sys_file_metadata {
        int uid PK "core"
        int file FK "core: sys_file.uid"
        int tstamp "core: set by MetaDataRepository::update()"
        int ai_status "added: -1 not scanned yet, 0 no AI detected, 1 modified, 2 generated (default -1), read-only in TCA"
        varchar_255 ai_tool "added: tool named in the file, read-only in TCA"
        text ai_description "added: optional remark, popover content"
        int ai_confidence "added: 0-100, read-only in TCA"
        tinyint ai_has_c2pa "added: C2PA manifest present, read-only in TCA"
        tinyint ai_c2pa_verified "added: C2PA manifest verified by c2patool, read-only in TCA"
        varchar_32 ai_detection_source "added: xmp, exif, c2pa or none"
        varchar creator_tool "EXT:filemetadata: filled from the C2PA manifest when empty"
        varchar source "EXT:filemetadata: filled from the C2PA manifest when empty"
    }
    cache_pages {
        varchar identifier PK "core page cache: entries removed by flushCachesInGroupByTags"
    }
    cache_pages_tags {
        varchar identifier "core page cache"
        varchar tag "core page cache: sys_file_metadata_uid"
    }
```

The `cache_pages*` tables exist only with the database cache backend (the default); other backends
store the same entries elsewhere.

## Tests

```bash
ddev exec -d /var/www/html/packages/ai_image_transparency ../../vendor/bin/phpunit -c phpunit.xml
```

`phpunit.xml` bootstraps `../../vendor/autoload.php` of the DDEV project. The listener test is
skipped when theme_base is not installed.
