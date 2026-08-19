<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

/**
 * Persistence for the Top Banner settings of a repository object. Every
 * field (title, alignment, logo, images) is stored per language, in
 * xtopbanner_lang, keyed by (obj_id, lang).
 */
class ilTopBannerData
{
    protected const TABLE = "xtopbanner_lang";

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
        "ilobjrootfoldergui" => "root",
    ];

    /**
     * The language whose content is loaded/saved when no explicit language
     * is given: the one the current request is being rendered in.
     */
    public static function currentLang() : string
    {
        global $DIC;
        return $DIC->language()->getLangKey();
    }

    public static function load(int $obj_id, ?string $lang = null) : array
    {
        global $DIC;
        $db = $DIC->database();
        $lang = $lang ?? self::currentLang();

        $data = [
            "obj_id" => $obj_id,
            "lang" => $lang,
            "alignment" => "left",
            "title" => "",
            "logo" => null,
            "image_1" => null,
            "image_2" => null,
            "image_3" => null,
        ];

        $res = $db->queryF(
            "SELECT * FROM " . self::TABLE . " WHERE obj_id = %s AND lang = %s",
            ["integer", "text"],
            [$obj_id, $lang]
        );
        $row = $db->fetchAssoc($res);
        if ($row) {
            $data = array_merge($data, $row);
            if ($row["alignment"] === null) {
                $data["alignment"] = "left";
            }
        }

        return $data;
    }

    public static function save(int $obj_id, array $data, ?string $lang = null) : void
    {
        global $DIC;
        $db = $DIC->database();
        $lang = $lang ?? self::currentLang();

        $values = [
            "title" => ["text", (string) ($data["title"] ?? "")],
            "alignment" => ["text", (string) ($data["alignment"] ?? "left")],
        ];
        foreach (self::FILE_FIELDS as $key) {
            $values[$key] = ["integer", empty($data[$key]) ? null : (int) $data[$key]];
        }

        $db->replace(
            self::TABLE,
            ["obj_id" => ["integer", $obj_id], "lang" => ["text", $lang]],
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
