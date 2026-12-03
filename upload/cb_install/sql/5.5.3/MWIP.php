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
        $languages = self::req('SELECT language_id FROM `{tbl_prefix}languages` WHERE language_code = \'en\'');
        $defaults = self::req('SELECT language_id FROM `{tbl_prefix}languages` WHERE language_default = \'yes\'');
        if (count($languages) !== 1 || count($defaults) !== 1) {
            e('The English language and a single default language are required to migrate email translations.');
            return;
        }
        $english = (int)$languages[0]['language_id'];

        self::query('CREATE TABLE IF NOT EXISTS `{tbl_prefix}email_template_translations` (
            id_email_template INT NOT NULL,
            id_language INT(9) NOT NULL,
            content TEXT,
            content_txt TEXT,
            PRIMARY KEY (id_email_template, id_language),
            KEY (id_language),
            FOREIGN KEY (id_email_template) REFERENCES `{tbl_prefix}email_template` (id_email_template) ON DELETE NO ACTION,
            FOREIGN KEY (id_language) REFERENCES `{tbl_prefix}languages` (language_id) ON DELETE NO ACTION
        )');

        self::query('CREATE TABLE IF NOT EXISTS `{tbl_prefix}email_translations` (
            id_email INT NOT NULL,
            id_language INT(9) NOT NULL,
            title VARCHAR(256),
            content TEXT,
            content_txt TEXT,
            PRIMARY KEY (id_email, id_language),
            KEY (id_language),
            FOREIGN KEY (id_email) REFERENCES `{tbl_prefix}email` (id_email) ON DELETE NO ACTION,
            FOREIGN KEY (id_language) REFERENCES `{tbl_prefix}languages` (language_id) ON DELETE NO ACTION
        )');
        self::alterTable('ALTER TABLE `{tbl_prefix}user_profile` ADD COLUMN `selected_language` INT(9) DEFAULT NULL', [], [
            'table'  => 'user_profile',
            'column' => 'selected_language'
        ]);
        self::alterTable('ALTER TABLE `{tbl_prefix}user_profile`
            ADD CONSTRAINT `user_profile_selected_language_ibfk_1` FOREIGN KEY (selected_language) REFERENCES `{tbl_prefix}languages` (language_id) ON DELETE NO ACTION', [
            'table'  => 'user_profile',
            'column' => 'selected_language'
        ], [
            'constraint' => [
                'type' => 'FOREIGN KEY',
                'name' => 'user_profile_selected_language_ibfk_1'
            ]
        ]);
        self::query('UPDATE `{tbl_prefix}user_profile` SET selected_language = ' . (int)$defaults[0]['language_id'] . ' WHERE selected_language IS NULL');
        foreach (['email_template', 'email'] as $table) {
            self::alterTable('ALTER TABLE `{tbl_prefix}' . $table . '` ADD COLUMN `content_txt` TEXT DEFAULT \'\' AFTER `content`', [
                'table'  => $table,
                'column' => 'content'
            ], [
                'table'  => $table,
                'column' => 'content_txt'
            ]);
        }

        $columns_template = ['content_txt', 'content'];

        self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_template_translations` (id_email_template, id_language, content, content_txt)
                SELECT template.id_email_template, ' . $english . ', template.content, template.content_txt
                FROM `{tbl_prefix}email_template` AS template
                LEFT JOIN `{tbl_prefix}email_template_translations` AS translation
                    ON translation.id_email_template = template.id_email_template AND translation.id_language = ' . $english . '
                WHERE translation.id_email_template IS NULL', [
            'table'   => 'email_template',
            'columns' => $columns_template
        ]);

        foreach ($columns_template as $column) {
            self::alterTable('ALTER TABLE `{tbl_prefix}email_template` DROP COLUMN `' . $column . '`', [
                'table'  => 'email_template',
                'column' => $column
            ]);
        }

        $email_source_columns = ['content_txt', 'content', 'title'];
        self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                SELECT email.id_email, ' . $english . ', email.`title`, email.content, email.content_txt
                FROM `{tbl_prefix}email` AS email
                LEFT JOIN `{tbl_prefix}email_translations` AS translation
                    ON translation.id_email = email.id_email AND translation.id_language = ' . $english . '
                WHERE translation.id_email IS NULL', [
            'table'   => 'email',
            'columns' => $email_source_columns
        ]);

        foreach ($email_source_columns as $column) {
            self::alterTable('ALTER TABLE `{tbl_prefix}email` DROP COLUMN `' . $column . '`', [
                'table'  => 'email',
                'column' => $column
            ]);
        }

        self::query('INSERT IGNORE INTO `{tbl_prefix}email_variable_link` (id_email, id_email_variable)
            SELECT email.id_email, email_variable.id_email_variable
            FROM `{tbl_prefix}email` AS email
            INNER JOIN `{tbl_prefix}email_variable` AS email_variable ON email_variable.code = \'video_title\'
            WHERE email.code = \'share_video\'');

        self::generateTranslation('email_translation_requires_field', [
            'fr' => 'La traduction pour %s doit contenir au moins un champ.',
            'en' => 'The translation for %s must contain at least one field.'
        ]);
        self::generateTranslation('email_translation_unavailable', [
            'fr' => 'Aucune traduction commune à cet e-mail et à son modèle n’est disponible.',
            'en' => 'No matching email and template translation is available.'
        ]);
        self::generateTranslation('email_language_in_use', [
            'fr' => 'Cette langue est encore référencée et ne peut pas être supprimée.',
            'en' => 'This language is still referenced and cannot be deleted.'
        ]);
        self::generateTranslation('email_txt_fallback', [
            'fr' => 'Si la version texte est vide, elle est générée à partir du HTML disponible.',
            'en' => 'When the text version is empty, it is generated from the HTML when available.'
        ]);
        self::generateTranslation('email_template_requires_content_variable', [
            'fr' => 'Chaque format renseigné du modèle doit contenir {{email_content}}.',
            'en' => 'Each non-empty template format must contain {{email_content}}.'
        ]);
        self::generateTranslation('email_add_translation', [
            'fr' => 'Ajouter une nouvelle traduction',
            'en' => 'Add a new translation'
        ]);
        self::generateTranslation('email_template_translation_empty', [
            'fr' => 'Le modèle de cet e-mail est vide dans cette langue.',
            'en' => 'This email’s template is empty in this language.'
        ]);
        self::generateTranslation('email_tester_language_unavailable', [
            'fr' => 'Traduction non disponible',
            'en' => 'Translation unavailable'
        ]);

        self::generateTranslation('email_content_html', [
            'fr' => 'Contenu HTML',
            'en' => 'HTML content'
        ]);
        self::generateTranslation('email_content_txt', [
            'fr' => 'Contenu texte brut',
            'en' => 'Plain-text content'
        ]);
    }
}
