<?php
/**
 * Copyright (c) 2026 Roberto Pasini <rp@kalamun.net>
 * GPLv3, see LICENSE
 *
 * @author Roberto Pasini <rp@kalamun.net>
 */

use ILIAS\Filesystem\Stream\Streams;

/**
 * Export/import of Top Banner data (titles, alignments and image files, in
 * every language) for a container and all the containers below it, as a
 * zip holding a "topbanner.xml" manifest plus the image files.
 *
 * ILIAS's own XML export has no extension point for UI hook plugins, so
 * this zip is a companion file to the regular ILIAS export: after that
 * export has been imported into another installation, uploading the zip on
 * the imported container restores its banners (and those of its
 * sub-containers).
 *
 * Objects are matched through their import id: when ILIAS imports an
 * object, it stores "il_<source installation id>_<type>_<source obj_id>"
 * in object_data.import_id, which is exactly the ImportId written for each
 * banner here. The exported root object also falls back to the container
 * the zip is uploaded on, so banners can be moved to any object, even one
 * that was not created by an ILIAS import.
 */
class ilTopBannerTransfer
{
    protected const TABLE = "xtopbanner_lang";

    protected const MANIFEST = "topbanner.xml";

    protected const VERSION = "1";

    protected const IMAGE_SUFFIXES = ["jpg", "jpeg", "png", "gif", "webp", "svg"];

    protected ilDBInterface $db;
    protected ilTree $tree;
    protected ilAccessHandler $access;

    public function __construct()
    {
        global $DIC;
        $this->db = $DIC->database();
        $this->tree = $DIC->repositoryTree();
        $this->access = $DIC->access();
    }

    /**
     * Container objects at and below $ref_id the current user may write to,
     * as [obj_id => ["ref_id" => ..., "type" => ...]]. The root comes first.
     */
    protected function getWritableContainers(int $ref_id) : array
    {
        $containers = [];
        foreach ($this->tree->getSubTree($this->tree->getNodeData($ref_id)) as $node) {
            $obj_id = (int) $node["obj_id"];
            $node_ref_id = (int) $node["child"];
            if (isset($containers[$obj_id])
                || !in_array($node["type"], ilTopBannerData::CONTAINER_GUI_CLASSES, true)
                || !$this->access->checkAccess("write", "", $node_ref_id)
            ) {
                continue;
            }
            $containers[$obj_id] = ["ref_id" => $node_ref_id, "type" => (string) $node["type"]];
        }
        return $containers;
    }

    protected function buildImportId(int $obj_id, string $type) : string
    {
        return "il_" . IL_INST_ID . "_" . $type . "_" . $obj_id;
    }

    /**
     * Writes the banners of $ref_id and its sub-containers to a new zip file
     * and returns its path. The caller is responsible for deleting it.
     */
    public function exportZip(int $ref_id) : string
    {
        global $DIC;
        $storage = $DIC->resourceStorage();

        $containers = $this->getWritableContainers($ref_id);
        $root_obj_id = (int) ilObject::_lookupObjId($ref_id);

        $zip_path = ilFileUtils::ilTempnam() . ".zip";
        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new ilException("Could not create the Top Banner export file.");
        }

        $dom = new DOMDocument("1.0", "UTF-8");
        $dom->formatOutput = true;
        $root = $dom->createElement("TopBannerExport");
        $root->setAttribute("Version", self::VERSION);
        $root->setAttribute("InstallationId", (string) IL_INST_ID);
        $root->setAttribute("RootObjId", (string) $root_obj_id);
        $dom->appendChild($root);

        $rows_by_obj = [];
        if ($containers !== []) {
            $res = $this->db->query(
                "SELECT * FROM " . self::TABLE
                . " WHERE " . $this->db->in("obj_id", array_keys($containers), false, "integer")
                . " ORDER BY obj_id, lang"
            );
            while ($row = $this->db->fetchAssoc($res)) {
                $rows_by_obj[(int) $row["obj_id"]][] = $row;
            }
        }

        foreach ($rows_by_obj as $obj_id => $rows) {
            $type = $containers[$obj_id]["type"];

            $banner = $dom->createElement("Banner");
            $banner->setAttribute("ObjId", (string) $obj_id);
            $banner->setAttribute("Type", $type);
            $banner->setAttribute("ImportId", $this->buildImportId($obj_id, $type));
            $root->appendChild($banner);

            foreach ($rows as $row) {
                $lang = (string) $row["lang"];

                $language = $dom->createElement("Language");
                $language->setAttribute("Code", $lang);
                $language->setAttribute("Alignment", (string) ($row["alignment"] ?? "left"));
                $title = $dom->createElement("Title");
                $title->appendChild($dom->createTextNode((string) ($row["title"] ?? "")));
                $language->appendChild($title);
                $banner->appendChild($language);

                foreach (ilTopBannerData::FILE_FIELDS as $field) {
                    $file_id = (int) ($row[$field] ?? 0);
                    if ($file_id <= 0 || !ilObject::_exists($file_id, false, "file")) {
                        continue;
                    }

                    $file_obj = new ilObjFile($file_id, false);
                    $rid = $storage->manage()->find($file_obj->getResourceId());
                    if ($rid === null) {
                        continue;
                    }

                    $filename = basename($file_obj->getFileName());
                    $suffix = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                    $path = "files/" . $obj_id . "/" . $lang . "/" . $field . ($suffix !== "" ? "." . $suffix : "");
                    $zip->addFromString($path, (string) $storage->consume()->stream($rid)->getStream());

                    $image = $dom->createElement("Image");
                    $image->setAttribute("Field", $field);
                    $image->setAttribute("Filename", $filename);
                    $image->setAttribute("Path", $path);
                    $language->appendChild($image);
                }
            }
        }

        $zip->addFromString(self::MANIFEST, $dom->saveXML());
        $zip->close();

        return $zip_path;
    }

    /**
     * Restores the banners found in the zip at $zip_path onto $ref_id and
     * its sub-containers. For every banner and language in the file, the
     * matched object's title, alignment and images are replaced; languages
     * not in the file are left untouched. Returns the number of banners
     * imported and the number of banners no object could be found for.
     */
    public function importZip(string $zip_path, int $ref_id) : array
    {
        $zip = new ZipArchive();
        if ($zip->open($zip_path) !== true) {
            throw new ilException("Invalid zip file.");
        }

        $xml = $zip->getFromName(self::MANIFEST);
        $dom = new DOMDocument();
        if ($xml === false || !$dom->loadXML($xml, LIBXML_NONET)
            || $dom->documentElement->nodeName !== "TopBannerExport"
        ) {
            $zip->close();
            throw new ilException("The zip file does not contain a Top Banner export.");
        }
        $root = $dom->documentElement;
        $root_obj_id = (int) $root->getAttribute("RootObjId");

        $containers = $this->getWritableContainers($ref_id);
        $target_root_obj_id = (int) ilObject::_lookupObjId($ref_id);
        $by_import_id = [];
        foreach (array_keys($containers) as $obj_id) {
            $import_id = ilObject::_lookupImportId($obj_id);
            if ($import_id !== "") {
                $by_import_id[$import_id] = $obj_id;
            }
        }

        $imported = 0;
        $skipped = 0;
        foreach ($root->getElementsByTagName("Banner") as $banner) {
            $target_obj_id = $by_import_id[$banner->getAttribute("ImportId")] ?? null;
            if ($target_obj_id === null
                && (int) $banner->getAttribute("ObjId") === $root_obj_id
                && isset($containers[$target_root_obj_id])
            ) {
                $target_obj_id = $target_root_obj_id;
            }
            if ($target_obj_id === null) {
                $skipped++;
                continue;
            }

            foreach ($banner->getElementsByTagName("Language") as $language) {
                $lang = $language->getAttribute("Code");
                if (preg_match('/^[a-z]{2}$/', $lang) !== 1) {
                    continue;
                }
                $this->importLanguage($zip, $target_obj_id, $lang, $language);
            }
            $imported++;
        }

        $zip->close();

        return ["imported" => $imported, "skipped" => $skipped];
    }

    protected function importLanguage(ZipArchive $zip, int $obj_id, string $lang, DOMElement $language) : void
    {
        $data = ilTopBannerData::load($obj_id, $lang);

        $title = $language->getElementsByTagName("Title")->item(0);
        $data["title"] = $title !== null ? $title->textContent : "";
        $alignment = $language->getAttribute("Alignment");
        $data["alignment"] = in_array($alignment, ilTopBannerData::ALIGNMENTS, true) ? $alignment : "left";

        $images = [];
        foreach ($language->getElementsByTagName("Image") as $image) {
            $images[$image->getAttribute("Field")] = $image;
        }

        foreach (ilTopBannerData::FILE_FIELDS as $field) {
            $old_file_id = (int) ($data[$field] ?? 0);
            $data[$field] = null;

            if (isset($images[$field])) {
                $data[$field] = $this->createFile($zip, $images[$field]);
            }

            if ($old_file_id > 0 && ilObject::_exists($old_file_id, false, "file")) {
                (new ilObjFile($old_file_id, false))->delete();
            }
        }

        ilTopBannerData::save($obj_id, $data, $lang);
    }

    /**
     * Creates a new (non-repository) file object from an <Image> entry of
     * the zip, the same way ilTopBannerSettingsGUI stores uploaded images.
     * Returns its obj_id, or null if the entry is missing or not an image.
     */
    protected function createFile(ZipArchive $zip, DOMElement $image) : ?int
    {
        $filename = basename($image->getAttribute("Filename"));
        $suffix = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($suffix, self::IMAGE_SUFFIXES, true)) {
            return null;
        }

        $content = $zip->getFromName($image->getAttribute("Path"));
        if ($content === false || $content === "") {
            return null;
        }

        $file_obj = new ilObjFile(0, false);
        $file_obj->setType("file");
        $file_obj->setTitle($filename);
        $file_obj->setDescription("");
        $file_obj->setFileName($filename);
        $file_obj->setMode("filelist");
        $file_obj->create();
        $file_obj->appendStream(Streams::ofString($content), $filename);

        return $file_obj->getId();
    }
}
