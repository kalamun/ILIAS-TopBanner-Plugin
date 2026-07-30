<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

/**
 * Top Banner plugin
 * Adds a "Top Banner" tab to container objects (course, group, category,
 * folder) that lets an editor configure a title, alignment, logo and three
 * images, rendered above the object's content list.
 */
class ilTopBannerPlugin extends ilUserInterfaceHookPlugin
{
    public const CTYPE = "components/ILIAS";
    public const CNAME = "UIComponent";
    public const SLOT_ID = "uihk";
    public const PLUGIN_NAME = "TopBanner";

    protected static ?ilTopBannerPlugin $instance = null;

    public static function getInstance() : ilTopBannerPlugin
    {
        global $DIC;

        if (self::$instance instanceof self) {
            return self::$instance;
        }

        $component_repository = $DIC['component.repository'];
        $component_factory = $DIC['component.factory'];

        $plugin_info = $component_repository->getComponentByTypeAndName(
            self::CTYPE,
            self::CNAME
        )->getPluginSlotById(self::SLOT_ID)->getPluginByName(self::PLUGIN_NAME);

        self::$instance = $component_factory->getPlugin($plugin_info->getId());

        return self::$instance;
    }

    public function getPluginName() : string
    {
        return self::PLUGIN_NAME;
    }
}
