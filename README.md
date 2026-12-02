# ILIAS Top Banner Plugin
This plugin for ILIAS LMS will add an optional top banner to all pages and courses.
Sub-pages of a course will display the course top banner as well.

Copyright (c) 2026 Roberto Pasini <bonjour@kalamun.net>
GPLv3, see LICENSE

Author: Roberto Pasini <bonjour@kalamun.net>

## Install

From the ILIAS root directory (ILIAS 11 serves plugins from `public/Customizing`):

```
mkdir -p public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook
cd public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook
git clone https://github.com/kalamun/ILIAS-TopBanner-Plugin.git TopBanner
```

Then rebuild the autoloader/artifacts and update/activate the plugin
(`composer du`, `php cli/setup.php build`, `php cli/setup.php update`,
or Administration > Extending ILIAS > Plugins).

## Requirements
This plugin requires ILIAS 11.x (checked against ILIAS 11.5, PHP 8.3).

## Compatibility

| Plugin version | ILIAS | Branch / tag |
|----------------|-------|--------------|
| 1.5.x          | 11.x  | `ilias11`    |
| 1.4.x          | 10.x  | tag `ilias10-base` |

### ILIAS 11 notes
- The UI hook points used by the plugin are unchanged in ILIAS 11:
  `template_get` on `components/ILIAS/Container/tpl.container_page.html`,
  `template_show` on the whole page, and `modifyGUI` with `sub_tabs`.
- Images are stored as non-repository `ilObjFile` objects (IRSS), as in ILIAS 10.
- Cohabits with the DciSkin UI hook plugin (`xdciskin`): its `apply_cover`
  step moves the `.dci-cover` banner into the course cover area, and it
  loads the Splide library used by the image carousel.

## Banner files, deletion, copy and uninstall

The banner images are non-repository file objects (`ilObjFile`, IRSS). They
are cleaned up as follows:
- replacing or deleting an image in the form, or replacing images by a ZIP
  import, deletes the previous file, unless another language or another
  container still uses it;
- deleting a container for good (not while it is in the trash) deletes its
  banner rows and files, and copying a container copies its banner (new
  files). Both rely on the `components/ILIAS/ILIASObject` events declared in
  `plugin.xml` (`beforeDeletion`, `cloneObject`), which ILIAS 11 delivers to
  any plugin through `ilTopBannerPlugin::handleEvent()`. The event handling
  artifact must be rebuilt after installing or updating the plugin
  (`php cli/setup.php build`); without it, nothing is cleaned or copied;
- Administration > Extending ILIAS > Plugins > Top Banner > Configure has a
  "Clean up orphaned banners" button (administrators, POST with CSRF token)
  that removes the banners of containers that no longer exist (deleted while
  the plugin was inactive, or before the event listener was built) and their
  files;
- uninstalling the plugin deletes all banner files and drops the
  `xtopbanner_lang` table (`afterUninstall()`).

## Changelog

### 1.5.2
- TOP-07: banner image files no longer stay orphaned. Replacing or removing an
  image in the form always stores a new file and deletes the old one, unless
  another row (other language, other container) still references it; the ZIP
  import follows the same rule. A container deleted for good deletes its banner
  rows and files (ILIAS event `beforeDeletion`, listener declared in the new
  `plugin.xml`; needs `setup build` to rebuild the event artifact). New
  administrator button in the plugin configuration to clean up the rows and
  files of containers that no longer exist. `afterUninstall()` deletes the
  files and the `xtopbanner_lang` table.
- Container copy: the banner is now copied with the container (ILIAS event
  `cloneObject`, new files, same listener). Without the rebuilt event artifact
  the banner is not copied: use "Export banners" / "Import banners".
- TOP-06: ZIP import refuses entries larger than 10 MB, a manifest larger than
  5 MB and more than 100 MB of images in total; titles are truncated to the
  column length (255); any exception during the import is caught and reported
  instead of ending on an error page.
- TOP-05: export/import only load the container nodes of the subtree, and the
  export only checks the `write` access of containers that have a banner.
- No ilCtrl change (no new `@ilCtrl_*` annotation); the event artifact must
  be rebuilt (`php cli/setup.php build`), the plugin updated (language file).

### 1.5.1
- TOP-04: banner images are no longer served by a full ILIAS request that
  writes to the database on every view (`ilObjFile::sendFile()` incremented
  the download counter and rewrote `object_data`/`file_data`). They are now
  delivered through IRSS signed delivery URLs (`deliver.php`, stable for about
  an hour so the browser cache is used); the read-only `downloadFile` command
  (access check `read`, key whitelist, `ETag` + `Cache-Control`, `304`) stays
  as fallback and for the form preview.
- TOP-02: `save` and `importBanners` only accept POST requests carrying the
  ILIAS CSRF token (`ilCtrlSecurityInterface`, form actions built with
  `getFormActionByClass()`). ilCtrl's security artifact must be rebuilt after
  the update (`php cli/setup.php build`).
- TOP-03: the banner is only rendered when the user has `read` access on the
  container.
- TOP-01 (low part): uploaded and imported banner images are checked on their
  content (finfo + getimagesize); only png/jpg/gif/webp are accepted, SVG is
  refused.
