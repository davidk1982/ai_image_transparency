.. include:: /Includes.rst.txt

.. _command-reference:

=================
Command reference
=================

.. _command-ai-scan:

ai:scan
=======

The FAL indexer runs the detection only for newly indexed or changed files.
:bash:`ai:scan` applies it to all indexed, non-missing images on local, online
storages. A manual classification is never overwritten.

.. code-block:: bash

   # Scan all images and write the metadata
   vendor/bin/typo3 ai:scan

   # Analyse only, write nothing
   vendor/bin/typo3 ai:scan --dry-run

   # Scan the first 500 images (ordered by sys_file uid)
   vendor/bin/typo3 ai:scan --limit=500

.. list-table::
   :header-rows: 1
   :widths: 20 20 20 40

   *  -  Option
      -  Type
      -  Default
      -  Meaning
   *  -  :bash:`--dry-run`
      -  flag (no value)
      -  off
      -  Analyse only: no metadata is written and no page cache is flushed.
         "Updated" reports what would change.
   *  -  :bash:`--limit`
      -  integer (value required)
      -  :bash:`0`
      -  Maximum number of images to process, ordered by :sql:`sys_file.uid`;
         :bash:`0` processes all.

Both options combine: :bash:`--dry-run --limit=100` reports what would change
for the first 100 images. There are no mutually exclusive modes.

What the command does
---------------------

*  Selects the :sql:`sys_file` records of type image that are not marked as
   missing.
*  Skips files on storages that are not of the :php:`Local` driver type or are
   offline, and files that do not exist. They are counted as "Skipped", not as
   errors.
*  Runs the same detection as the indexer and the
   :guilabel:`Read AI metadata now` button, and writes the metadata only when a
   value differs.
*  Flushes the page cache tag :php:`sys_file_metadata_<uid>` of the updated
   records in batches of 500 during the scan and for the rest at the end.
*  Prints a summary: Scanned, Updated, Flagged as AI, Skipped, Errors.

Scheduler
---------

The command is schedulable. Add it in :guilabel:`System > Scheduler` with the
task :guilabel:`Execute console commands` and the command :bash:`ai:scan`,
for example nightly.
