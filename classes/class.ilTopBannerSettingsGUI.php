<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

/**
 * Top Banner settings form and file download, reached through the
 * "Top Banner" tab added by ilTopBannerUIHookGUI.
 * @ilCtrl_isCalledBy ilTopBannerSettingsGUI: ilUIPluginRouterGUI
 */
class ilTopBannerSettingsGUI implements ilCtrlSecurityInterface
{
    /**
     * Query parameter selecting which language's content (title, alignment,
     * logo, images) this form is showing/editing. Distinct from ILIAS's own
     * user-interface language, which is left untouched: the UI keeps being
     * rendered in the viewing admin's own language regardless of which
     * banner language they picked here.
     */
    protected const LANG_PARAM = "xtb_lang";

    protected ilCtrlInterface $ctrl;
    protected ilLanguage $lng;
    protected ilGlobalTemplateInterface $tpl;
    protected ilAccessHandler $access;
    protected ilTopBannerPlugin $plugin;

    protected int $ref_id;
    protected int $obj_id;
    protected string $content_lang;

    /**
     * $ref_id is passed by the UI hook when it embeds the form into a container page;
     * ilCtrl (ilUIPluginRouterGUI) constructs this class without arguments.
     */
    public function __construct(?int $ref_id = null)
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->lng = $DIC->language();
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->access = $DIC->access();
        $this->plugin = ilTopBannerPlugin::getInstance();

        $this->ref_id = $ref_id ?? (int) ($_GET["ref_id"] ?? 0);
        $this->obj_id = $this->ref_id > 0 ? (int) ilObject::_lookupObjId($this->ref_id) : 0;

        // $_REQUEST, not $_GET: the language dropdown reloads the page as a
        // GET, but the save button POSTs to a form action URL that was built
        // before a language was ever picked (see initForm()'s hidden
        // LANG_PARAM field, which is what carries the selection on submit).
        $requested_lang = (string) ($_REQUEST[self::LANG_PARAM] ?? "");
        $this->content_lang = in_array($requested_lang, $this->lng->getInstalledLanguages(), true)
            ? $requested_lang
            : $this->lng->getLangKey();
    }

    /**
     * Writing commands must never be reachable through a plain GET link:
     * ilCtrl then requires the CSRF token (rtoken) for them.
     */
    public function getUnsafeGetCommands() : array
    {
        return ["save", "importBanners", "cancel"];
    }

    /**
     * Every POST command needs the CSRF token carried by the form action.
     */
    public function getSafePostCommands() : array
    {
        return [];
    }

    public function executeCommand() : void
    {
        if ($this->ref_id <= 0 || $this->obj_id <= 0) {
            throw new ilException("Invalid object.");
        }

        $cmd = $this->ctrl->getCmd("showForm");

        if ($cmd === "downloadFile") {
            $this->downloadFile();
            return;
        }

        if (!$this->access->checkAccess("write", "", $this->ref_id)) {
            throw new ilException($this->lng->txt("permission_denied"));
        }

        // Writes: POST only, and only through a form action built by ilCtrl
        // (cmd=post + rtoken). ilCtrl::getCmd() returns the command of such a
        // request only if the CSRF token is valid, so check both explicitly:
        // this does not depend on ilCtrl's security artifact being rebuilt.
        if (in_array($cmd, ["save", "importBanners"], true)
            && (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" || ($_GET["cmd"] ?? "") !== "post")
        ) {
            throw new ilException($this->lng->txt("permission_denied"));
        }

        if (in_array($cmd, ["showForm", "save", "cancel", "exportBanners", "importBanners"], true)) {
            $this->$cmd();
            return;
        }

        $this->showForm();
    }

    /**
     * Reaching this class directly via baseClass=iluipluginroutergui does not
     * trigger ILIAS's normal automatic template rendering, so the page must
     * be printed explicitly here.
     */
    protected function renderContent(string $html) : void
    {
        $this->tpl->setContent($html);
        $this->tpl->printToStdout();
    }

    /**
     * Links the given image input to its currently stored file (if any) so
     * the form shows a thumbnail. Uses getLinkTargetByClass() rather than
     * $this->ctrl->getLinkTarget($this, ...) because this form can be built
     * outside ilCtrl's normal forwardCommand() chain (see getFormHTML()).
     */
    protected function setImagePreview(ilImageFileInputGUI $input, string $key, array $data) : void
    {
        if (empty($data[$key])) {
            return;
        }

        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "ref_id", $this->ref_id);
        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "key", $key);
        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", self::LANG_PARAM, $this->content_lang);
        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "v", $this->getFileVersion((int) $data[$key]));
        $input->setImage($this->ctrl->getLinkTargetByClass(
            ["ilUIPluginRouterGUI", "ilTopBannerSettingsGUI"],
            "downloadFile"
        ));
    }

    /**
     * Cache-busting value of a stored file (changes with each new revision),
     * so downloadFile() responses can be cached for a long time.
     */
    protected function getFileVersion(int $file_id) : string
    {
        $info = ilTopBannerData::getResourceInfo($file_id);
        return $info === null ? "" : ilTopBannerData::getFileTag($file_id, $info);
    }

    /**
     * Returns $uri with its LANG_PARAM query parameter set to $lang, all
     * other query parameters left untouched.
     */
    protected function withLangParam(string $uri, string $lang) : string
    {
        $parts = parse_url($uri);
        $path = $parts["path"] ?? "/ilias.php";

        $query = [];
        if (!empty($parts["query"])) {
            parse_str($parts["query"], $query);
        }
        $query[self::LANG_PARAM] = $lang;

        return $path . "?" . http_build_query($query);
    }

    /**
     * Dropdown letting the editor pick which language's content this form
     * shows/edits. Selecting an option reloads the current page with that
     * language's LANG_PARAM, so the reload is a plain GET the "template_show"
     * hook (or the standalone showForm()) re-renders from, no JS state needed
     * beyond the navigation itself.
     */
    protected function renderLanguageSwitcher() : string
    {
        $languages = $this->lng->getInstalledLanguages();
        sort($languages);

        $current_uri = (string) ($_SERVER["REQUEST_URI"] ?? "/ilias.php");

        $options = "";
        foreach ($languages as $code) {
            $url = htmlspecialchars($this->withLangParam($current_uri, $code), ENT_QUOTES, "UTF-8");
            $label = htmlspecialchars($this->lng->txt("meta_l_" . $code), ENT_QUOTES, "UTF-8");
            $selected = $code === $this->content_lang ? ' selected="selected"' : '';
            $options .= '<option value="' . $url . '"' . $selected . '>' . $label . '</option>';
        }

        $label = htmlspecialchars($this->plugin->txt("editing_language"), ENT_QUOTES, "UTF-8");

        return '<div class="xtb-lang-switch" style="margin-bottom:1em;">'
            . '<label for="xtb_lang_select">' . $label . '</label> '
            . '<select id="xtb_lang_select" name="xtb_lang_select" onchange="window.location.href=this.value;">'
            . $options
            . '</select>'
            . '</div>';
    }

    protected function initForm(?string $return_url = null, ?string $form_action = null) : ilPropertyFormGUI
    {
        $form = new ilPropertyFormGUI();

        $title = new ilTextInputGUI($this->lng->txt("title"), "title");
        $title->setMaxLength(80);
        $title->setSize(40);
        $title->setRequired(false);
        $form->addItem($title);

        $alignment = new ilSelectInputGUI($this->plugin->txt("alignment"), "alignment");
        $alignment->setOptions([
            "left" => $this->plugin->txt("align_left"),
            "center" => $this->plugin->txt("align_center"),
            "right" => $this->plugin->txt("align_right"),
        ]);
        $alignment->setRequired(false);
        $form->addItem($alignment);

        $data = ilTopBannerData::load($this->obj_id, $this->content_lang);

        $logo = new ilImageFileInputGUI($this->plugin->txt("logo"), "logo");
        $logo->setALlowDeletion(true);
        $logo->setRequired(false);
        $this->setImagePreview($logo, "logo", $data);
        $form->addItem($logo);

        foreach ([1, 2, 3] as $i) {
            $image = new ilImageFileInputGUI($this->plugin->txt("image") . " " . $i, "image_$i");
            $image->setALlowDeletion(true);
            $image->setRequired(false);
            $this->setImagePreview($image, "image_$i", $data);
            $form->addItem($image);
        }

        $hidden_lang = new ilHiddenInputGUI(self::LANG_PARAM);
        $hidden_lang->setValue($this->content_lang);
        $form->addItem($hidden_lang);

        if ($return_url !== null) {
            $hidden = new ilHiddenInputGUI("xtb_return_url");
            $hidden->setValue($this->withLangParam($return_url, $this->content_lang));
            $form->addItem($hidden);
        }

        $title->setValue($data["title"] ?? "");
        $alignment->setValue($data["alignment"] ?? "left");

        $form->addCommandButton("save", $this->lng->txt("save"));
        $form->addCommandButton("cancel", $this->lng->txt("cancel"));
        $form->setTitle($this->plugin->txt("tab_title"));
        $form->setFormAction($form_action ?? $this->ctrl->getFormAction($this));

        return $form;
    }

    /**
     * Builds the form HTML for embedding into another already-rendered page
     * (e.g. via the "template_show" UI hook), so it can be reached from a
     * real object page and keep that page's own tabs/sub-tabs visible.
     *
     * $form_action is required here: this instance was not reached through
     * ilCtrl's normal forwardCommand() chain (it is freshly constructed by
     * the caller), so $this->ctrl->getFormAction($this) cannot reliably
     * resolve a path for it and must not be relied upon.
     */
    public function getFormHTML(string $form_action, ?string $return_url = null) : string
    {
        if ($this->ref_id <= 0 || $this->obj_id <= 0) {
            return "";
        }
        return $this->renderLanguageSwitcher()
            . $this->initForm($return_url, $form_action)->getHTML()
            . $this->renderTransferSection($return_url);
    }

    protected function showForm() : void
    {
        // keep ref_id in the form action, otherwise save() runs without an object ("Invalid object.")
        $this->ctrl->setParameter($this, "ref_id", $this->ref_id);
        $form = $this->initForm();
        $this->renderContent($this->renderLanguageSwitcher() . $form->getHTML() . $this->renderTransferSection());
    }

    /**
     * Form uploading a zip made by exportBanners(). Like getFormHTML(), it
     * can be embedded into another page, so its action is always built with
     * getLinkTargetByClass() rather than getFormAction($this).
     */
    protected function initImportForm(?string $return_url = null) : ilPropertyFormGUI
    {
        $form = new ilPropertyFormGUI();
        $form->setTitle($this->plugin->txt("transfer_import"));

        $file = new ilFileInputGUI($this->plugin->txt("transfer_file"), "xtb_import_file");
        $file->setSuffixes(["zip"]);
        $file->setRequired(true);
        $file->setInfo($this->plugin->txt("transfer_import_info"));
        $form->addItem($file);

        if ($return_url !== null) {
            $hidden = new ilHiddenInputGUI("xtb_return_url");
            $hidden->setValue($this->withLangParam($return_url, $this->content_lang));
            $form->addItem($hidden);
        }

        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "ref_id", $this->ref_id);
        $form->setFormAction($this->ctrl->getFormActionByClass(
            ["ilUIPluginRouterGUI", "ilTopBannerSettingsGUI"],
            "importBanners"
        ));
        $form->addCommandButton("importBanners", $this->plugin->txt("transfer_import_button"));

        return $form;
    }

    /**
     * Export button and import form, moving the banners of this object and
     * of all containers below it to another installation (see
     * ilTopBannerTransfer).
     */
    protected function renderTransferSection(?string $return_url = null) : string
    {
        global $DIC;
        $factory = $DIC->ui()->factory();
        $renderer = $DIC->ui()->renderer();

        $this->ctrl->setParameterByClass("ilTopBannerSettingsGUI", "ref_id", $this->ref_id);
        $export_url = $this->ctrl->getLinkTargetByClass(
            ["ilUIPluginRouterGUI", "ilTopBannerSettingsGUI"],
            "exportBanners"
        );

        $title = htmlspecialchars($this->plugin->txt("transfer_title"), ENT_QUOTES, "UTF-8");
        $info = htmlspecialchars($this->plugin->txt("transfer_info"), ENT_QUOTES, "UTF-8");

        return '<style>.xtb-transfer {
    margin:2em 0;
    border-top: 1px solid #ccc;
    padding: 2em 1em;

    form {
        background-color: #f0f0f0 !important;
        div {
            background: transparent !important;
        }
    }
}</style>' . "\n"
            . '<div class="xtb-transfer">'
            . '<h3>' . $title . '</h3>'
            . '<p>' . $renderer->render(
                $factory->button()->standard($this->plugin->txt("transfer_export_button"), $export_url)
            ) . '</p>'
            . $this->initImportForm($return_url)->getHTML()
            . '</div>';
    }

    protected function exportBanners() : void
    {
        $zip_path = (new ilTopBannerTransfer())->exportZip($this->ref_id);
        $download_name = "topbanner_" . ilObject::_lookupType($this->obj_id) . "_" . $this->obj_id . ".zip";
        ilFileDelivery::deliverFileAttached($zip_path, $download_name, "application/zip", true);
    }

    protected function importBanners() : void
    {
        global $DIC;
        $return_url = (string) ($_POST["xtb_return_url"] ?? "");
        $form = $this->initImportForm($return_url !== "" ? $return_url : null);
        $tmp_name = (string) ($_FILES["xtb_import_file"]["tmp_name"] ?? "");

        if (!$form->checkInput() || $tmp_name === "" || !is_uploaded_file($tmp_name)) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("form_input_not_valid"), true);
            $this->redirectBack();
        }

        try {
            $result = (new ilTopBannerTransfer())->importZip($tmp_name, $this->ref_id);
        } catch (ilException $e) {
            $this->tpl->setOnScreenMessage("failure", $e->getMessage(), true);
            $this->redirectBack();
        } catch (Throwable $e) {
            $DIC->logger()->root()->warning("TopBanner: import failed: " . $e->getMessage());
            $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("transfer_failed"), true);
            $this->redirectBack();
        }

        $message = sprintf($this->plugin->txt("transfer_imported"), $result["imported"]);
        if ($result["skipped"] > 0) {
            $message .= " " . sprintf($this->plugin->txt("transfer_skipped"), $result["skipped"]);
        }
        $this->tpl->setOnScreenMessage($result["imported"] > 0 ? "success" : "info", $message, true);
        $this->redirectBack();
    }

    /**
     * Redirects to the page the submitted form was embedded in (its
     * "xtb_return_url" field), or to the standalone form if there is none.
     */
    protected function redirectBack() : never
    {
        $return_url = (string) ($_POST["xtb_return_url"] ?? "");
        if ($return_url !== "" && preg_match('#^/ilias\.php\?[A-Za-z0-9_=&%.:+-]*$#', $return_url) === 1) {
            header("Location: " . $return_url);
            exit;
        }

        $this->ctrl->setParameter($this, self::LANG_PARAM, $this->content_lang);
        $this->ctrl->redirect($this, "showForm");
        exit;
    }

    protected function save() : void
    {
        $form = $this->initForm();

        if (!$form->checkInput()) {
            $form->setValuesByPost();
            $this->renderContent($this->renderLanguageSwitcher() . $form->getHTML());
            return;
        }

        // The uploaded files must really be png/jpg/gif/webp images (content
        // check, not the name); SVG and anything else is refused.
        $invalid = false;
        foreach (ilTopBannerData::FILE_FIELDS as $key) {
            if (!empty($_FILES[$key]["name"]) && !ilTopBannerData::isAllowedImageFile((string) ($_FILES[$key]["tmp_name"] ?? ""))) {
                $input = $form->getItemByPostVar($key);
                if ($input instanceof ilFileInputGUI) {
                    $input->setAlert($this->lng->txt("form_msg_file_wrong_file_type"));
                }
                $invalid = true;
            }
        }
        if ($invalid) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("form_input_not_valid"));
            $form->setValuesByPost();
            $this->renderContent($this->renderLanguageSwitcher() . $form->getHTML());
            return;
        }

        $data = ilTopBannerData::load($this->obj_id, $this->content_lang);
        $data["title"] = $form->getInput("title");
        $data["alignment"] = $form->getInput("alignment");

        // Files replaced or removed by this save: deleted afterwards, unless
        // another row (other language, other container) still uses them.
        $replaced_file_ids = [];

        foreach (ilTopBannerData::FILE_FIELDS as $key) {
            $old_file_id = (int) ($data[$key] ?? 0);

            if (!empty($_FILES[$key]["name"])) {
                // always a new file object: the old one may be shared
                $fileObj = new ilObjFile(0, false);
                $fileObj->setType("file");
                $fileObj->setTitle($_FILES[$key]["name"]);
                $fileObj->setDescription("");
                $fileObj->setFileName($_FILES[$key]["name"]);
                $fileObj->setMode("filelist");
                $fileObj->create();

                if ($_FILES[$key]["tmp_name"] !== "") {
                    $fileObj->getUploadFile($_FILES[$key]["tmp_name"], $_FILES[$key]["name"]);
                }

                $data[$key] = $fileObj->getId();
                if ($old_file_id > 0) {
                    $replaced_file_ids[] = $old_file_id;
                }
                continue;
            }

            $input = $form->getItemByPostVar($key);
            if ($old_file_id > 0 && $input instanceof ilFileInputGUI && $input->getDeletionFlag()) {
                $data[$key] = null;
                $replaced_file_ids[] = $old_file_id;
            }
        }

        ilTopBannerData::save($this->obj_id, $data, $this->content_lang);

        foreach ($replaced_file_ids as $file_id) {
            ilTopBannerData::deleteFileIfUnused($file_id);
        }

        $this->tpl->setOnScreenMessage("success", $this->lng->txt("msg_obj_modified"), true);
        $this->redirectBack();
    }

    protected function cancel() : void
    {
        $this->ctrl->setParameterByClass("ilrepositorygui", "ref_id", $this->ref_id);
        $this->ctrl->redirectByClass("ilrepositorygui");
    }

    protected function downloadFile() : void
    {
        $key = (string) ($_GET["key"] ?? "");
        if (!in_array($key, ilTopBannerData::FILE_FIELDS, true)) {
            throw new ilException("Invalid file key.");
        }

        if (!$this->access->checkAccess("read", "", $this->ref_id)) {
            throw new ilException($this->lng->txt("permission_denied"));
        }

        $data = ilTopBannerData::load($this->obj_id, $this->content_lang);
        $file_id = (int) ($data[$key] ?? 0);
        if ($file_id <= 0) {
            throw new ilException("File not found.");
        }

        // Read-only delivery: no ilObjFile::sendFile() (it increments the
        // download counter and rewrites object_data/file_data on every view).
        $info = ilTopBannerData::getResourceInfo($file_id);
        if ($info === null || !in_array($info["mime"], ilTopBannerData::IMAGE_MIME_TYPES, true)) {
            throw new ilException("File not found.");
        }

        global $DIC;
        $http = $DIC->http();

        // The delivery service sets ETag = md5(path of the revision file) on
        // the response it builds (the path changes with every new revision).
        // Answer conditional requests with 304 before streaming anything.
        $uri = (string) ($DIC->resourceStorage()->consume()->stream($info["rid"])->getStream()->getMetadata()["uri"] ?? "");
        $etag = md5($uri);
        $if_none_match = trim((string) ($_SERVER["HTTP_IF_NONE_MATCH"] ?? ""));
        if ($uri !== "" && trim(preg_replace('#^W/#', "", $if_none_match), '"') === $etag) {
            $http->saveResponse(
                $http->response()
                    ->withStatus(304)
                    ->withHeader("ETag", $etag)
                    ->withHeader("Cache-Control", "max-age=31536000, immutable, private")
            );
            $http->sendResponse();
            $http->close();
            return;
        }

        // the delivery service adds ETag and Cache-Control (max-age=31536000, immutable, private)
        $DIC->resourceStorage()->consume()->inline($info["rid"])->run();
    }
}
