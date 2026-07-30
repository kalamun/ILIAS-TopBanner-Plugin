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
