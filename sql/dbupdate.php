<#1>
<?php
    $table_name = "xtopbanner_data";

    if (! $ilDB->tableExists($table_name)) {
        $fields = [
            'obj_id' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => true,
            ],
            'title' => [
                'type' => 'text',
                'length' => 255,
                'notnull' => false,
            ],
            'alignment' => [
                'type' => 'text',
                'length' => 10,
                'notnull' => false,
            ],
            'logo' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
            'image_1' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
            'image_2' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
            'image_3' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
        ];

        $ilDB->createTable($table_name, $fields);
        $ilDB->addPrimaryKey($table_name, ["obj_id"]);
    }
?>
<#2>
<?php
    $table_name = "xtopbanner_lang";

    if (! $ilDB->tableExists($table_name)) {
        $fields = [
            'obj_id' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => true,
            ],
            'lang' => [
                'type' => 'text',
                'length' => 2,
                'notnull' => true,
            ],
            'title' => [
                'type' => 'text',
                'length' => 255,
                'notnull' => false,
            ],
            'logo' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
            'image_1' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
            'image_2' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
            'image_3' => [
                'type' => 'integer',
                'length' => 4,
                'notnull' => false,
            ],
        ];

        $ilDB->createTable($table_name, $fields);
        $ilDB->addPrimaryKey($table_name, ["obj_id", "lang"]);
    }
?>
<#3>
<?php
    // Title and images used to be shared by all languages. Move any existing
    // content into the installation's default language, so banners keep
    // showing after the update, then drop those columns from xtopbanner_data
    // (which now only holds the still-shared "alignment" setting).
    if ($ilDB->tableColumnExists("xtopbanner_data", "title")) {
        global $DIC;
        $lang_default = "en";
        if (isset($DIC) && $DIC->offsetExists("lng")) {
            $lang_default = $DIC->language()->getDefaultLanguage();
        }

        $data_res = $ilDB->query("SELECT * FROM xtopbanner_data");
        while ($row = $ilDB->fetchAssoc($data_res)) {
            $has_content = !empty($row["title"]) || !empty($row["logo"])
                || !empty($row["image_1"]) || !empty($row["image_2"]) || !empty($row["image_3"]);
            if (!$has_content) {
                continue;
            }

            $ilDB->replace(
                "xtopbanner_lang",
                [
                    "obj_id" => ["integer", (int) $row["obj_id"]],
                    "lang" => ["text", $lang_default],
                ],
                [
                    "title" => ["text", (string) $row["title"]],
                    "logo" => ["integer", $row["logo"] !== null ? (int) $row["logo"] : null],
                    "image_1" => ["integer", $row["image_1"] !== null ? (int) $row["image_1"] : null],
                    "image_2" => ["integer", $row["image_2"] !== null ? (int) $row["image_2"] : null],
                    "image_3" => ["integer", $row["image_3"] !== null ? (int) $row["image_3"] : null],
                ]
            );
        }

        $ilDB->dropTableColumn("xtopbanner_data", "title");
        $ilDB->dropTableColumn("xtopbanner_data", "logo");
        $ilDB->dropTableColumn("xtopbanner_data", "image_1");
        $ilDB->dropTableColumn("xtopbanner_data", "image_2");
        $ilDB->dropTableColumn("xtopbanner_data", "image_3");
    }
?>
<#4>
<?php
    if (! $ilDB->tableColumnExists("xtopbanner_lang", "alignment")) {
        $ilDB->addTableColumn("xtopbanner_lang", "alignment", [
            'type' => 'text',
            'length' => 10,
            'notnull' => false,
        ]);
    }
?>
<#5>
<?php
    // Alignment used to be shared by all languages, in its own table. Now
    // that xtopbanner_lang has an "alignment" column too, copy each object's
    // alignment into all of its existing per-language rows (creating one for
    // the installation's default language if there is none yet), then drop
    // xtopbanner_data so all Top Banner data lives in a single table.
    if ($ilDB->tableExists("xtopbanner_data")) {
        global $DIC;
        $lang_default = "en";
        if (isset($DIC) && $DIC->offsetExists("lng")) {
            $lang_default = $DIC->language()->getDefaultLanguage();
        }

        $data_res = $ilDB->query("SELECT * FROM xtopbanner_data");
        while ($row = $ilDB->fetchAssoc($data_res)) {
            $obj_id = (int) $row["obj_id"];
            $alignment = (string) ($row["alignment"] ?? "left");

            $updated = $ilDB->manipulateF(
                "UPDATE xtopbanner_lang SET alignment = %s WHERE obj_id = %s",
                ["text", "integer"],
                [$alignment, $obj_id]
            );

            if ($updated === 0) {
                $ilDB->replace(
                    "xtopbanner_lang",
                    [
                        "obj_id" => ["integer", $obj_id],
                        "lang" => ["text", $lang_default],
                    ],
                    ["alignment" => ["text", $alignment]]
                );
            }
        }

        $ilDB->dropTable("xtopbanner_data");
    }
?>
