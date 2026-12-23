.. include:: /Includes.rst.txt

.. _editors:

===========
For editors
===========

.. _editors-ai-metadata-tab:

The "AI Metadata" tab
=====================

Open the metadata of an image in :guilabel:`File > Filelist` (or via the
button :guilabel:`Edit metadata` in the backend module). Image files have an additional
tab :guilabel:`AI Metadata`. Other file types do not show it.

AI status
   The value that drives everything. It is set by the detection and is
   read-only:

   *  :guilabel:`Not scanned yet` (default, value -1)
   *  :guilabel:`No AI detected` (0): the file was scanned and the detection
      found no AI generation or modification
   *  :guilabel:`Partially AI-modified` (1)
   *  :guilabel:`Fully AI-generated` (2)

   Only :guilabel:`Partially AI-modified` and :guilabel:`Fully AI-generated`
   produce a label in the frontend.

AI tool
   Name of the tool named in the file, set by the detection and read-only.

Remark
   Optional text, for example what was changed. It is shown in the popover of
   the frontend label; without a remark the popover shows the standard notice.
   The remark is never mandatory.

The following fields are filled by the detection and are read-only:

Detection source
   Where the decisive signal came from: :php:`xmp`, :php:`exif`, :php:`c2pa`,
   or :php:`none`.

Detection confidence (%)
   0 – 100. 95 at most without a verified C2PA manifest, 100 with one.

Content Credentials (C2PA) present
   A C2PA manifest was found in the file.

Content Credentials (C2PA) verified
   The manifest was verified cryptographically with c2patool (see
   :ref:`installation-c2patool`).

.. _editors-read-now:

Read AI metadata now
====================

The button :guilabel:`Read AI metadata now` at the end of the tab runs the
detection for this one file at once, saves the result and flushes the cached
frontend pages that show the image. A message confirms the result. You need
access to the file storage of the image.
