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
        }
    }

    protected function configure() : void
    {
        global $DIC;

        $tpl = $DIC->ui()->mainTemplate();
        $plugin = $this->getPluginObject();

        $tpl->setContent("<p>" . nl2br(htmlspecialchars($plugin->txt("config_info"))) . "</p>");
    }
}
