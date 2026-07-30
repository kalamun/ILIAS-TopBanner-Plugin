<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

/**
 * Persistence for the Top Banner settings of a repository object
 */
class ilTopBannerData
{
    protected const TABLE = "xtopbanner_data";

    public const FILE_FIELDS = ["logo", "image_1", "image_2", "image_3"];

    public const ALIGNMENTS = ["left", "center", "right"];

    /**
     * Container object GUI classes (lower case) the banner tab applies to,
     * mapped to their ILIAS object type.
     */
    public const CONTAINER_GUI_CLASSES = [
        "ilobjcoursegui" => "crs",
        "ilobjgroupgui" => "grp",
        "ilobjcategorygui" => "cat",
        "ilobjfoldergui" => "fold",
    ];

    public static function load(int $obj_id) : array
    {
        global $DIC;
        $db = $DIC->database();

        $res = $db->queryF(
            "SELECT * FROM " . self::TABLE . " WHERE obj_id = %s",
            ["integer"],
            [$obj_id]
        );
        $row = $db->fetchAssoc($res);

        if ($row) {
            return $row;
        }

        return [
            "obj_id" => $obj_id,
            "title" => "",
            "alignment" => "left",
            "logo" => null,
            "image_1" => null,
            "image_2" => null,
            "image_3" => null,
        ];
    }

    public static function save(int $obj_id, array $data) : void
    {
        global $DIC;
        $db = $DIC->database();

        $values = [
            "title" => ["text", (string) ($data["title"] ?? "")],
            "alignment" => ["text", (string) ($data["alignment"] ?? "left")],
        ];

        foreach (self::FILE_FIELDS as $key) {
            $values[$key] = ["integer", empty($data[$key]) ? null : (int) $data[$key]];
        }

        $db->replace(
            self::TABLE,
            ["obj_id" => ["integer", $obj_id]],
            $values
        );
    }

    public static function hasContent(array $data) : bool
    {
        if (!empty($data["title"])) {
            return true;
        }
        foreach (self::FILE_FIELDS as $key) {
            if (!empty($data[$key])) {
                return true;
            }
        }
        return false;
    }
}
