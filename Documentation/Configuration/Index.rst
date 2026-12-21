.. include:: /Includes.rst.txt

.. _configuration:

=============
Configuration
=============

The settings are made in
:guilabel:`Admin Tools > Settings > Extension Configuration > ai_image_transparency`.
They are system-wide on purpose: they apply to every site, to the backend
module and to the :bash:`ai:scan` command, and are therefore not Site Settings.

Invalid values fall back to the defaults.

.. _configuration-frontend:

Frontend
========

.. confval:: popoverMode
   :name: extconf-popovermode
   :type: options (:php:`native`, :php:`bs5`)
   :Default: :php:`native`

   How the optional remark (:sql:`ai_description`) is shown.

   :php:`native`
      A small bundled script, no Bootstrap needed.

   :php:`bs5`
      A Bootstrap 5 popover. Needs the Bootstrap 5 JavaScript API
      (:js:`window.bootstrap.Popover`) on the page; without it the native
      behaviour stays.

   There is no automatic Bootstrap detection. The former value :php:`bs4`
   was removed and falls back to :php:`native`.

.. confval:: iconVariant
   :name: extconf-iconvariant
   :type: options (:php:`black`, :php:`white`, :php:`black-50`, :php:`white-50`)
   :Default: :php:`black`

   Default variant of the EU icon. The ViewHelper argument
   :html:`variant` overrides it per call.

.. confval:: showIcon
   :name: extconf-showicon
   :type: boolean
   :Default: 1

   Shows the EU transparency icon. With :php:`0` the theme_base image badge is
   not rendered either, because the icon is the badge.

.. _configuration-c2pa:

C2PA verification
=================

See :ref:`installation-c2patool` for installing the tool.

.. confval:: c2patoolPath
   :name: extconf-c2patoolpath
   :type: string
   :Default: :file:`/usr/local/bin/c2patool`

   Path to the :bash:`c2patool` binary. An absolute path is recommended; a bare
   name works only if it is on the server :bash:`PATH`. When the binary is not
   found, verification is skipped and the detection falls back to
   presence-only.

.. confval:: c2paTrustAnchors
   :name: extconf-c2patrustanchors
   :type: string
   :Default: (empty)

   Absolute path to a **local** :file:`.pem` file of trusted C2PA root and
   subordinate CA certificates, for example
   :file:`/usr/local/lib/c2patool/trust/C2PA-TRUST-LIST.pem`.

   When set, c2patool runs as
   :bash:`c2patool <file> --detailed trust --trust_anchors <list>`, and a
   manifest counts as verified only if its signing certificate chains to one of
   the anchors. When empty, any valid signature counts as verified.
