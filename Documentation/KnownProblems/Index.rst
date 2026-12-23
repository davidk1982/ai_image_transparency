.. include:: /Includes.rst.txt

.. _known-problems:

==============
Known problems
==============

.. _known-problems-local-driver:

Only local storages
===================

EXIF, IPTC and XMP are read from a local file path. Images on storages with a
driver other than :php:`Local` (for example cloud storages) are not analysed,
and :bash:`ai:scan` counts them as skipped. They keep their
stored status, :guilabel:`Not scanned yet` by default.

.. _known-problems-indexer-cache:

Page cache after indexing
=========================

When the FAL indexer detects a marking in a new or changed file, TYPO3 saves
the result itself; the extension cannot flush the page cache on that path.
Pages already cached keep the old state until their cache expires or is
flushed. :bash:`ai:scan`, the :guilabel:`Read AI metadata now` button and
saving in the backend form flush the affected pages.

.. _known-problems-c2patool:

c2patool on Alpine
==================

The prebuilt c2patool binary needs glibc and does not run on musl-based
images such as Alpine. Verification is then skipped silently and the
detection records only the presence of a manifest.

.. _known-problems-no-label:

No label in the frontend
========================

Without an image badge integration in the theme there is no automatic badge.
Add
:html:`<ai:imageTransparency image="{file}" />` to the templates that render
images (see :ref:`frontend-viewhelper`). Check also that the status is
:guilabel:`Partially AI-modified` or :guilabel:`Fully AI-generated` and that
:confval:`extconf-showicon` is on.

.. _reporting-issues:

Reporting issues
================

Please report bugs on the
`GitHub issue tracker <https://github.com/davidk1982/ai_image_transparency/issues>`__
and include:

*  TYPO3 version
*  PHP version
*  ai_image_transparency version
*  c2patool version, if used
*  Steps to reproduce the issue
*  Error messages or logs
