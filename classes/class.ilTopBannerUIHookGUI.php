<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

/**
 * Top Banner UI Hook
 * - Adds a "Top Banner" sub-tab under the "Content" tab of container
 *   objects (course, group, category, folder, repository root) for users
 *   with write access.
 * - Renders the configured banner above the object's content list.
 */
class ilTopBannerUIHookGUI extends ilUIHookPluginGUI
{
    protected const CONTAINER_TPL_ID = "components/ILIAS/Container/tpl.container_page.html";

    protected const CONTENT_TAB_ID = "view_content";

    /**
     * Marker query parameter that toggles the embedded Top Banner form on
     * the container's own (real) Settings page, so that page's genuine
     * tabs/sub-tabs stay visible. A separate page reached via
     * ilUIPluginRouterGUI cannot show them: it lives in a different ilCtrl
     * call stack than the object's own GUI, so that GUI's tab-building code
     * (which itself calls ilCtrl to build links) has no valid path back and
     * throws ilCtrlException.
     */
    protected const MARKER_PARAM = "xtb_show";

    protected ilCtrlInterface $ctrl;
    protected ilAccessHandler $access;

    public function __construct()
    {
        global $DIC;
        $this->ctrl = $DIC->ctrl();
        $this->access = $DIC->access();
    }

    /**
     * Resolved from the object's actual type at $_GET["ref_id"], not from
     * ilCtrl's "current cmd class": on the Content tab, ILIAS renders several
     * sub-blocks (e.g. a consultation-hours calendar block) as part of the
     * page, and each one changes ilCtrl's cmd class as a side effect of its
     * own rendering, leaving it pointing at whichever block rendered last
     * rather than at the container's own GUI class.
     */
    protected function getContainerType() : ?string
    {
        $ref_id = (int) ($_GET["ref_id"] ?? 0);
        if ($ref_id <= 0) {
            return null;
        }

        $type = ilObject::_lookupType($ref_id, true);
        return in_array($type, ilTopBannerData::CONTAINER_GUI_CLASSES, true) ? $type : null;
    }

    /**
     * Current request URI as an absolute path, with the marker parameter
     * added or removed.
     */
    protected function buildUrl(bool $with_marker) : string
    {
        $uri = (string) ($_SERVER["REQUEST_URI"] ?? "");
        $parts = parse_url($uri);
        $path = $parts["path"] ?? "/ilias.php";

        $query = [];
        if (!empty($parts["query"])) {
            parse_str($parts["query"], $query);
        }
        unset($query[self::MARKER_PARAM]);
        if ($with_marker) {
            $query[self::MARKER_PARAM] = "1";
        }

        return $path . "?" . http_build_query($query);
    }

    public function modifyGUI(string $a_comp, string $a_part, array $a_par = []) : void
    {
        if ($a_part !== "sub_tabs") {
            return;
        }

        if (!$this->getContainerType()) {
            return;
        }

        $tabs = $a_par["tabs"] ?? null;
        if (!$tabs instanceof ilTabsGUI) {
            return;
        }

        // Only add our sub-tab while the "Content" tab is the active top-level tab
        if ($tabs->getActiveTab() !== self::CONTENT_TAB_ID) {
            return;
        }

        $ref_id = (int) ($_GET["ref_id"] ?? 0);
        if ($ref_id <= 0 || !$this->access->checkAccess("write", "", $ref_id)) {
            return;
        }

        // Unlike "Settings", the "Content" tab has no other sub-tabs of its own,
        // and ilTabsGUI hides the whole sub-tab bar unless it has more than one
        // entry, so without this our lone sub-tab would never be rendered.
        $tabs->setForcePresentationOfSingleTab(true);

        $tabs->addSubTab("topbanner", $this->getPluginObject()->txt("tab_title"), $this->buildUrl(true));

        if (isset($_GET[self::MARKER_PARAM])) {
            $tabs->activateSubTab("topbanner");
        }
    }

    public function getHTML(string $a_comp, string $a_part, array $a_par = []) : array
    {
        if ($a_part === "template_get" && ($a_par["tpl_id"] ?? "") === self::CONTAINER_TPL_ID) {
            $type = $this->getContainerType();
            $ref_id = (int) ($_GET["ref_id"] ?? 0);

            if ($type && $ref_id > 0) {
                $obj_id = (int) ilObject::_lookupObjId($ref_id);
                if ($obj_id > 0) {
                    $banner = $this->renderBanner($ref_id, $obj_id);
                    if ($banner !== "") {
                        return ["mode" => ilUIHookPluginGUI::PREPEND, "html" => $banner];
                    }
                }
            }
        }

        if ($a_part === "template_show" && !empty($a_par["html"])) {
            $html = (string) $a_par["html"];

            if (isset($_GET[self::MARKER_PARAM])) {
                $type = $this->getContainerType();
                $ref_id = (int) ($_GET["ref_id"] ?? 0);

                if ($type && $ref_id > 0 && $this->access->checkAccess("write", "", $ref_id)) {
                    $embedded = $this->renderEmbeddedForm($ref_id);
                    if ($embedded !== "") {
                        // The "template_show" html for this hook point is not just the
                        // settings form: it is the whole mainspacekeeper block, including
                        // header, tabs and sub-tabs. Only the inner #ilContentContainer
                        // holds the actual settings content, so splice just that out
                        // instead of replacing everything (which would also remove the
                        // tabs/sub-tabs we want to keep visible).
                        $spliced = $this->spliceContentContainer($html, $embedded);
                        if ($spliced !== null) {
                            return ["mode" => ilUIHookPluginGUI::REPLACE, "html" => $spliced];
                        }
                        // Fallback if #ilContentContainer could not be located: still
                        // show the form, just without removing the original content.
                        return ["mode" => ilUIHookPluginGUI::APPEND, "html" => $embedded];
                    }
                }
            }

            // "template_show" fires for every single page render, so this is
            // also the hook point used to show a course's (or group's/
            // category's/folder's) banner on all of its child pages, not
            // just on the container's own front page.
            $with_ancestor_banner = $this->renderAncestorBanner($html);
            if ($with_ancestor_banner !== null) {
                return ["mode" => ilUIHookPluginGUI::REPLACE, "html" => $with_ancestor_banner];
            }
        }

        return ["mode" => ilUIHookPluginGUI::KEEP, "html" => ""];
    }

    /**
     * Prepends the banner of the nearest container ancestor (course, group,
     * category or folder) of the currently viewed ref_id into $html, unless
     * that banner is already present (it is on the container's own front
     * page, where the "template_get" hook above already prepended it into
     * "components/ILIAS/Container/tpl.container_page.html" before it became
     * part of $html). Returns null if there is nothing to add.
     */
    protected function renderAncestorBanner(string $html) : ?string
    {
        $ref_id = (int) ($_GET["ref_id"] ?? 0);
        if ($ref_id <= 0) {
            return null;
        }

        $type = ilObject::_lookupType($ref_id, true);
        if (!in_array($type, ilTopBannerData::CONTAINER_GUI_CLASSES)) {
            return null;
        }

        global $DIC;
        $tree = $DIC->repositoryTree();
        if (!$tree->isInTree($ref_id)) {
            return null;
        }

        $container_ref_id = null;
        foreach (array_reverse($tree->getPathId($ref_id)) as $anc_ref_id) {
            $anc_ref_id = (int) $anc_ref_id;
            $type = ilObject::_lookupType($anc_ref_id, true);
            if (in_array($type, ["crs"], true)) {
                $container_ref_id = $anc_ref_id;
                break;
            }
        }


        if ($container_ref_id === null) {
            return null;
        }

        $obj_id = (int) ilObject::_lookupObjId($container_ref_id);
        if ($obj_id <= 0) {
            return null;
        }

        if (strpos($html, 'id="xtb-' . $obj_id . '"') !== false) {
            return null;
        }

        $banner = $this->renderBanner($container_ref_id, $obj_id);
        if ($banner === "") {
            return null;
        }

        return $this->prependIntoContentContainer($html, $banner) ?? ($banner . $html);
    }

    /**
     * Inserts $insert right after the opening tag of the (single) element
     * with id="ilContentContainer" inside $html. Returns null if that
     * element could not be located, so the caller can fall back to
     * prepending to the whole page instead.
     */
    protected function prependIntoContentContainer(string $html, string $insert) : ?string
    {
        if (!preg_match('/<div[^>]*\bid="ilContentContainer"[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $pos = $match[0][1] + strlen($match[0][0]);
        return substr($html, 0, $pos) . $insert . substr($html, $pos);
    }

    /**
     * Replaces the contents of the (single) element with id="ilContentContainer"
     * inside $html with $replacement, using a balanced <div>/</div> scan rather
     * than a full HTML reparse, so everything else in $html (header, tabs,
     * sub-tabs) is passed through byte-for-byte unchanged. Returns null if the
     * element could not be found or its tags could not be balanced.
     *
     * The original contents are kept, hidden, after $replacement instead of
     * being dropped: ILIAS has already queued their onload code (file inputs
     * of the item list, dropdowns...) in the global template, and that code
     * throws ("Cannot read properties of null") once its elements are gone.
     */
    protected function spliceContentContainer(string $html, string $replacement) : ?string
    {
        if (!preg_match('/<div[^>]*\bid="ilContentContainer"[^>]*>/i', $html, $open_match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $content_start = $open_match[0][1] + strlen($open_match[0][0]);
        $depth = 1;
        $offset = $content_start;
        $close_pos = null;

        while ($depth > 0 && preg_match('/<div\b|<\/div>/i', $html, $tag_match, PREG_OFFSET_CAPTURE, $offset)) {
            $tag = $tag_match[0][0];
            $tag_pos = $tag_match[0][1];

            if (stripos($tag, '</div>') === 0) {
                $depth--;
                if ($depth === 0) {
                    $close_pos = $tag_pos;
                }
            } else {
                $depth++;
            }

            $offset = $tag_pos + strlen($tag);
        }

        if ($close_pos === null) {
            return null;
        }

        return substr($html, 0, $content_start)
            . $replacement
            . '<div class="xtb-original-content" hidden aria-hidden="true">'
            . substr($html, $content_start, $close_pos - $content_start)
            . '</div>'
            . substr($html, $close_pos);
    }

    protected function renderEmbeddedForm(int $ref_id) : string
    {
        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "ref_id", $ref_id);
        // form action (cmd=post + CSRF rtoken), not a plain "cmd=save" link
        $form_action = $this->ctrl->getFormActionByClass(
            ["ilUIPluginRouterGUI", "ilTopBannerSettingsGUI"],
            "save"
        );

        // ILIAS 11 no longer allows writing to $_GET (OutOfBoundsException in DEVMODE)
        $settings_gui = new ilTopBannerSettingsGUI($ref_id);
        $form_html = $settings_gui->getFormHTML($form_action, $this->buildUrl(true));
        if ($form_html === "") {
            return "";
        }

        $title = htmlspecialchars($this->getPluginObject()->txt("tab_title"), ENT_QUOTES, "UTF-8");

        return '<div class="xtb-settings-embed" id="topbanner">'
            . '<h3>' . $title . '</h3>'
            . $form_html
            . '</div>';
    }

    /**
     * Image URL for a banner file. Preferably a signed IRSS delivery URL
     * (deliver.php, no full ILIAS initialisation, no database write, stable
     * for about an hour so the browser cache is used). Falls back to the
     * read-only downloadFile command of ilTopBannerSettingsGUI when the file
     * is not a real image or no delivery URL can be built.
     */
    protected function getImageUrl(int $ref_id, string $key, int $file_id) : string
    {
        global $DIC;

        $info = ilTopBannerData::getResourceInfo($file_id);
        if ($info !== null && in_array($info["mime"], ilTopBannerData::IMAGE_MIME_TYPES, true)) {
            try {
                $uri = (string) ($DIC->resourceStorage()->consume()->stream($info["rid"])->getStream()->getMetadata()["uri"] ?? "");
                if (ilTopBannerData::isAllowedImageFile($uri)) {
                    $src = $DIC->resourceStorage()->consume()->src($info["rid"])->getSrc(true);
                    if ($src !== "" && !str_starts_with($src, "data:")) {
                        return $src;
                    }
                }
            } catch (Throwable $e) {
                // fall through to downloadFile
            }
        }

        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "ref_id", $ref_id);
        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "key", $key);
        $this->ctrl->setParameterByClass(
            "ilTopBannerSettingsGUI",
            "v",
            $info === null ? "" : ilTopBannerData::getFileTag($file_id, $info)
        );
        return $this->ctrl->getLinkTargetByClass(
            ["ilUIPluginRouterGUI", "ilTopBannerSettingsGUI"],
            "downloadFile"
        );
    }

    protected function renderBanner(int $ref_id, int $obj_id) : string
    {
        // the banner is only shown to users who may read the container
        if (!$this->access->checkAccess("read", "", $ref_id)) {
            return "";
        }

        $dci_skin = ilStyleDefinition::getCurrentSkin() === 'dci';
        $is_editing_page = !$dci_skin && strtolower((string) ($_GET['cmd'] ?? '')) === "edit";
        $is_managing_page = !$dci_skin && strtolower((string) ($_GET['cmdClass'] ?? '')) !== "ilobjcoursegui";
        if ($is_editing_page || $is_managing_page) {
            return "";
        }

        $data = ilTopBannerData::load($obj_id);

        if (!ilTopBannerData::hasContent($data)) {
            return "";
        }

        $urls = [];
        foreach (ilTopBannerData::FILE_FIELDS as $key) {
            if (!empty($data[$key])) {
                $urls[$key] = $this->getImageUrl($ref_id, $key, (int) $data[$key]);
            }
        }

        $alignment = in_array($data["alignment"] ?? "", ilTopBannerData::ALIGNMENTS, true)
            ? $data["alignment"]
            : "left";
        $title = htmlspecialchars((string) ($data["title"] ?? ""), ENT_QUOTES, "UTF-8");

        $images = array_values(array_filter([
            $urls["image_1"] ?? null,
            $urls["image_2"] ?? null,
            $urls["image_3"] ?? null,
        ]));

        $uid = "xtb-" . $obj_id;
        $relative_dir = $this->getPluginObject()->getRelativeDirectory();

        ob_start();
        ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($relative_dir, ENT_QUOTES, "UTF-8"); ?>/css/topbanner.css" />
        <div class="dci-cover xtb-banner <?= !$dci_skin ? 'is-editing' : ''; ?> align-<?= $alignment; ?>" id="<?= $uid; ?>">
            <?php
            if (!empty($urls["logo"])) {
                ?>
                <img src="<?= htmlspecialchars($urls["logo"], ENT_QUOTES, "UTF-8"); ?>" class="logo" title="<?= $title; ?>" />
                <?php
            }

            if (count($images) > 0) {
                ?>
                <div class="carousel">
                    <div class="splide">
                        <div class="splide__track">
                            <ul class="splide__list">
                            <?php
                            foreach ($images as $i => $src) {
                                if (!empty($src)) {
                                    ?>
                                    <li class="splide__slide">
                                        <img src="<?= htmlspecialchars($src, ENT_QUOTES, "UTF-8"); ?>" alt=""<?= $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"'; ?> />
                                    </li>
                                    <?php
                                }
                            }
                            ?>
                            </ul>
                        </div>
                    </div>
                </div>
                <?php
            }
            ?>
        </div>
        <?php
        if ($dci_skin && count($images) > 1) {
            ?>
            <script>
            document.addEventListener( 'DOMContentLoaded', function() {
                new Splide( '.splide', {
                    type   : 'loop',
                    perPage: 1,
                    autoplay: 'play',
                    pauseOnHover: false,
                    pauseOnFocus: false,
                }).mount();
            } );
            </script>
            <?php
        }
        ?>
        <?php
        return ob_get_clean();
    }
}
