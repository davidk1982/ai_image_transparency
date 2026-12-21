.. include:: /Includes.rst.txt

.. _installation:

============
Installation
============

.. _requirements:

Requirements
============

*  TYPO3 13.4 LTS
*  PHP 8.2 – 8.4
*  Optional: EXT:theme_base (package :bash:`davidkohr/theme-base`) for the
   automatic image badge
*  Optional: :bash:`c2patool` on the web server for cryptographic C2PA
   verification

Version 1.x of the extension supports TYPO3 11.5, 12.4 and 13.4 from one
codebase. Use it for installations that are not on TYPO3 13 yet.

.. _installation-composer:

Installation with Composer
==========================

.. code-block:: bash

   composer require davidkohr/ai-image-transparency

.. _installation-database:

Update the database
===================

The extension adds columns to :sql:`sys_file_metadata`. Create them with

.. code-block:: bash

   vendor/bin/typo3 extension:setup

or in :guilabel:`Admin Tools > Maintenance > Analyze Database Structure`.

.. _installation-existing-images:

Scan existing images
====================

The FAL indexer runs the detection only for newly indexed or changed files.
Apply it once to all existing images:

.. code-block:: bash

   vendor/bin/typo3 ai:scan

See :ref:`command-reference` for the options.

.. _installation-c2patool:

Optional: c2patool for C2PA verification
========================================

Without :bash:`c2patool` the detection records only whether a C2PA /
Content Credentials manifest is **present**, and the confidence stays at 95
or below, because embedded metadata is a claim, not proof. With the tool the
manifest is verified cryptographically (signature and certificate chain); a
verified manifest sets :guilabel:`C2PA verified` and raises the confidence to
100.

This targets a Linux web server.

#. Download the prebuilt Linux binary of the official Content Authenticity
   Initiative tool from the **contentauth/c2pa-rs** project
   (asset :file:`c2patool-vX.Y.Z-x86_64-unknown-linux-gnu.tar.gz`):
   https://github.com/contentauth/c2pa-rs/releases?q=c2patool
   — tested with version 0.27.4. The old standalone repository
   contentauth/c2patool was archived in December 2024.
#. The binary needs **glibc** (Debian, Ubuntu, RHEL); it does not run on
   musl / Alpine images.
#. Put :bash:`c2patool` on the server :bash:`PATH`, or enter its absolute path
   in :confval:`extconf-c2patoolpath`. An absolute path is recommended,
   because the :bash:`PATH` of php-fpm often lacks :file:`/usr/local/bin`.
#. Optional: require a trusted signing chain with
   :confval:`extconf-c2patrustanchors`. Download the official C2PA Trust
   List from https://github.com/c2pa-org/conformance-public (file
   :file:`trust-list/C2PA-TRUST-LIST.pem`), save it locally and enter the
   absolute file path — a file path, not a URL.

Both the current (:json:`validation_state`) and the legacy
(:json:`validation_status`) output of c2patool are supported. Verification
runs only for files that carry a manifest, so ordinary images cause no
overhead. If the binary is not found, verification is skipped silently.
