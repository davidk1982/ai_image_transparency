.. include:: /Includes.rst.txt

.. _frontend:

========
Frontend
========

Only images whose AI status is :guilabel:`Partially AI-modified` or
:guilabel:`Fully AI-generated` produce output. Original and unknown images
render nothing.

There are two ways to show the label: the ViewHelper in your own templates,
or the automatic image badge with EXT:theme_base.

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

Image badge with EXT:theme_base
===============================

When EXT:theme_base is installed, the EU label is added automatically as an
image badge to every FAL image rendered with :html:`f:image`, :html:`f:media`,
:html:`aavhs:image` or :html:`aavhs:media`. No template change and no
:html:`<ai:imageTransparency>` call is needed.

*  The badge sits in the bottom-right corner, in one row with theme_base's
   copyright badge: the AI label in the corner, the © to its left.
*  There is no setting to switch the badge off per site. With
   :confval:`extconf-showicon` = 0 no badge is rendered.
*  Opt out for a single image with the CSS class :html:`no-image-badges`
   (provided by theme_base).
*  theme_base turns the badge into a button with a tooltip that shows the
   remark or the standard notice; a verified C2PA manifest adds a "Verified"
   line. With :confval:`extconf-popovermode` = :php:`bs5` the tooltip is
   replaced by a Bootstrap 5 popover.
*  On images too narrow for the badges, theme_base's compact mode shows the
   EU basic icon and opens the full label on demand.

The markup comes from the partial :file:`ImageBadges/AiLabel.html`. Override it
in your content element partial folder — the folders of
:typoscript:`lib.contentElement.partialRootPaths` are searched after the
extension's own folder, the same place where theme_base's
:file:`ImageBadges/Copyright.html` is overridden. The badge markup must stay
valid inside a link, so it must not contain interactive elements.

EXT:theme_base is only suggested. Without it the extension works as before and
the badge simply does not appear.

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

Pages that show an image carry the cache tag :php:`sys_file_metadata_<uid>`
(set by EXT:theme_base). Saving the metadata in the backend form flushes it.
The :bash:`ai:scan` command and the :guilabel:`Read AI metadata now` button
write the metadata directly and flush the tag themselves, so the label
appears or disappears without a manual cache flush.
