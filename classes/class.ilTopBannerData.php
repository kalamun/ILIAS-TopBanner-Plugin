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
     * Raster image types accepted for banner files (detected on the content,
     * never on the file name). SVG is deliberately not allowed.
     */
    public const IMAGE_MIME_TYPES = ["image/png", "image/jpeg", "image/gif", "image/webp"];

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

    /**
     * True if at least one row of xtopbanner_lang (any object, any language)
     * still points to the given file object.
     */
    public static function isFileReferenced(int $file_id) : bool
    {
        global $DIC;
        $db = $DIC->database();

        $conditions = [];
        foreach (self::FILE_FIELDS as $key) {
            $conditions[] = $key . " = " . $db->quote($file_id, "integer");
        }
        $res = $db->query("SELECT obj_id FROM " . self::TABLE . " WHERE " . implode(" OR ", $conditions));
        return (bool) $db->fetchAssoc($res);
    }

    /**
     * The banner files are non-repository ilObjFile objects nobody else
     * knows about: delete the file (object, file_data and IRSS resource)
     * unless another row (other language, other container) still uses it.
     * Call this AFTER the row that pointed to the file has been updated.
     */
    public static function deleteFileIfUnused(int $file_id) : bool
    {
        if ($file_id <= 0 || self::isFileReferenced($file_id)) {
            return false;
        }
        if (!ilObject::_exists($file_id, false, "file")) {
            return false;
        }
        try {
            (new ilObjFile($file_id, false))->delete();
        } catch (Throwable $e) {
            global $DIC;
            $DIC->logger()->root()->warning("TopBanner: could not delete file " . $file_id . ": " . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * File ids used by the rows of an object.
     */
    protected static function getFileIds(int $obj_id) : array
    {
        global $DIC;
        $db = $DIC->database();

        $file_ids = [];
        $res = $db->queryF("SELECT * FROM " . self::TABLE . " WHERE obj_id = %s", ["integer"], [$obj_id]);
        while ($row = $db->fetchAssoc($res)) {
            foreach (self::FILE_FIELDS as $key) {
                if (!empty($row[$key])) {
                    $file_ids[(int) $row[$key]] = true;
                }
            }
        }
        return array_keys($file_ids);
    }

    /**
     * Removes all banner rows of an object and the files they used (unless
     * shared with another row). Returns the number of deleted rows and files.
     */
    public static function deleteObject(int $obj_id) : array
    {
        global $DIC;
        $db = $DIC->database();

        $file_ids = self::getFileIds($obj_id);
        $rows = $db->manipulateF("DELETE FROM " . self::TABLE . " WHERE obj_id = %s", ["integer"], [$obj_id]);
        $files = 0;
        foreach ($file_ids as $file_id) {
            if (self::deleteFileIfUnused($file_id)) {
                $files++;
            }
        }
        return ["rows" => $rows, "files" => $files];
    }

    /**
     * Copies the banner of an object (every language, with copies of the
     * image files) to another object, e.g. when a container is copied.
     */
    public static function copyObject(int $from_obj_id, int $to_obj_id) : void
    {
        global $DIC;
        $db = $DIC->database();

        $res = $db->queryF("SELECT * FROM " . self::TABLE . " WHERE obj_id = %s", ["integer"], [$from_obj_id]);
        $rows = [];
        while ($row = $db->fetchAssoc($res)) {
            $rows[] = $row;
        }
        foreach ($rows as $row) {
            $data = $row;
            foreach (self::FILE_FIELDS as $key) {
                $data[$key] = empty($row[$key]) ? null : self::copyFile((int) $row[$key]);
            }
            self::save($to_obj_id, $data, (string) $row["lang"]);
        }
    }

    protected static function copyFile(int $file_id) : ?int
    {
        global $DIC;
        $info = self::getResourceInfo($file_id);
        if ($info === null) {
            return null;
        }
        try {
            $source = new ilObjFile($file_id, false);
            $copy = new ilObjFile(0, false);
            $copy->setType("file");
            $copy->setTitle($source->getTitle());
            $copy->setDescription("");
            $copy->setFileName($source->getFileName());
            $copy->setMode("filelist");
            $copy->create();
            $copy->appendStream(
                $DIC->resourceStorage()->consume()->stream($info["rid"])->getStream(),
                $source->getFileName()
            );
            return $copy->getId();
        } catch (Throwable $e) {
            $DIC->logger()->root()->warning("TopBanner: could not copy file " . $file_id . ": " . $e->getMessage());
            return null;
        }
    }

    /**
     * Housekeeping for what the delete event could not handle (object
     * deleted while the plugin was inactive, event listener not built yet):
     * removes the banner rows whose container no longer exists in
     * object_data (permanently deleted; objects in the trash still exist and
     * are kept), clears references to files that no longer exist, and deletes
     * the files of the removed rows. Returns the number of removed rows and
     * files.
     */
    public static function cleanOrphans() : array
    {
        global $DIC;
        $db = $DIC->database();

        $removed = ["rows" => 0, "files" => 0];

        $res = $db->query(
            "SELECT DISTINCT b.obj_id FROM " . self::TABLE . " b"
            . " LEFT JOIN object_data o ON o.obj_id = b.obj_id WHERE o.obj_id IS NULL"
        );
        $orphans = [];
        while ($row = $db->fetchAssoc($res)) {
            $orphans[] = (int) $row["obj_id"];
        }
        foreach ($orphans as $obj_id) {
            $result = self::deleteObject($obj_id);
            $removed["rows"] += $result["rows"];
            $removed["files"] += $result["files"];
        }

        // references to banner files that vanished
        $res = $db->query("SELECT * FROM " . self::TABLE);
        $dangling = [];
        while ($row = $db->fetchAssoc($res)) {
            foreach (self::FILE_FIELDS as $key) {
                if (!empty($row[$key]) && !ilObject::_exists((int) $row[$key], false, "file")) {
                    $dangling[] = [(int) $row["obj_id"], (string) $row["lang"], $key];
                }
            }
        }
        foreach ($dangling as [$obj_id, $lang, $key]) {
            $db->manipulateF(
                "UPDATE " . self::TABLE . " SET " . $key . " = NULL WHERE obj_id = %s AND lang = %s",
                ["integer", "text"],
                [$obj_id, $lang]
            );
        }

        return $removed;
    }

    /**
     * Uninstall: delete every banner file, then the table itself.
     */
    public static function deleteAll() : void
    {
        global $DIC;
        $db = $DIC->database();
        if (!$db->tableExists(self::TABLE)) {
            return;
        }
        $res = $db->query("SELECT DISTINCT obj_id FROM " . self::TABLE);
        $obj_ids = [];
        while ($row = $db->fetchAssoc($res)) {
            $obj_ids[] = (int) $row["obj_id"];
        }
        foreach ($obj_ids as $obj_id) {
            self::deleteObject($obj_id);
        }
        $db->dropTable(self::TABLE);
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

    /**
     * True if the file at $path really is a png/jpg/gif/webp image: the
     * content is inspected (finfo and getimagesize), the name is ignored.
     */
    public static function isAllowedImageFile(string $path) : bool
    {
        if ($path === "" || !is_file($path) || !is_readable($path)) {
            return false;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        if (!in_array($mime, self::IMAGE_MIME_TYPES, true)) {
            return false;
        }
        $info = @getimagesize($path);
        return $info !== false && in_array($info["mime"] ?? "", self::IMAGE_MIME_TYPES, true);
    }

    /**
     * Same check on an in-memory string (zip entry).
     */
    public static function isAllowedImageString(string $content) : bool
    {
        if ($content === "") {
            return false;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($content);
        if (!in_array($mime, self::IMAGE_MIME_TYPES, true)) {
            return false;
        }
        $info = @getimagesizefromstring($content);
        return $info !== false && in_array($info["mime"] ?? "", self::IMAGE_MIME_TYPES, true);
    }

    /**
     * Read-only lookup of the IRSS resource behind a banner file: resource
     * identification, current revision number and the revision's MIME type.
     * Never writes to the database (unlike ilObjFile::sendFile()). Returns
     * null if the file or its resource is missing.
     */
    public static function getResourceInfo(int $file_id) : ?array
    {
        global $DIC;
        if ($file_id <= 0 || !ilObject::_exists($file_id, false, "file")) {
            return null;
        }
        try {
            $manager = $DIC->resourceStorage()->manage();
            $rid = $manager->find((new ilObjFile($file_id, false))->getResourceId());
            if ($rid === null) {
                return null;
            }
            $revision = $manager->getCurrentRevision($rid);
            return [
                "rid" => $rid,
                "version" => $revision->getVersionNumber(),
                "mime" => $revision->getInformation()->getMimeType(),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Cache validator of a banner file: changes when a new revision is stored.
     */
    public static function getFileTag(int $file_id, array $info) : string
    {
        return substr(md5($file_id . "-" . $info["rid"]->serialize() . "-" . $info["version"]), 0, 16);
    }
}
