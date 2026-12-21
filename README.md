# AI Image Transparency

TYPO3 extension for **EU AI Act (Article 50)** transparency of AI-generated and
AI-modified images. It lets editors label images in FAL, detects existing metadata
automatically, and renders the official EU disclosure label in the frontend.

- **Composer:** `davidkohr/ai-image-transparency`
- **Extension key:** `ai_image_transparency`
- **Manual:** TYPO3 documentation in [`Documentation/`](Documentation/Index.rst)

## Compatibility

Version 2.x runs on TYPO3 **v13.4** (`typo3/cms-core: ^13.4`), PHP **8.2–8.4**.

| Version | TYPO3 | PHP |
|---|---|---|
| 2.x | 13.4 LTS | 8.2 – 8.4 |
| 1.x | 11.5 / 12.4 / 13.4 LTS | 7.4 – 8.4 |

Version 1.x supports TYPO3 v11.5, v12.4 and v13.4 from a single codebase. Use it for
installations that are not on TYPO3 13 yet.

The backend module uses the TYPO3 backend form and button classes and the backend
colour tokens, so it follows the light and dark backend mode.

## Features

### Backend metadata (Phase 1)
Extends `sys_file_metadata` (images only) with an "AI Metadata" tab:

- `ai_status` — Original / AI-modified / AI-generated / unknown
- `ai_tool` — free-text AI tool name
- `ai_description` — optional remark

### Automatic detection (Phase 1.1)
Reads EXIF / IPTC / XMP and C2PA presence during FAL indexing and pre-fills the
status. Adds `ai_confidence`, `ai_has_c2pa` and `ai_detection_source`. Manually
set values are never overwritten.

### Frontend notice (Phase 2)
A single ViewHelper is the only public frontend interface. The `ai` namespace is
registered globally (in `ext_localconf.php`), so no `{namespace}` import is needed:

```html
<ai:imageTransparency image="{file}" />
```

The `image` argument accepts a FAL `File` or `FileReference` (core or Extbase).
Only images flagged as AI-generated or AI-modified produce output. The
always-visible EU icon carries the disclosure; a click reveals `ai_description`
(or the localized notice as fallback) in a popover. Markup comes from the Fluid
template `Resources/Private/Templates/ViewHelper/ImageTransparency.html`, which is
loaded from this fixed path and cannot be overridden by template root paths.

### Image badge with EXT:theme_base (optional)
When `EXT:theme_base` is installed, the EU label is also added automatically as an
**image badge** to every FAL image rendered with `f:image`, `f:media`, `aavhs:image` or
`aavhs:media` — no template changes and no `<ai:imageTransparency>` call needed. The
badge sits in the bottom-right corner of the image, in one row with theme_base's
copyright badge: `© [AI label]` (the AI label in the corner, the © to its left).

- Only images with `ai_status` = AI-generated or AI-modified get the badge; there is no
  setting to switch it off per site (the disclosure is always on). With `showIcon = 0`
  no badge is rendered (the icon is the badge).
- The theme_base script turns the badge into a button with a tooltip that shows
  `ai_description` (or the localized notice). A verified C2PA manifest adds the
  "verified" line to the tooltip. With `popoverMode = bs5` the tooltip is replaced by a
  Bootstrap 5 popover.
- Opt out per image with the CSS class `no-image-badges` (theme_base).
- Markup: partial `ImageBadges/AiLabel.html`. A theme overrides it in its content
  element partial folder (`lib.contentElement.partialRootPaths`), next to theme_base's
  `ImageBadges/Copyright.html`.

theme_base is only a `suggest`; without it the extension works as before.

### Page cache
Pages that show an image carry the cache tag `sys_file_metadata_<uid>` (set by
theme_base). Saving the metadata in the backend flushes it through the DataHandler. The
`ai:scan` command and the "read AI metadata now" button write the metadata without the
DataHandler and flush the tag themselves, so the label appears or disappears without a
manual cache flush.

## Console command `ai:scan`

The FAL indexer runs the detection only for newly indexed files. `ai:scan` applies it to
all indexed, non-missing images on local, online storages. A manual classification
(`ai_detection_source = manual`) is never overwritten.

```bash
# Scan all images and write the metadata
vendor/bin/typo3 ai:scan

# Analyse only, write nothing
vendor/bin/typo3 ai:scan --dry-run

# Scan the first 500 images (ordered by sys_file uid)
vendor/bin/typo3 ai:scan --limit=500
```

| Command | Parameter | Required/Default | Meaning |
|---|---|---|---|
| `ai:scan` | `--dry-run` | optional, flag (off) | Analyse only; no metadata is written and no page cache is flushed |
| `ai:scan` | `--limit` | optional, `0` | Maximum number of images to process; `0` = all |

Both options combine: `--dry-run --limit=100` reports what would change for the first 100
images. The command is schedulable: add it in the Scheduler with the task "Execute
console commands" (`ai:scan`), e.g. nightly.

## Configuration

Extension settings (`ext_conf_template.txt` → Extension Configuration). They are system-wide on
purpose and apply to every site, the backend module and the `ai:scan` command,
so they are not Site Settings:

| Setting | Values | Default | Purpose |
|---|---|---|---|
| `popoverMode` | `native` \| `bs5` | `native` | Popover mechanism (no auto Bootstrap detection) |
| `iconVariant` | `black` \| `white` \| `black-50` \| `white-50` | `black` | Default EU icon variant |
| `showIcon` | `0` \| `1` | `1` | Show the EU icon |
| `c2patoolPath` | string | `/usr/local/bin/c2patool` | Absolute path to the c2patool binary (see below) |
| `c2paTrustAnchors` | string | *(empty)* | Optional PEM trust-anchor list for C2PA |

## C2PA verification (optional)

Detection normally records only the **presence** of a C2PA / Content Credentials
manifest (`ai_has_c2pa`) and caps confidence at 95, because embedded metadata is a
claim, not proof. If the official **c2patool** is available, the extension additionally
**verifies the manifest cryptographically** (signature + certificate chain). A verified
manifest sets `ai_c2pa_verified` and raises `ai_confidence` to **100**.

This is entirely optional — without the binary, detection silently falls back to the
presence-only behaviour.

This targets a **Linux web server** (the usual TYPO3 hosting). Other operating systems
are out of scope here.

**Which tool:** the official Content Authenticity Initiative CLI, `c2patool`, from the
**`contentauth/c2pa-rs`** project (tested with **v0.27.4**). It is *not* any similarly
named tool. Note: the old standalone `contentauth/c2patool` repository was archived in
December 2024 — use `c2pa-rs`.

1. Download the prebuilt **Linux** binary (asset
   `c2patool-vX.Y.Z-x86_64-unknown-linux-gnu.tar.gz`) from
   <https://github.com/contentauth/c2pa-rs/releases?q=c2patool> and unpack it. Needs
   **glibc** (the standard on Debian/Ubuntu/RHEL) — it will not run on musl/Alpine images.
2. Put `c2patool` on the server `PATH`, or set **`c2patoolPath`** to its absolute path
   in the extension configuration.
3. (Optional) Set **`c2paTrustAnchors`** to require the signing chain to lead to a
   trusted root. c2patool then runs with its `trust` subcommand (`--trust_anchors`),
   and only a manifest with a trusted signing certificate counts as verified. Download the official **C2PA Trust List** from
   <https://github.com/c2pa-org/conformance-public> (file `trust-list/C2PA-TRUST-LIST.pem`;
   the old `contentcredentials.org/trust/anchors.pem` interim list is retired), save it
   locally, and enter that **absolute file path** (e.g.
   `/usr/local/lib/c2patool/trust/C2PA-TRUST-LIST.pem`) — a file path, not a URL.

The output format is auto-detected, so both current (`validation_state`) and legacy
(`validation_status`) c2patool versions work.

Verification only runs for files that actually carry a manifest (gated on presence), so
it adds no overhead for ordinary images and for the `ai:scan` command.

## Accessibility

The interactive trigger exposes the disclosure via `aria-label`, associates the
popover via `aria-describedby` / `aria-expanded`, and the native popover is
operable by keyboard (Enter / Space / Escape). The always-visible EU icon
(`showIcon`, on by default) carries the disclosure without interaction.

## EU icons

The disclosure labels use the official EU icons for labelling AI-generated
content, published by the European Commission (public domain):

<https://digital-strategy.ec.europa.eu/en/policies/eu-icons-labelling-ai-generated-content>

The icons are used unaltered in shape and proportion; only the SVG `viewBox` is
cropped to the artwork so the graphic fills the space it needs.
