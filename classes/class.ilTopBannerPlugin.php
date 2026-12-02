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

    /**
     * Event listener declared in plugin.xml (ilAppEventHandler calls it for
     * every event of components/ILIAS/ILIASObject; the event handling
     * artifact must be rebuilt by "setup build" after the plugin update).
     * - beforeDeletion: a container is deleted for good, so its banner rows
     *   and image files are removed (objects in the trash keep theirs);
     * - cloneObject: a container is copied, its banner is copied too.
     */
    public function handleEvent(string $a_component, string $a_event, array $a_parameter) : void
    {
        if ($a_component !== "components/ILIAS/ILIASObject") {
            return;
        }

        if ($a_event === "beforeDeletion") {
            $object = $a_parameter["object"] ?? null;
            if ($object instanceof ilObject
                && in_array($object->getType(), ilTopBannerData::CONTAINER_GUI_CLASSES, true)
            ) {
                ilTopBannerData::deleteObject((int) $object->getId());
            }
            return;
        }

        if ($a_event === "cloneObject") {
            $new = $a_parameter["object"] ?? null;
            $source = $a_parameter["cloned_from_object"] ?? null;
            if ($new instanceof ilObject && $source instanceof ilObject
                && in_array($new->getType(), ilTopBannerData::CONTAINER_GUI_CLASSES, true)
            ) {
                ilTopBannerData::copyObject((int) $source->getId(), (int) $new->getId());
            }
        }
    }

    /**
     * Uninstall: delete the banner image files, then the table.
     */
    protected function afterUninstall() : void
    {
        ilTopBannerData::deleteAll();
    }
}
