.. include:: /Includes.rst.txt

.. _frontend:

========
Frontend
========

Only images whose AI status is :guilabel:`Partially AI-modified` or
:guilabel:`Fully AI-generated` produce output. Original and unknown images
render nothing.

There are two ways to show the label: the ViewHelper in your own templates,
or the automatic image badge for themes that provide an image badge
integration.

.. _frontend-viewhelper:

ViewHelper
==========

The namespace :html:`ai` is registered globally, no namespace import is
needed:

.. code-block:: html

   <ai:imageTransparency image="{file}" />

   <ai:imageTransparency image="{file}" variant="white" />

Arguments:

:html:`image` (required)
   A FAL :php:`File` or :php:`FileReference` (core or Extbase). Anything else
   renders nothing.

:html:`variant` (optional)
   EU icon variant: :php:`black`, :php:`white`, :php:`black-50` or
   :php:`white-50`. Without it the extension configuration
   :confval:`extconf-iconvariant` applies.

The markup comes from the template
:file:`EXT:ai_image_transparency/Resources/Private/Templates/ViewHelper/ImageTransparency.html`.
It is loaded from this fixed path and cannot be overridden by template root
paths.

The stylesheet :file:`Resources/Public/Css/ai-transparency.css` is added to the
page automatically; the script :file:`Resources/Public/JavaScript/ai-popover.js`
is added when there is popover content.

.. _frontend-image-badge:

Image badge
===========

If the theme provides an image badge integration (an event that collects
badges for every rendered FAL image), the extension adds the EU label to it
automatically. No template change and no :html:`<ai:imageTransparency>` call is
needed. Without such an integration, use the ViewHelper.

*  There is no setting to switch the badge off per site. With
   :confval:`extconf-showicon` = 0 no badge is rendered.
*  The badge carries the remark or the standard notice for the theme's badge
   script, plus a "Verified" line for a verified C2PA manifest and the EU basic
   icon for a compact display on narrow images.
*  With :confval:`extconf-popovermode` = :php:`bs5`, the extension's script
   replaces the theme's tooltip with a Bootstrap 5 popover.

The markup comes from the partial :file:`ImageBadges/AiLabel.html`. Override it
in your content element partial folder: the folders of
:typoscript:`lib.contentElement.partialRootPaths` are searched after the
extension's own folder. The badge markup must stay valid inside a link, so it
must not contain interactive elements.

.. _frontend-accessibility:

Accessibility
=============

*  The always-visible EU icon carries the disclosure without interaction
   (:confval:`extconf-showicon`, on by default).
*  The interactive trigger exposes the notice through :html:`aria-label` and
   links the popover through :html:`aria-describedby` and
   :html:`aria-expanded`.
*  The native popover works with the keyboard: :kbd:`Enter`, :kbd:`Space` and
   :kbd:`Esc`.

.. _frontend-page-cache:

Page cache
==========

Saving the metadata in the backend form flushes the cache tag
:php:`sys_file_metadata_<uid>`. The :bash:`ai:scan` command and the
:guilabel:`Read AI metadata now` button write the metadata directly and flush
the same tag themselves. Pages that carry this tag therefore show the new
label without a manual cache flush.

The extension does not set the tag on pages itself. If your templates do not
tag pages with :php:`sys_file_metadata_<uid>`, flush the page cache after a
status change.
