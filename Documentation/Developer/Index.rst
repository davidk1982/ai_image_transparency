.. include:: /Includes.rst.txt

.. _developer:

=================
Developer corner
=================

Namespace: :php:`DavidKohr\AiImageTransparency`

.. _developer-database:

Database
========

The extension adds columns to :sql:`sys_file_metadata` and has no tables of its
own:

.. list-table::
   :header-rows: 1
   :widths: 30 25 45

   *  -  Column
      -  Type
      -  Meaning
   *  -  :sql:`ai_status`
      -  int, default -1
      -  -1 not scanned yet, 0 no AI detected, 1 modified, 2 generated
   *  -  :sql:`ai_tool`
      -  varchar(255)
      -  AI tool name
   *  -  :sql:`ai_description`
      -  text
      -  Optional remark, popover content
   *  -  :sql:`ai_confidence`
      -  int, default 0
      -  Detection confidence 0 – 100
   *  -  :sql:`ai_has_c2pa`
      -  tinyint
      -  C2PA manifest present
   *  -  :sql:`ai_c2pa_verified`
      -  tinyint
      -  C2PA manifest verified by c2patool
   *  -  :sql:`ai_detection_source`
      -  varchar(32)
      -  :php:`xmp`, :php:`exif`, :php:`c2pa` or :php:`none`

The field :sql:`ai_rescan` (the button) is a virtual TCA field of type
:php:`none` without a database column.

.. _developer-detection:

Detection
=========

:php:`Resource\AiMetadataExtractor` is registered as FAL metadata extractor for
image files on storages of the :php:`Local` driver. It is also used by
:bash:`ai:scan` and the :guilabel:`Read AI metadata now` button.
:php:`Service\MetadataDetectionService` combines the parsers for EXIF, IPTC,
XMP and C2PA presence:

*  The status is decided by the IPTC Digital Source Type in XMP:

   *  :php:`compositeWithTrainedAlgorithmicMedia` or
      :php:`compositeSynthetic` → partially AI-modified, confidence 90
   *  :php:`trainedAlgorithmicMedia` → fully AI-generated, confidence 90
   *  :php:`digitalCapture` → no AI, confidence 70
   *  other values (for example :php:`algorithmicMedia`,
      :php:`digitalCreation`) → undecided

*  When the status is decided, a present C2PA manifest adds 5 to the
   confidence, capped at 95, and a cryptographically verified manifest raises
   it to 100 and sets the source to :php:`c2pa`.
*  When XMP does not decide the status and c2patool reports a valid signature,
   the Digital Source Types of the manifest actions (:php:`c2pa.actions` and
   :php:`c2pa.actions.v2`) decide it with the same mapping, and the source is
   :php:`c2pa`. An AI generation outranks an AI modification, which outranks
   a capture. The confidence is 100 for a verified manifest, otherwise the
   mapped value (90 or 70). Without c2patool, or with an invalid signature,
   the presence of a manifest alone does not decide the status.
*  When the image data changed after signing (for example cropped or saved
   again), c2patool reports the manifest as invalid. If the claim signature is
   valid and every failure concerns only the image data
   (:php:`assertion.dataHash.*`, :php:`assertion.boxesHash.*`,
   :php:`assertion.bmffHash.*`), the certificate
   (:php:`signingCredential.untrusted`) or the timestamp (:php:`timeStamp.*`),
   the claim counts as intact: its Digital Source Types decide the status with
   a confidence of at most 80, the manifest is not verified. A changed
   assertion (for example :php:`assertion.hashedURI.mismatch`) makes the
   manifest unusable.
*  An AI generation made from an input image counts as partially
   AI-modified, although the manifest declares :php:`trainedAlgorithmicMedia`
   (image-to-image, for example a portrait photo restyled by Google Gemini or
   ChatGPT). This applies when the manifest has an ingredient with the
   relationship :php:`inputTo` or :php:`parentOf` that has no manifest of its
   own, or whose manifest is not a pure AI generation. The ingredient chain is
   followed through the manifests of the file; a chain that starts with an AI
   generation without input image stays fully AI-generated.
*  The tool name comes from XMP CreatorTool, EXIF Software, IPTC credit and
   source, the XMP software agents, or the software agents and the claim
   generator of a manifest with a valid signature. Known tools (Midjourney,
   DALL·E, ChatGPT, Stable Diffusion, Adobe Firefly, …) are normalised. The tool is recorded
   for information and never decides the status; values without any letter
   (bare version numbers) are ignored.
*  When the detection is undecided for a readable file, the status is 0
   (no AI detected) with confidence 0. Only a file that cannot be read keeps
   its stored values; -1 therefore means "not scanned yet".
*  The detection overwrites status, tool, confidence and the C2PA flags on
   every run; these fields are read-only in the form.
*  From a manifest with a valid signature the extractor also fills two fields
   of EXT:filemetadata, but only when they are empty in the stored record and
   in the results of the extractors that ran before (for example
   EXT:extractor):

   *  :sql:`creator_tool`: the software agent of the manifest actions,
      otherwise the claim generator, for example :php:`ChatGPT`
   *  :sql:`source`: the same name and the organisation that signed the
      manifest, for example :php:`ChatGPT (OpenAI)`; known vendors are
      normalised (:php:`OpenAI OpCo, LLC` → :php:`OpenAI`)

   The values are only filled, never cleared or overwritten, and only when the
   columns exist in the TCA. :sql:`creator`, :sql:`publisher` and
   :sql:`copyright` are not filled: an AI tool is not an author, and the
   manifest makes no statement about rights.
*  The extractor runs after EXT:extractor (execution priority 10, EXT:extractor
   50), and EXT:extractor wins for the same field.
*  The core FAL indexer removes values that are 0 or empty from the
   extractor result (:php:`ExtractorService::extractMetaData()` ends with
   :php:`array_filter()`). The extractor therefore keeps these values of the
   AI fields per file in :php:`Resource\ExtractedZeroValues`, and
   :php:`EventListener\FileMetaDataZeroValuesListener` writes them after
   :php:`AfterFileMetaDataCreatedEvent` / :php:`AfterFileMetaDataUpdatedEvent`
   and flushes the page cache of the record. Without it a new image without
   AI would keep -1, and a replaced file would keep the AI status, C2PA flags
   and tool of the previous file. :bash:`ai:scan` and the button write
   directly and do not need it.

.. _developer-c2pa:

C2PA verification
=================

:php:`Service\C2paVerificationService` implements
:php:`Service\C2paVerifierInterface` (bound in :file:`Configuration/Services.yaml`)
and calls :bash:`c2patool <file> --detailed`, with a trust-anchor list
:bash:`c2patool <file> --detailed trust --trust_anchors <list>`. The timeout is
20 seconds. Bind your own implementation of the interface in your
:file:`Services.yaml` to replace it.

.. _developer-image-badge:

Optional image badge integration
================================

An event listener in :file:`Classes/EventListener/` adds the badge
:php:`ai-transparency` with priority 100 to an image badge collection event of
the theme. It is registered in :file:`Configuration/Services.yaml` with the
event class name as a string, so the service container also compiles when the
event class does not exist; the listener is then simply never called.

Rendering of both the ViewHelper and the badge is done by
:php:`Service\TransparencyLabelRenderer`.

.. _developer-tests:

Tests
=====

The unit tests run with the test tools of the TYPO3 project root (PHPUnit 10):

.. code-block:: bash

   vendor/bin/phpunit -c packages/ai_image_transparency/phpunit.xml

The tests of the image badge listener are skipped when the event class is not
available.
