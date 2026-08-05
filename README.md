# AI Image Transparency

TYPO3 extension for **EU AI Act (Article 50)** transparency of AI-generated and
AI-modified images. It lets editors label images in FAL, detects existing metadata
automatically, and renders the official EU disclosure label in the frontend.

- **Composer:** `davidkohr/ai-image-transparency`
- **Extension key:** `ai_image_transparency`

## Compatibility

Runs on TYPO3 **v11.5, v12.4 and v13.4** from a single codebase
(`typo3/cms-core: ^11.5 || ^12.4 || ^13.4`), PHP **7.4–8.4**.

| TYPO3 | PHP | Status |
|---|---|---|
| 11.5 LTS | 7.4 – 8.3 | Supported — tested live (DDEV) |
| 12.4 LTS | 8.1 – 8.4 | Supported |
| 13.4 LTS | 8.2 – 8.4 | Supported — backend module verified |

Cross-version differences are handled internally, so the same package works on all
three without configuration:

- **Backend module registration** — `Configuration/Backend/Modules.php` on v12/v13;
  `ExtensionManagementUtility::addModule()` in `ext_tables.php` on v11.
- **Database queries** — the QueryBuilder is executed via `executeQuery()` on v12/v13
  (Doctrine DBAL 3) and `execute()` on v11 (DBAL 2), selected at runtime.
- **Module rendering** — `ModuleTemplate::renderResponse()` on v13; the deprecated
  `setContent()` / `renderContent()` path on v11/v12.
- **UI styling** — the module UI ships self-contained CSS and does not depend on the
  backend Bootstrap version (BS4 on v11, BS5 on v12.4+).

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
(or the localized notice as fallback) in a popover. Markup comes from an
overridable Fluid template (`Resources/Private/Templates/ViewHelper/`).

## Configuration

Extension settings (`ext_conf_template.txt` → Extension Configuration):

| Setting | Values | Default | Purpose |
|---|---|---|---|
| `popoverMode` | `native` \| `bs4` \| `bs5` | `native` | Popover mechanism (no auto Bootstrap detection) |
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
   trusted root. Download the official **C2PA Trust List** from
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
