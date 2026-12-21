.. include:: /Includes.rst.txt

.. _backend-module:

==============
Backend module
==============

The module :guilabel:`File > AI Transparency` is placed after the file list
and is available to every backend user who has access to it (module access
:php:`user`). It uses the TYPO3 backend form and colour tokens, so it follows
the light and dark backend mode.

.. _backend-module-scope:

Storage scope
=============

The module shows only images of file storages the backend user may access.
Selecting a storage in the file tree on the left restricts all numbers and
lists to that storage.

.. _backend-module-overview:

Overview
========

Key figures: total images, AI images, images with C2PA, verified images,
manually labelled images and unknown images. A donut chart shows the status
distribution, a table the detection sources.

.. _backend-module-inventory:

AI inventory
============

The tab :guilabel:`AI inventory` lists the flagged images only (status
:guilabel:`Partially AI-modified` or :guilabel:`Fully AI-generated`), 25 per
page, with thumbnail, status, tool, confidence, C2PA flags, detection source
and an :guilabel:`Edit` link to the metadata form.

Filters:

*  :guilabel:`Status` — all flagged, AI-generated or AI-modified
*  :guilabel:`Source` — the detection sources that occur among flagged images
*  :guilabel:`Min. confidence` — 0 – 100
*  :guilabel:`verified only` — only images with a verified C2PA manifest

.. _backend-module-export:

Export
======

:guilabel:`Export CSV` and :guilabel:`Export JSON` download the filtered
inventory (at most 10 000 records) as :file:`ai-inventory.csv` or
:file:`ai-inventory.json`. Columns / keys: file, status, tool, confidence,
C2PA present, verified, source.
