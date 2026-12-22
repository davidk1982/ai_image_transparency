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
      -  -1 unknown, 0 original, 1 modified, 2 generated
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
      -  :php:`xmp`, :php:`exif`, :php:`c2pa`, :php:`none` or :php:`manual`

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
   *  :php:`digitalCapture` → original, confidence 70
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
*  The tool name comes from XMP CreatorTool, EXIF Software, IPTC credit and
   source, the XMP software agents, or the software agents and the claim
   generator of a manifest with a valid signature. Known tools (Midjourney,
   DALL·E, ChatGPT, Stable Diffusion, Adobe Firefly, …) are normalised. The tool is recorded
   for information and never decides the status; values without any letter
   (bare version numbers) are ignored.
*  When the detection is undecided, the stored status is kept.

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
