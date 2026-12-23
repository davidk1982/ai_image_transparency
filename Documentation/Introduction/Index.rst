.. include:: /Includes.rst.txt

.. _introduction:

============
Introduction
============

.. _what-it-does:

What does it do?
================

Article 50 of the EU AI Act requires that AI-generated or AI-manipulated images
are disclosed as such. AI Image Transparency adds this information to the TYPO3
file abstraction layer (FAL) and shows it to visitors:

*  Editors mark images as original, partially AI-modified or fully AI-generated
   in the new :guilabel:`AI Metadata` tab of the file metadata.
*  Existing markings in the file (IPTC Digital Source Type in XMP, C2PA
   Content Credentials) are detected automatically and pre-fill the status.
*  The frontend shows the official EU icon for AI-generated or AI-modified
   images, with an optional remark in a popover.

.. _features:

Features
========

*  "AI Metadata" tab on the metadata of image files
*  Automatic detection from EXIF, IPTC, XMP and C2PA presence during FAL indexing
*  Optional cryptographic C2PA verification with the official :bash:`c2patool`
*  Status "no AI detected" after every scan, "not scanned yet" only for files the detection has not read
*  Fluid ViewHelper :html:`<ai:imageTransparency>` for the frontend label
*  Automatic image badge for themes that provide an image badge integration
*  Backend module :guilabel:`File > AI Transparency` with statistics, inventory
   and CSV / JSON export
*  Console command :bash:`ai:scan` for existing images, schedulable
*  Runs standalone, no other extension required
*  Backend in light and dark mode

.. _eu-icons:

EU icons
========

The labels use the official EU icons for labelling AI-generated content,
published by the European Commission (public domain):
https://digital-strategy.ec.europa.eu/en/policies/eu-icons-labelling-ai-generated-content

The icons are used unaltered in shape and proportion; only the SVG
:html:`viewBox` is cropped to the artwork.

.. _support:

Support
=======

For issues, questions or feature requests please use the
`GitHub issue tracker <https://github.com/davidk1982/ai_image_transparency/issues>`__.
