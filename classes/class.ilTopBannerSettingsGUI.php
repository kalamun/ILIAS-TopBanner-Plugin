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
class ilTopBannerSettingsGUI
{
    protected ilCtrlInterface $ctrl;
    protected ilLanguage $lng;
    protected ilGlobalTemplateInterface $tpl;
    protected ilAccessHandler $access;
    protected ilTopBannerPlugin $plugin;

    protected int $ref_id;
    protected int $obj_id;

    public function __construct()
    {
        global $DIC;

        $this->ctrl = $DIC->ctrl();
        $this->lng = $DIC->language();
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->access = $DIC->access();
        $this->plugin = ilTopBannerPlugin::getInstance();

        $this->ref_id = (int) ($_GET["ref_id"] ?? 0);
        $this->obj_id = $this->ref_id > 0 ? (int) ilObject::_lookupObjId($this->ref_id) : 0;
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

        if (in_array($cmd, ["showForm", "save", "cancel"], true)) {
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
        $input->setImage($this->ctrl->getLinkTargetByClass(
            ["ilUIPluginRouterGUI", "ilTopBannerSettingsGUI"],
            "downloadFile"
        ));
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

        $data = ilTopBannerData::load($this->obj_id);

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

        if ($return_url !== null) {
            $hidden = new ilHiddenInputGUI("xtb_return_url");
            $hidden->setValue($return_url);
            $form->addItem($hidden);
        }

        $title->setValue($data["title"] ?? "");
        $alignment->setValue($data["alignment"] ?? "left");

        $form->addCommandButton("save", $this->lng->txt("save"));
        $form->addCommandButton("cancel", $this->lng->txt("cancel"));
        $form->setTitle($this->plugin->txt("tab_title"));
        $form->setDescription($this->plugin->txt("editing_language") . ": " . $this->lng->txt("meta_l_" . ilTopBannerData::currentLang()));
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
        return $this->initForm($return_url, $form_action)->getHTML();
    }

    protected function showForm() : void
    {
        $form = $this->initForm();
        $this->renderContent($form->getHTML());
    }

    protected function save() : void
    {
        $form = $this->initForm();

        if (!$form->checkInput()) {
            $form->setValuesByPost();
            $this->renderContent($form->getHTML());
            return;
        }

        $data = ilTopBannerData::load($this->obj_id);
        $data["title"] = $form->getInput("title");
        $data["alignment"] = $form->getInput("alignment");

        foreach (ilTopBannerData::FILE_FIELDS as $key) {
            if (!empty($_FILES[$key]["name"])) {
                $old_file_id = $data[$key] ?? null;

                $fileObj = new ilObjFile((int) $old_file_id, false);
                $fileObj->setType("file");
                $fileObj->setTitle($_FILES[$key]["name"]);
                $fileObj->setDescription("");
                $fileObj->setFileName($_FILES[$key]["name"]);
                $fileObj->setMode("filelist");

                if (empty($old_file_id)) {
                    $fileObj->create();
                } else {
                    $fileObj->update();
                }

                if ($_FILES[$key]["tmp_name"] !== "") {
                    $fileObj->getUploadFile($_FILES[$key]["tmp_name"], $_FILES[$key]["name"]);
                }

                $data[$key] = $fileObj->getId();
            }
        }

        ilTopBannerData::save($this->obj_id, $data);

        $this->tpl->setOnScreenMessage("success", $this->lng->txt("msg_obj_modified"), true);

        $return_url = (string) ($_POST["xtb_return_url"] ?? "");
        if ($return_url !== "" && preg_match('#^/ilias\.php\?[A-Za-z0-9_=&%.:+-]*$#', $return_url) === 1) {
            header("Location: " . $return_url);
            exit;
        }

        $this->ctrl->redirect($this, "showForm");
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

        $data = ilTopBannerData::load($this->obj_id);
        $file_id = (int) ($data[$key] ?? 0);
        if ($file_id <= 0) {
            throw new ilException("File not found.");
        }

        $fileObj = new ilObjFile($file_id, false);
        $fileObj->sendFile();
    }
}
