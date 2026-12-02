<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

/**
 * Top Banner plugin admin/activation screen
 * @ilCtrl_IsCalledBy ilTopBannerConfigGUI: ilObjComponentSettingsGUI
 */
class ilTopBannerConfigGUI extends ilPluginConfigGUI
{
    public function performCommand(string $cmd) : void
    {
        switch ($cmd) {
            case "configure":
                $this->configure();
                break;
            case "cleanOrphans":
                $this->cleanOrphans();
                break;
        }
    }

    /**
     * Administrators of the component settings only.
     */
    protected function isAdmin() : bool
    {
        global $DIC;

        foreach (ilObject::_getObjectsByType("cmps") as $object) {
            foreach (ilObject::_getAllReferences((int) $object["obj_id"]) as $ref_id) {
                return $DIC->rbac()->system()->checkAccess("write", (int) $ref_id);
            }
        }
        return false;
    }

    protected function configure() : void
    {
        global $DIC;

        $tpl = $DIC->ui()->mainTemplate();
        $plugin = $this->getPluginObject();

        $html = "<p>" . nl2br(htmlspecialchars($plugin->txt("config_info"))) . "</p>";

        if ($this->isAdmin()) {
            // POST form: ilCtrl adds and checks the CSRF token (cmd=post + rtoken)
            $form = new ilPropertyFormGUI();
            $form->setFormAction($DIC->ctrl()->getFormAction($this));
            $form->setTitle($plugin->txt("orphans_title"));
            $info = new ilNonEditableValueGUI("", "");
            $info->setValue($plugin->txt("orphans_info"));
            $form->addItem($info);
            $form->addCommandButton("cleanOrphans", $plugin->txt("orphans_button"));
            $html .= $form->getHTML();
        }

        $tpl->setContent($html);
    }

    protected function cleanOrphans() : void
    {
        global $DIC;

        $plugin = $this->getPluginObject();
        $tpl = $DIC->ui()->mainTemplate();

        if (!$this->isAdmin() || ($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
            $tpl->setOnScreenMessage("failure", $DIC->language()->txt("permission_denied"), true);
            $DIC->ctrl()->redirect($this, "configure");
        }

        $result = ilTopBannerData::cleanOrphans();
        $tpl->setOnScreenMessage(
            "success",
            sprintf($plugin->txt("orphans_cleaned"), $result["rows"], $result["files"]),
            true
        );
        $DIC->ctrl()->redirect($this, "configure");
    }
}
