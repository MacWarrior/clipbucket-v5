<?php

namespace V5_5_3;

require_once \DirPath::get('classes') . DIRECTORY_SEPARATOR . 'migration' . DIRECTORY_SEPARATOR . 'migration.class.php';

class MWIP extends \Migration
{
    /**
     * @throws \Exception
     */
    public function start()
    {
        self::alterTable('ALTER TABLE `{tbl_prefix}categories` ADD COLUMN `default_sort_id` INT NULL DEFAULT NULL', [
            'table' => 'categories'
        ], [
            'table'  => 'categories',
            'column' => 'default_sort_id'
        ]);

        self::alterTable('ALTER TABLE `{tbl_prefix}categories` ADD CONSTRAINT `categories_default_sort_id_ibfk_1` FOREIGN KEY (`default_sort_id`) REFERENCES `{tbl_prefix}sorts` (`id`) ON DELETE SET NULL', [
            'table'  => 'categories',
            'column' => 'default_sort_id'
        ], [
            'constraint' => [
                'type' => 'FOREIGN KEY',
                'name' => 'categories_default_sort_id_ibfk_1'
            ]
        ]);

        self::generateTranslation('update_category_order', [
            'fr'=>'Mettre à jour l\'ordre des catégories',
            'en'=>'Update category order'
        ]);
    }
}
